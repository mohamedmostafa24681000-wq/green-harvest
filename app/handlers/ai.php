<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * طبقة الذكاء الاصطناعي (Gemini).
 * لو مفيش مفتاح، كل نقطة بترجّع "not_configured" برسالة واضحة - مش رد مزيف.
 */

function gh_ai_routes()
{
    return [
        'ai/diagnose' => 'gh_ai_diagnose',
        'ai/chat'     => 'gh_ai_chat',
    ];
}

function gh_gemini_endpoint()
{
    $custom = trim((string) gh_config('services.gemini.endpoint', ''));
    return $custom !== '' ? $custom : 'https://generativelanguage.googleapis.com/v1beta/interactions';
}

/**
 * نداء واحد لـGemini Interactions API.
 * بيرجّع ['ok'=>bool,'text'=>string,'status'=>int,'error'=>string]
 */
function gh_gemini_call(array $input, $systemInstruction = '', $maxTokens = 1200, $temperature = 0.4)
{
    $svc = gh_service_gemini();
    if (!$svc['configured']) {
        return ['ok' => false, 'status' => 0, 'error' => 'not_configured', 'text' => ''];
    }
    $body = [
        'model'              => $svc['model'],
        'input'              => $input,
        'generation_config'  => [
            'temperature'       => $temperature,
            'max_output_tokens' => $maxTokens,
        ],
    ];
    if ($systemInstruction !== '') {
        $body['system_instruction'] = $systemInstruction;
    }

    $ch = curl_init(gh_gemini_endpoint());
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . trim((string) gh_config('services.gemini.api_key', '')),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        gh_log('gemini_curl_error', $curlErr);
        return ['ok' => false, 'status' => 0, 'error' => 'network', 'text' => ''];
    }
    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        gh_log('gemini_bad_json', substr((string) $raw, 0, 300));
        return ['ok' => false, 'status' => $status, 'error' => 'bad_response', 'text' => ''];
    }
    if ($status < 200 || $status >= 300) {
        $msg = isset($decoded['error']['message']) ? (string) $decoded['error']['message'] : 'HTTP ' . $status;
        gh_log('gemini_http_error', $status . ' ' . $msg);
        return ['ok' => false, 'status' => $status, 'error' => $msg, 'text' => ''];
    }
    return ['ok' => true, 'status' => $status, 'error' => '', 'text' => gh_gemini_text($decoded), 'raw' => $decoded];
}

/** استخراج النص من أشكال الردود المختلفة بدون ما نفترض شكل واحد. */
function gh_gemini_text(array $resp)
{
    $out = [];
    if (isset($resp['steps']) && is_array($resp['steps'])) {
        foreach ($resp['steps'] as $step) {
            if (!isset($step['content']) || !is_array($step['content'])) {
                continue;
            }
            foreach ($step['content'] as $c) {
                if (isset($c['type'], $c['text']) && $c['type'] === 'text') {
                    $out[] = (string) $c['text'];
                }
            }
        }
    }
    if (!$out && isset($resp['output_text']) && is_string($resp['output_text'])) {
        $out[] = $resp['output_text'];
    }
    if (!$out && isset($resp['candidates'][0]['content']['parts'])) {
        foreach ($resp['candidates'][0]['content']['parts'] as $p) {
            if (isset($p['text'])) {
                $out[] = (string) $p['text'];
            }
        }
    }
    return trim(implode("\n", $out));
}

