<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** ردود JSON موحّدة. كل رد فيه ok، ورسالة عربي/إنجليزي، وكود مفهوم للواجهة. */

function gh_json($payload, $status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function gh_ok($data = [], $status = 200)
{
    $out = ['ok' => true];
    if (is_array($data)) {
        $out += $data;
    } else {
        $out['data'] = $data;
    }
    gh_json($out, $status);
}

/**
 * خطأ موحّد.
 * code: validation | unauthorized | forbidden | not_found | conflict |
 *       rate_limited | not_configured | server_error | bad_request
 */
function gh_fail($code, $message_ar, $message_en = null, $status = 400, $extra = [])
{
    $out = [
        'ok'         => false,
        'code'       => $code,
        'message'    => $message_ar,
        'message_en' => $message_en !== null ? $message_en : $message_ar,
    ];
    if ($extra) {
        $out += $extra;
    }
    gh_json($out, $status);
}

/** خدمة لسه مش مربوطة: رد واضح بدل ما نفبرك نتيجة. */
function gh_not_configured($service, $message_ar, $message_en, $extra = [])
{
    $extra['service'] = $service;
    gh_fail('not_configured', $message_ar, $message_en, 503, $extra);
}
