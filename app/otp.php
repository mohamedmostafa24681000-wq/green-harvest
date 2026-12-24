<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * أكواد التحقق (OTP).
 * الكود نفسه مش بيتخزن؛ بنخزن hash بس. كل قناة إرسال منفصلة عشان نقدر
 * نبدّل SMS / إيميل / واتساب من غير ما نلمس باقي الكود.
 */

function gh_otp_code()
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function gh_otp_channel_ready($channel)
{
    $s = gh_service_otp();
    return !empty($s['channels'][$channel]);
}

/** ينشئ كود و يبعته. يرجع مصفوفة فيها sent + channel + reason. */
function gh_otp_issue($user, $channel = null, $purpose = 'phone_verify')
{
    $svc = gh_service_otp();
    if ($channel === null) {
        $channel = $svc['default'];
    }
    if ($channel === null || !gh_otp_channel_ready($channel)) {
        return [
            'sent'    => false,
            'channel' => $channel,
            'reason'  => 'not_configured',
            'message' => 'خدمة إرسال أكواد التحقق مش متفعّلة على السيرفر لسه.',
        ];
    }

    $resend = (int) gh_config('security.otp_resend_seconds', 60);
    $last = gh_one(
        'SELECT created_at FROM otp_codes WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1',
        [(int) $user['id'], $purpose]
    );
    if ($last !== null) {
        $elapsed = time() - strtotime($last['created_at'] . ' UTC');
        if ($elapsed < $resend) {
            gh_fail(
                'rate_limited',
                'استنى شوية قبل ما تطلب كود جديد',
                'Please wait before requesting a new code',
                429,
                ['retry_after' => $resend - $elapsed]
            );
        }
    }

    $code = gh_otp_code();
    $ttl = (int) gh_config('security.otp_ttl_minutes', 10);
    $now = gh_now();

    gh_exec('UPDATE otp_codes SET consumed_at = ? WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL', [$now, (int) $user['id'], $purpose]);
    gh_exec(
        'INSERT INTO otp_codes (user_id, channel, purpose, code_hash, attempts, created_at, expires_at)
         VALUES (?,?,?,?,0,?,?)',
        [(int) $user['id'], $channel, $purpose, password_hash($code, PASSWORD_DEFAULT), $now, gmdate('Y-m-d H:i:s', time() + $ttl * 60)]
    );

    $result = gh_otp_deliver($user, $channel, $code, $purpose);
    $result['channel'] = $channel;
    $result['expires_in'] = $ttl * 60;
    if (gh_env() === 'development') {
        $result['dev_code'] = $code;
    }
    gh_audit('otp_issue', ['channel' => $channel, 'sent' => !empty($result['sent'])], (int) $user['id']);
    return $result;
}

function gh_otp_deliver($user, $channel, $code, $purpose)
{
    $ttl = (int) gh_config('security.otp_ttl_minutes', 10);
    $site = (string) gh_config('app.site_name', 'Green Harvest');

    switch ($channel) {
        case 'email':
            $to = trim((string) $user['email']);
            if ($to === '') {
                return ['sent' => false, 'reason' => 'no_email', 'message' => 'مفيش إيميل على الحساب ده.'];
            }
            $subject = $site . ' - كود التحقق';
            $body = "كود التحقق بتاعك في {$site}: {$code}\nصالح لمدة {$ttl} دقيقة.\nلو مش انت اللي طلبته، تجاهل الرسالة.";
            $sent = gh_mail_send($to, $subject, $body);
            return $sent
                ? ['sent' => true]
                : ['sent' => false, 'reason' => 'send_failed', 'message' => 'مقدرناش نبعت الإيميل. جرّب قناة تانية.'];

        case 'whatsapp':
            $cfg = gh_config('services.otp.whatsapp');
            if (empty($cfg['phone_number_id']) || empty($cfg['token'])) {
                return ['sent' => false, 'reason' => 'not_configured', 'message' => 'واتساب مش مربوط لسه.'];
            }
            $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($cfg['phone_number_id']) . '/messages';
            $payload = [
                'messaging_product' => 'whatsapp',
                'to'                => gh_phone_e164((string) $user['phone']),
                'type'              => 'text',
                'text'              => ['body' => "كود التحقق بتاعك في {$site}: {$code} (صالح {$ttl} دقيقة)"],
            ];
            $res = gh_http_post_json($url, $payload, ['Authorization: Bearer ' . $cfg['token']]);
            return $res['ok']
                ? ['sent' => true]
                : ['sent' => false, 'reason' => 'send_failed', 'message' => 'إرسال واتساب فشل.'];

        case 'sms':
            $cfg = gh_config('services.otp.sms');
            if (empty($cfg['provider']) || empty($cfg['api_key'])) {
                return ['sent' => false, 'reason' => 'not_configured', 'message' => 'مفيش مزود SMS متفعّل.'];
            }
            return ['sent' => false, 'reason' => 'not_configured', 'message' => 'مزود الـSMS لسه مش مربوط.'];

        case 'dev':
            @file_put_contents(
                __DIR__ . '/../storage/logs/otp.log',
                sprintf("[%s] %s %s code=%s\n", gmdate('c'), $user['phone'], $purpose, $code),
                FILE_APPEND
            );
            return ['sent' => true, 'dev' => true];
    }
    return ['sent' => false, 'reason' => 'unknown_channel', 'message' => 'قناة غير معروفة.'];
}

