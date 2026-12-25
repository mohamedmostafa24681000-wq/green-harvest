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
        'ai/intent'   => 'gh_ai_intent',
    ];
}

function gh_gemini_endpoint()
{
    $custom = trim((string) gh_config('services.gemini.endpoint', ''));
    return $custom !== '' ? $custom : 'https://generativelanguage.googleapis.com/v1beta/interactions';
}

/**
 * إصدار الـInteractions API. من غيره الـendpoint بيرفض شكل الـinput القديم
 * و يرجّع 400: "use step_list input format instead of turn_list".
 */
function gh_gemini_api_revision()
{
    $rev = trim((string) gh_config('services.gemini.api_revision', '2026-05-20'));
    return $rev !== '' ? $rev : '2026-05-20';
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

    // سلسلة قصيرة: كل موديل بيتجرّب بس لما اللي قبله يرجع 429 (الحصة اليومية خلصت)
    // أو 5xx. مفيش تجربة موديلات على حساب سرعة الرد.
    $models = gh_gemini_models($svc);
    $timeout = max(10, (int) gh_config('services.gemini.timeout_seconds', 60));
    // سقف إجمالي للطلب كله، عشان العميل ما يستناش دقيقة كاملة لو كل الموديلات مزنوقة.
    $budget = max($timeout, (int) gh_config('services.gemini.total_budget_seconds', 100));
    @set_time_limit($budget + 20);
    $deadline = microtime(true) + $budget;

    $last = ['ok' => false, 'status' => 0, 'error' => 'no_model', 'text' => ''];
    foreach ($models as $m) {
        $attempt = 0;
        while (true) {
            $attempt++;
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 5) {
                return $last;
            }
            $res = gh_gemini_call_model($m, $input, $systemInstruction, $maxTokens, $temperature, min($timeout, $remaining));
            if ($res['ok']) {
                return $res;
            }
            $last = $res;
            // الحصة أو السيرفر: الموديل ده مش هينفع دلوقتي، نروح للي بعده على طول.
            if (gh_gemini_switch_model($res)) {
                gh_log('gemini_model_fallback', $m . ' -> ' . $res['error']);
                continue 2;
            }
            // timeout أو مشكلة شبكة: محاولة تانية لنفس الموديل، و بعدها ننقل.
            if ((int) $res['status'] === 0 && $attempt < 2) {
                gh_log('gemini_retry', $m . ' -> ' . $res['error']);
                usleep(1200000);
                continue;
            }
            // خطأ في الطلب نفسه (400/404): مفيش فايدة من التكرار أو من موديل تاني.
            return $res;
        }
    }
    return $last;
}

/** الموديلات اللي ممكن نستخدمها، بترتيب السرعة المقاسة. 3 بالكتير. */
function gh_gemini_models(array $svc)
{
    $list = array_merge([$svc['model']], (array) gh_config('services.gemini.fallback_models', []));
    $clean = [];
    foreach ($list as $m) {
        $m = trim((string) $m);
        if ($m !== '' && !in_array($m, $clean, true)) {
            $clean[] = $m;
        }
    }
    return array_slice($clean, 0, 3);
}

/** هل نجرّب الموديل اللي بعده؟ حصة خلصت (429) أو سيرفر واقع (5xx). */
function gh_gemini_switch_model(array $res)
{
    $status = (int) $res['status'];
    if ($status === 429 || $status >= 500) {
        return true;
    }
    $err = strtolower((string) $res['error']);
    foreach (['high demand', 'overloaded', 'rate limit'] as $needle) {
        if (strpos($err, $needle) !== false) {
            return true;
        }
    }
    return false;
}