/** يحوّل نص الموديل لـJSON لو أمكن، و إلا يرجّع النص زي ما هو. */
function gh_extract_json($text)
{
    $t = trim((string) $text);
    $t = preg_replace('/^```(?:json)?/i', '', $t);
    $t = preg_replace('/```$/', '', trim($t));
    $start = strpos($t, '{');
    $end = strrpos($t, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $candidate = substr($t, $start, $end - $start + 1);
        $decoded = json_decode($candidate, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return null;
}

/** حفظ صورة مرفوعة بعد التحقق و إعادة الترميز (يمنع أي ملف متخفي). */
function gh_save_upload($field, $maxBytes)
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        gh_fail('validation', 'ارفع صورة النبات الأول', 'Image file required', 422);
    }
    $f = $_FILES[$field];
    if (!empty($f['error'])) {
        gh_fail('validation', 'الملف مش وصل صح. جرّب تاني.', 'Upload failed', 422);
    }
    if ((int) $f['size'] > $maxBytes) {
        gh_fail('validation', 'حجم الصورة أكبر من المسموح (5 ميجا)', 'Image too large', 422);
    }
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        gh_fail('validation', 'الملف ده مش صورة', 'Not an image', 422);
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!isset($allowed[$info[2]])) {
        gh_fail('validation', 'الصيغة لازم تكون JPG أو PNG أو WEBP', 'Unsupported image type', 422);
    }

    $dir = __DIR__ . '/../../storage/uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $name = 'plant-' . bin2hex(random_bytes(12)) . '.jpg';
    $target = $dir . '/' . $name;

    // إعادة الترميز: بتشيل أي بيانات مخفية و بتصغّر الصورة
    $src = null;
    if ($info[2] === IMAGETYPE_JPEG) {
        $src = @imagecreatefromjpeg($f['tmp_name']);
    } elseif ($info[2] === IMAGETYPE_PNG) {
        $src = @imagecreatefrompng($f['tmp_name']);
    } elseif ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($f['tmp_name']);
    }
    if ($src === null) {
        gh_fail('validation', 'مقدرناش نقرا الصورة. جرّب صورة تانية.', 'Could not read image', 422);
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $maxSide = 1024;
    if ($w > $maxSide || $h > $maxSide) {
        $ratio = min($maxSide / $w, $maxSide / $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        $src = $dst;
    }
    imagejpeg($src, $target, 82);
    imagedestroy($src);
    @chmod($target, 0644);

    return [
        'path'      => $target,
        'filename'  => $name,
        'mime'      => 'image/jpeg',
        'bytes'     => filesize($target),
    ];
}

function gh_ai_diagnose()
{
    gh_require_method('POST');
    $ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    if (!$ajax) {
        gh_fail('bad_request', 'الطلب لازم يكون من الموقع نفسه', 'Expected XHR request', 415);
    }
    $user = gh_require_user();

    $svc = gh_service_gemini();
    if (!$svc['configured']) {
        gh_not_configured(
            'gemini',
            'تحليل الصور بالذكاء الاصطناعي مش متفعّل لسه على السيرفر: مفتاح Gemini مش مضاف.',
            'AI image analysis is not configured yet: no Gemini API key on the server.'
        );
    }
    if (!gh_rate_hit('ai_diagnose', gh_ip() . '|' . $user['id'], (int) gh_config('security.ai_max_per_hour', 30), 3600)) {
        gh_fail('rate_limited', 'وصلت لحد التحليل في الساعة. جرّب بعد شوية.', 'Hourly AI limit reached', 429);
    }

    $crop = gh_text(isset($_POST['crop']) ? $_POST['crop'] : '', 120);
    $lang = gh_text(isset($_POST['lang']) ? $_POST['lang'] : 'ar', 5);
    $file = gh_save_upload('image', (int) gh_config('security.upload_max_bytes', 5242880));

    $b64 = base64_encode((string) file_get_contents($file['path']));

    $system = 'أنت مساعد زراعي مصري. بتحلل صور النباتات و بتدي رأي مبدئي مفيد و حذر. '
        . 'قواعدك: ما تديش تشخيص نهائي؛ اذكر احتمالات و درجة ثقة؛ ما تنصحش برش مبيد بجرعة محددة؛ '
        . 'لو الصورة مش واضحة اطلب صورة أوضح؛ و دايمًا اقترح مراجعة مهندس زراعي.';

    $prompt = "حلّل صورة النبات دي و رجّع JSON فقط بالشكل ده:\n"
        . "{\"crop\":\"اسم المحصول المحتمل\",\"issue\":\"المشكلة المحتملة\",\"confidence\":0-100,"
        . "\"symptoms\":[\"علامة 1\",\"علامة 2\"],\"causes\":[\"سبب محتمل\"],"
        . "\"actions\":[\"خطوة عملية آمنة\"],\"warning\":\"تنبيه قصير\",\"needs_expert\":true}\n"
        . ($crop !== '' ? "المستخدم قال إن المحصول: {$crop}.\n" : '')
        . ($lang === 'en' ? 'اكتب القيم بالإنجليزي.' : 'اكتب القيم بالعربي المصري البسيط.');

    $res = gh_gemini_call([
        ['type' => 'text', 'text' => $prompt],
        ['type' => 'image', 'data' => $b64, 'mime_type' => 'image/jpeg'],
    ], $system, 1200, 0.3);

    if (!$res['ok']) {
        @unlink($file['path']);
        gh_fail(
            'upstream_error',
            'خدمة التحليل مش راجعة دلوقتي. جرّب تاني بعد شوية.',
            'AI provider error',
            502,
            gh_debug() ? ['debug' => $res['error']] : []
        );
    }

    $parsed = gh_extract_json($res['text']);
    $summary = $parsed === null ? $res['text'] : (isset($parsed['issue']) ? (string) $parsed['issue'] : $res['text']);

    gh_exec(
        'INSERT INTO diagnoses (user_id, crop_hint, provider, model, summary, raw_json, image_path, created_at)
         VALUES (?,?,?,?,?,?,?,?)',
        [
            (int) $user['id'],
            $crop !== '' ? $crop : null,
            'gemini',
            $svc['model'],
            gh_text($summary, 1000),
            json_encode(['parsed' => $parsed, 'text' => $res['text']], JSON_UNESCAPED_UNICODE),
            $file['filename'],
            gh_now(),
        ]
    );

    gh_ok([
        'result'     => $parsed,
        'text'       => $parsed === null ? $res['text'] : null,
        'model'      => $svc['model'],
        'image'      => $file['filename'],
        'disclaimer' => 'ده رأي مبدئي بالذكاء الاصطناعي، مش تشخيص زراعي. راجع مهندس زراعي قبل أي رش.',
    ]);
}

function gh_ai_chat()
{
    gh_require_json_post();
    $user = gh_require_user();

    $svc = gh_service_gemini();
    if (!$svc['configured']) {
        gh_not_configured(
            'gemini',
            'المساعد الذكي مش متفعّل لسه: مفتاح Gemini مش مضاف على السيرفر.',
            'The assistant is not configured yet: no Gemini API key on the server.'
        );
    }
    if (!gh_rate_hit('ai_chat', gh_ip() . '|' . $user['id'], (int) gh_config('security.ai_max_per_hour', 30), 3600)) {
        gh_fail('rate_limited', 'وصلت لحد الرسائل في الساعة. جرّب بعد شوية.', 'Hourly AI limit reached', 429);
    }

    $message = gh_text(gh_input('message'), 1000);
    if (mb_strlen($message) < 1) {
        gh_fail('validation', 'اكتب سؤالك الأول', 'Message required', 422);
    }
    $sessionId = gh_text(gh_input('session_id'), 64);
    if (!preg_match('/^[a-zA-Z0-9\-]{8,64}$/', $sessionId)) {
        $sessionId = 'sess-' . bin2hex(random_bytes(8));
    }

    // آخر 8 رسايل كسياق
    $history = gh_all(
        'SELECT role, content FROM chat_messages WHERE session_id = ? ORDER BY id DESC LIMIT 8',
        [$sessionId]
    );
    $history = array_reverse($history);
    $transcript = '';
    foreach ($history as $h) {
        $who = $h['role'] === 'user' ? 'المستخدم' : 'المساعد';
        $transcript .= $who . ': ' . $h['content'] . "\n";
    }

    $system = 'أنت مساعد منصة Green Harvest للفلاح المصري. بتتكلم عربي مصري بسيط و واضح. '
        . 'بتساعد في المحاصيل و الري و التسميد و الآفات و بيع المحصول و التبرع بالفائض. '
        . 'ما تديش جرعات مبيدات محددة؛ انصح بمراجعة مهندس زراعي. لو السؤال مش زراعي، رجّعه بلطف للموضوع. '
        . 'خليك مختصر: 3-6 جمل.';

    $input = [];
    if ($transcript !== '') {
        $input[] = ['type' => 'text', 'text' => "سياق المحادثة السابقة:\n" . $transcript];
    }
    $input[] = ['type' => 'text', 'text' => $message];

    $res = gh_gemini_call($input, $system, 800, 0.6);
    if (!$res['ok']) {
        gh_fail(
            'upstream_error',
            'المساعد مش راجعة دلوقتي. جرّب تاني بعد شوية.',
            'AI provider error',
            502,
            gh_debug() ? ['debug' => $res['error']] : []
        );
    }
    $answer = trim($res['text']);
    if ($answer === '') {
        gh_fail('upstream_error', 'المساعد رجّع رد فاضي. جرّب تصيغ السؤال بشكل تاني.', 'Empty AI response', 502);
    }

    gh_exec(
        'INSERT INTO chat_messages (user_id, session_id, role, content, created_at) VALUES (?,?,?,?,?)',
        [(int) $user['id'], $sessionId, 'user', $message, gh_now()]
    );
    gh_exec(
        'INSERT INTO chat_messages (user_id, session_id, role, content, created_at) VALUES (?,?,?,?,?)',
        [(int) $user['id'], $sessionId, 'assistant', $answer, gh_now()]
    );

    gh_ok(['reply' => $answer, 'session_id' => $sessionId, 'model' => $svc['model']]);
}