function gh_phone_e164($phone)
{
    $d = preg_replace('/\D+/', '', (string) $phone);
    if (substr($d, 0, 2) === '20') {
        return '+' . $d;
    }
    if (substr($d, 0, 1) === '0') {
        return '+20' . substr($d, 1);
    }
    return '+' . $d;
}

/** يتحقق من الكود و يرجّع true لو صح. */
function gh_otp_verify($user, $code)
{
    $maxAttempts = (int) gh_config('security.otp_max_attempts', 5);
    $row = gh_one(
        'SELECT * FROM otp_codes WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1',
        [(int) $user['id'], 'phone_verify']
    );
    if ($row === null) {
        gh_fail('validation', 'مفيش كود مطلوب. اطلب كود جديد.', 'No active code', 422);
    }
    if (strtotime($row['expires_at'] . ' UTC') < time()) {
        gh_fail('validation', 'الكود انتهت صلاحيته. اطلب كود جديد.', 'Code expired', 422);
    }
    if ((int) $row['attempts'] >= $maxAttempts) {
        gh_fail('rate_limited', 'محاولات كتير. اطلب كود جديد.', 'Too many attempts', 429);
    }

    gh_exec('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [(int) $row['id']]);

    if (!password_verify((string) $code, $row['code_hash'])) {
        $left = $maxAttempts - ((int) $row['attempts'] + 1);
        gh_fail('validation', 'الكود غلط. جرّب تاني.', 'Wrong code', 422, ['attempts_left' => max(0, $left)]);
    }

    gh_exec('UPDATE otp_codes SET consumed_at = ? WHERE id = ?', [gh_now(), (int) $row['id']]);
    gh_exec('UPDATE users SET phone_verified = 1, updated_at = ? WHERE id = ?', [gh_now(), (int) $user['id']]);
    gh_audit('phone_verified', ['channel' => $row['channel']], (int) $user['id']);
    return true;
}

function gh_mail_send($to, $subject, $body)
{
    $cfg = gh_config('services.otp.email');
    $from = isset($cfg['from']) ? (string) $cfg['from'] : '';
    $fromName = isset($cfg['from_name']) ? (string) $cfg['from_name'] : 'Green Harvest';
    $provider = isset($cfg['provider']) ? (string) $cfg['provider'] : 'mail';

    if ($provider === 'brevo' && !empty($cfg['api_key'])) {
        $res = gh_http_post_json('https://api.brevo.com/v3/smtp/email', [
            'sender'      => ['email' => $from, 'name' => $fromName],
            'to'          => [['email' => $to]],
            'subject'     => $subject,
            'textContent' => $body,
        ], ['api-key: ' . $cfg['api_key']]);
        return (bool) $res['ok'];
    }
    if ($provider === 'resend' && !empty($cfg['api_key'])) {
        $res = gh_http_post_json('https://api.resend.com/emails', [
            'from'    => $fromName . ' <' . $from . '>',
            'to'      => [$to],
            'subject' => $subject,
            'text'    => $body,
        ], ['Authorization: Bearer ' . $cfg['api_key']]);
        return (bool) $res['ok'];
    }

    if (!function_exists('mail')) {
        return false;
    }
    $headers = "From: {$fromName} <{$from}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}

/** POST JSON بسيط بـcURL. */
function gh_http_post_json($url, array $payload, array $headers = [], $timeout = 20)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        gh_log('http_post_failed', $err);
        return ['ok' => false, 'status' => 0, 'body' => null, 'error' => $err];
    }
    return [
        'ok'     => $status >= 200 && $status < 300,
        'status' => $status,
        'body'   => json_decode((string) $raw, true),
        'raw'    => (string) $raw,
    ];
}