/** نداء لموديل واحد محدد. */
function gh_gemini_call_model($model, array $input, $systemInstruction, $maxTokens, $temperature, $timeout = null)
{
    $svc = gh_service_gemini();
    // الـinput في الـInteractions API عبارة عن step_list مش turns:
    // كل اللي بيستدعي gh_gemini_call() بيبعت content parts، فبنلفّها في step واحد نوعه user_input.
    $stepTypes = ['user_input', 'model_output', 'function_call', 'function_result', 'thought'];
    $alreadySteps = false;
    foreach ($input as $item) {
        if (is_array($item) && isset($item['type']) && in_array($item['type'], $stepTypes, true)) {
            $alreadySteps = true;
            break;
        }
    }
    $steps = $alreadySteps ? array_values($input) : [['type' => 'user_input', 'content' => array_values($input)]];

    $gen = [
        'temperature'       => $temperature,
        'max_output_tokens' => $maxTokens,
    ];
    // التفكير الداخلي هو أغلب الوقت: 552 توكن تفكير مقابل 131 توكن رد.
    // minimal بيوقّفه، فالرد بينزل من ~20 ثانية لـ~2-5 ثواني بنفس الجودة الظاهرة.
    $thinking = trim((string) gh_config('services.gemini.thinking_level', 'minimal'));
    if ($thinking !== '') {
        $gen['thinking_level'] = $thinking;
    }
    $body = [
        'model'              => $model,
        'input'              => $steps,
        'generation_config'  => $gen,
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
            'Api-Revision: ' . gh_gemini_api_revision(),
            'x-goog-api-key: ' . trim((string) gh_config('services.gemini.api_key', '')),
        ],
        CURLOPT_RETURNTRANSFER => true,
        // لكل موديل: لو الأساسي مزنوق، نجرّب البديل بدل ما نعلّق المستخدم للأبد.
        CURLOPT_TIMEOUT        => (int) ($timeout !== null ? $timeout : gh_config('services.gemini.timeout_seconds', 60)),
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
    ], $system, 900, 0.3);

    if (!$res['ok']) {
        @unlink($file['path']);
        $quota = (int) $res['status'] === 429;
        gh_fail(
            'upstream_error',
            $quota
                ? 'التحليل وصل لحد الاستخدام المجاني النهارده. جرّب تاني بعد ما الحد يتجدد.'
                : 'خدمة التحليل مش راجعة دلوقتي. جرّب تاني بعد شوية.',
            $quota ? 'Daily AI quota reached' : 'AI provider error',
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

    // آخر 4 رسايل بس كسياق: كل رسالة زيادة بتطوّل الطلب من غير فايدة.
    $history = gh_all(
        'SELECT role, content FROM chat_messages WHERE session_id = ? ORDER BY id DESC LIMIT 4',
        [$sessionId]
    );
    $history = array_reverse($history);
    $transcript = '';
    foreach ($history as $h) {
        $who = $h['role'] === 'user' ? 'المستخدم' : 'المساعد';
        $transcript .= $who . ': ' . $h['content'] . "\n";
    }

    // برومبت قصير عن قصد: كل كلمة زيادة في السياق بتتكرر على كل رسالة.
    $system = 'مساعد Green Harvest للفلاح المصري: عربي مصري بسيط، 3-6 جمل، '
        . 'نصايح آمنة من غير جرعات مبيدات، ورجّع أي سؤال مش زراعي للموضوع بهدوء.';

    $input = [];
    if ($transcript !== '') {
        $input[] = ['type' => 'text', 'text' => "سياق المحادثة السابقة:\n" . $transcript];
    }
    $input[] = ['type' => 'text', 'text' => $message];

    $res = gh_gemini_call($input, $system, 600, 0.6);
    if (!$res['ok']) {
        // لو السبب إن حد الاستخدام المجاني اليومي خلص، نقولها بصراحة بدل 502 مبهم.
        $quota = (int) $res['status'] === 429;
        gh_fail(
            'upstream_error',
            $quota
                ? 'المساعد وصل لحد الرسايل المجانية النهارده. جرّب تاني بعد ما الحد يتجدد.'
                : 'المساعد مش راجعة دلوقتي. جرّب تاني بعد شوية.',
            $quota ? 'Daily AI quota reached' : 'AI provider error',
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

/* ============================================================
 * التحكم الصوتي على مستوى الموقع.
 * الكلام الحر (عربي مصري) بيتحوّل لأمر منظم بـGemini،
 * والسيرفر بيتحقق من الأمر قبل ما يرجعه للواجهة.
 * الأمر نفسه مش بينفّذ أي حاجة حساسة هنا: الواجهة هي اللي بتنفّذ،
 * والنشر/الطلب بيفضل محتاج تأكيد من المستخدم في الفورم.
 * ============================================================ */

/** الأوامر المسموحة و الباراميترات المسموحة لكل أمر. */
function gh_voice_action_schema()
{
    return [
        'navigate'       => ['target'],
        'filter_market'  => ['crop', 'governorate', 'max_price', 'qty'],
        'open_listing'   => ['crop', 'listing_id'],
        'publish_crop'   => ['crop', 'quantity_kg', 'price_per_kg', 'governorate', 'area', 'note'],
        'order_crop'     => ['crop', 'listing_id', 'quantity_kg', 'note'],
        'find_charity'   => ['governorate', 'area'],
        'start_diagnose' => [],
        'ask_assistant'  => ['question'],
        'set_language'   => ['lang'],
        'set_theme'      => ['theme'],
        'read_screen'    => [],
        'help'           => [],
        'unknown'        => [],
    ];
}

function gh_ai_intent()
{
    gh_require_json_post();

    $svc = gh_service_gemini();
    if (!$svc['configured']) {
        gh_not_configured(
            'gemini',
            'التحكم بالصوت محتاج المساعد الذكي، و مفتاح Gemini مش متضاف على السيرفر لسه.',
            'Voice control needs the AI assistant, and no Gemini API key is set on the server yet.'
        );
    }

    $user = gh_current_user();
    $who = gh_ip() . '|' . ($user ? (int) $user['id'] : 'guest');
    if (!gh_rate_hit('ai_intent', $who, 90, 3600)) {
        gh_fail('rate_limited', 'أوامر صوتية كتير في وقت قصير. استنى دقيقة و جرّب.', 'Too many voice commands', 429);
    }

    $text = gh_text(gh_input('transcript'), 400);
    if (mb_strlen($text) < 1) {
        gh_fail('validation', 'مسِمتش كلام واضح. جرّب تاني.', 'No transcript received', 422);
    }
    $lang = strtolower(gh_text(gh_input('lang'), 4)) === 'en' ? 'en' : 'ar';
    $page = gh_text(gh_input('page'), 40);
    $screen = gh_text(gh_input('screen'), 600);

    $system = 'أنت محوّل أوامر صوتية لتطبيق Green Harvest (منصة زراعية مصرية). '
        . 'بتاخد كلام حر بالعامية المصرية أو الإنجليزي و بتحوّله لأمر منظم في JSON بس، بدون أي كلام تاني. '
        . "شكل الرد المطلوب حرفياً:\n"
        . '{"action":"<اسم الأمر>","params":{...},"say":"<جملة قصيرة للمستخدم بلغته>"}' . "\n"
        . "الأوامر المسموحة و باراميتراتها:\n"
        . "- navigate: target = home|features|doctor|market|charity|academy|account\n"
        . "- filter_market: crop (نص)، governorate (نص)، max_price (رقم)، qty (رقم)\n"
        . "- open_listing: crop (نص) أو listing_id (رقم)\n"
        . "- publish_crop: crop، quantity_kg (رقم)، price_per_kg (رقم)، governorate، area، note\n"
        . "- order_crop: crop أو listing_id، quantity_kg (رقم)، note\n"
        . "- find_charity: governorate، area\n"
        . "- start_diagnose: بدون باراميترات\n"
        . "- ask_assistant: question (نص سؤال المستخدم زي ما هو)\n"
        . "- set_language: lang = ar|en\n"
        . "- set_theme: theme = dark|light\n"
        . "- read_screen: بدون باراميترات\n"
        . "- help: بدون باراميترات\n"
        . "- unknown: لو الأمر مش واضح أو مش من دول\n"
        . "قواعد: استخدم أسماء المحاصيل زي ما المستخدم قالها. الأرقام أرقام مش كلام. "
        . "لو المستخدم قال كمية و سعر، حطهم في publish_crop. "
        . "لو طلب يشوف أو يشتري محصول معين، استخدم open_listing أو order_crop. "
        . "لو سأل سؤال زراعي، استخدم ask_assistant و انقل السؤال زي ما هو. "
        . "لو طلب يغيّر اللغة أو الوضع الليلي، استخدم set_language أو set_theme. "
        . "جملة say تكون قصيرة (أقل من 12 كلمة) و بنفس لغة المستخدم، و بتقول إنك هتعمل إيه. "
        . 'لو مش متأكد، ارجع action=unknown و اسأل المستخدم يوضح.';

    $input = [];
    $ctx = 'الصفحة الحالية: ' . ($page !== '' ? $page : 'home') . "\n";
    if ($screen !== '') {
        $ctx .= 'ملخص اللي على الشاشة: ' . $screen . "\n";
    }
    $input[] = ['type' => 'text', 'text' => $ctx . 'لغة المستخدم: ' . $lang];
    $input[] = ['type' => 'text', 'text' => 'كلام المستخدم: ' . $text];

    $res = gh_gemini_call($input, $system, 1200, 0.15);
    if (!$res['ok']) {
        gh_fail(
            'upstream_error',
            'التحكم بالصوت مش شغال دلوقتي: خدمة الذكاء الاصطناعي مش بترد. جرّب تاني بعد شوية.',
            'Voice control is unavailable: the AI service did not answer.',
            502,
            gh_debug() ? ['debug' => $res['error']] : []
        );
    }

    $data = gh_extract_json($res['text']);
    if (!is_array($data)) {
        gh_fail(
            'upstream_error',
            'مقدرناش نفهم الأمر ده. جرّب تقوله بشكل تاني.',
            'Could not understand that command. Try saying it differently.',
            502
        );
    }

    $schema = gh_voice_action_schema();
    $action = isset($data['action']) ? strtolower(trim((string) $data['action'])) : 'unknown';
    if (!isset($schema[$action])) {
        $action = 'unknown';
    }

    $params = [];
    $rawParams = (isset($data['params']) && is_array($data['params'])) ? $data['params'] : [];
    foreach ($schema[$action] as $key) {
        if (!array_key_exists($key, $rawParams) || is_array($rawParams[$key])) {
            continue;
        }
        $value = $rawParams[$key];
        if (in_array($key, ['max_price', 'qty', 'quantity_kg', 'price_per_kg', 'listing_id'], true)) {
            $num = (float) $value;
            if ($num > 0 && $num < 1000000) {
                $params[$key] = $num;
            }
        } elseif ($key === 'target') {
            $target = strtolower(trim((string) $value));
            $allowed = ['home', 'features', 'doctor', 'market', 'charity', 'academy', 'account'];
            $params[$key] = in_array($target, $allowed, true) ? $target : 'home';
        } elseif ($key === 'lang') {
            $params[$key] = strtolower(trim((string) $value)) === 'en' ? 'en' : 'ar';
        } elseif ($key === 'theme') {
            $params[$key] = strtolower(trim((string) $value)) === 'dark' ? 'dark' : 'light';
        } else {
            $clean = trim((string) $value);
            if ($clean !== '') {
                $params[$key] = mb_substr($clean, 0, 160);
            }
        }
    }

    $say = isset($data['say']) ? gh_text($data['say'], 300) : '';
    if ($say === '') {
        $say = $action === 'unknown'
            ? ($lang === 'en' ? 'I did not get that. Can you say it again?' : 'مش فهمت الأمر. تقوله تاني؟')
            : ($lang === 'en' ? 'Okay.' : 'تمام.');
    }

    gh_audit('voice_intent', ['action' => $action], $user ? (int) $user['id'] : null);

    gh_ok([
        'action' => $action,
        'params' => (object) $params,
        'say'    => $say,
        'heard'  => $text,
        'model'  => $svc['model'],
    ]);
}
