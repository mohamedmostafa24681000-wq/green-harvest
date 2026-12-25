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
            // رسالة بيبدأها البزنس (زي كود التحقق) لازم تكون template معتمد من نوع authentication.
            // الرسالة النصية العادية مسموحة بس جوه نافذة 24 ساعة بعد ما العميل يراسلنا،
            // فمن غير قالب معتمد مفيش فايدة من محاولة الإرسال.
            $template = isset($cfg['template']) ? trim((string) $cfg['template']) : '';
            if ($template === '') {
                return ['sent' => false, 'reason' => 'not_configured', 'message' => 'قالب رسالة التحقق على واتساب مش مضبوط.'];
            }
            $lang = isset($cfg['template_lang']) ? trim((string) $cfg['template_lang']) : 'ar';
            if ($lang === '') {
                $lang = 'ar';
            }
            $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($cfg['phone_number_id']) . '/messages';
            $payload = [
                'messaging_product' => 'whatsapp',
                'to'                => gh_phone_e164((string) $user['phone']),
                'type'              => 'template',
                'template'          => [
                    'name'       => $template,
                    'language'   => ['code' => $lang],
                    'components' => [[
                        'type'       => 'body',
                        'parameters' => [['type' => 'text', 'text' => (string) $code]],
                    ]],
                ],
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

    if ($provider === 'smtp') {
        return gh_mail_send_smtp($to, $subject, $body);
    }

    if (!function_exists('mail')) {
        return false;
    }
    $headers = "From: {$fromName} <{$from}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}

/**
 * إرسال إيميل عبر SMTP مباشر (مثال: Gmail على smtp.gmail.com:587 مع App Password).
 * بنكتب بروتوكول SMTP بنفسنا عشان مفيش مكتبة خارجية على السيرفر.
 * بيرجع true لو السيرفر قبل الرسالة.
 */
function gh_mail_send_smtp($to, $subject, $body)
{
    $cfg = gh_config('services.otp.email');
    $smtp = (isset($cfg['smtp']) && is_array($cfg['smtp'])) ? $cfg['smtp'] : [];
    $host = isset($smtp['host']) ? trim((string) $smtp['host']) : '';
    $port = isset($smtp['port']) ? (int) $smtp['port'] : 587;
    $user = isset($smtp['user']) ? (string) $smtp['user'] : '';
    $pass = isset($smtp['pass']) ? (string) $smtp['pass'] : '';
    $secure = isset($smtp['secure']) ? strtolower(trim((string) $smtp['secure'])) : 'tls';
    $from = isset($cfg['from']) ? trim((string) $cfg['from']) : '';
    $fromName = isset($cfg['from_name']) ? (string) $cfg['from_name'] : 'Green Harvest';

    if ($host === '' || $user === '' || $pass === '' || $from === '') {
        return false;
    }
    if ($port <= 0) {
        $port = $secure === 'ssl' ? 465 : 587;
    }

    $timeout = 20;
    $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout);
    if (!$fp) {
        gh_log('smtp_connect_failed', $host . ':' . $port . ' ' . (string) $errstr);
        return false;
    }
    stream_set_timeout($fp, $timeout);

    $readReply = function () use ($fp) {
        $out = '';
        while (($line = fgets($fp, 2048)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || substr($line, 3, 1) !== '-') {
                break;
            }
        }
        return $out;
    };
    // يبعت أمر (أو يقرأ رد لو النص فاضي) و يرجع كود الرد
    $step = function ($text) use ($fp, $readReply) {
        if ($text !== '') {
            fwrite($fp, $text . "\r\n");
        }
        $reply = $readReply();
        $code = (int) substr(trim($reply), 0, 3);
        return [$code, $reply];
    };

    $fail = function ($where, $reply) use ($fp) {
        @fclose($fp);
        gh_log('smtp_failed', $where . ' ' . substr((string) $reply, 0, 200));
        return false;
    };

    list($code, $reply) = $step('');
    if ($code !== 220) {
        return $fail('banner', $reply);
    }

    $hello = 'EHLO ' . (gethostname() ?: 'localhost');
    list($code, $reply) = $step($hello);
    if ($code !== 250) {
        list($code, $reply) = $step('HELO ' . (gethostname() ?: 'localhost'));
        if ($code !== 250) {
            return $fail('helo', $reply);
        }
    }

    if ($secure === 'tls') {
        list($code, $reply) = $step('STARTTLS');
        if ($code !== 220) {
            return $fail('starttls', $reply);
        }
        $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
            $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        }
        if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
            return $fail('crypto', '');
        }
        list($code, $reply) = $step($hello);
        if ($code !== 250) {
            return $fail('ehlo-after-tls', $reply);
        }
    }

    list($code, $reply) = $step('AUTH LOGIN');
    if ($code !== 334) {
        return $fail('auth-login', $reply);
    }
    list($code, $reply) = $step(base64_encode($user));
    if ($code !== 334) {
        return $fail('auth-user', $reply);
    }
    list($code, $reply) = $step(base64_encode($pass));
    if ($code !== 235) {
        return $fail('auth-pass', $reply);
    }

    list($code, $reply) = $step('MAIL FROM:<' . $from . '>');
    if ($code !== 250) {
        return $fail('mail-from', $reply);
    }
    list($code, $reply) = $step('RCPT TO:<' . $to . '>');
    if ($code !== 250 && $code !== 251) {
        return $fail('rcpt-to', $reply);
    }
    list($code, $reply) = $step('DATA');
    if ($code !== 354) {
        return $fail('data', $reply);
    }

    $headers = 'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: =?UTF-8?B?' . base64_encode((string) $subject) . "?=\r\n"
        . 'MIME-Version: 1.0' . "\r\n"
        . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
        . 'Content-Transfer-Encoding: base64' . "\r\n"
        . 'Date: ' . date('r') . "\r\n";
    $message = $headers . "\r\n" . chunk_split(base64_encode((string) $body), 76, "\r\n");
    fwrite($fp, $message . "\r\n.\r\n");

    list($code, $reply) = $step('');
    $accepted = ($code === 250);
    $step('QUIT');
    @fclose($fp);
    if (!$accepted) {
        gh_log('smtp_failed', 'send ' . substr((string) $reply, 0, 200));
    }
    return $accepted;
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
