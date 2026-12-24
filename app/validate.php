<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** تحقق من المدخلات + تطبيع أرقام الموبايل المصرية. */

function gh_body()
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $raw = file_get_contents('php://input');
    $ctype = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    if ($raw === '' || $raw === false) {
        $body = [];
        return $body;
    }
    if (stripos($ctype, 'application/json') !== false) {
        $decoded = json_decode($raw, true);
        $body = is_array($decoded) ? $decoded : [];
    } else {
        $body = $_POST;
    }
    return $body;
}

function gh_input($key, $default = null)
{
    $b = gh_body();
    if (array_key_exists($key, $b)) {
        return $b[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    return $default;
}

function gh_require_method($method)
{
    $actual = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($actual !== strtoupper($method)) {
        gh_fail('bad_request', 'طريقة الطلب غير مسموحة', 'Method not allowed', 405);
    }
}

/** حماية من CSRF: أي تعديل لازم JSON، والفورم العادي مش هيقدر يبعته cross-site. */
function gh_require_json_post()
{
    gh_require_method('POST');
    $ctype = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    if (stripos($ctype, 'application/json') === false) {
        gh_fail('bad_request', 'الطلب لازم يكون JSON', 'Expected application/json', 415);
    }
}

function gh_text($value, $max = 255)
{
    if (is_array($value) || is_object($value)) {
        return '';
    }
    $s = trim((string) $value);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    if (function_exists('mb_substr')) {
        $s = mb_substr($s, 0, $max, 'UTF-8');
    } else {
        $s = substr($s, 0, $max);
    }
    return $s;
}

function gh_num($value)
{
    if (is_bool($value) || $value === null || $value === '') {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    return (float) $value;
}

function gh_int($value, $default = null)
{
    $n = gh_num($value);
    return $n === null ? $default : (int) $n;
}

/** تطبيع رقم الموبايل: 01xxxxxxxxx لمصر، أو 10-15 رقم لدولة تانية. */
function gh_norm_phone($raw)
{
    $d = preg_replace('/\D+/', '', (string) $raw);
    if ($d === '') {
        return null;
    }
    if (strlen($d) === 12 && substr($d, 0, 2) === '20') {
        $d = '0' . substr($d, 2);
    } elseif (strlen($d) === 10 && $d[0] === '1') {
        $d = '0' . $d;
    }
    if (preg_match('/^01[0-9]{9}$/', $d)) {
        return $d;
    }
    if (preg_match('/^[0-9]{10,15}$/', $d)) {
        return $d;
    }
    return null;
}

/** إخفاء جزء من الرقم عند عرضه لغيره. */
function gh_mask_phone($phone)
{
    $d = preg_replace('/\D+/', '', (string) $phone);
    if (strlen($d) < 6) {
        return '•••';
    }
    return substr($d, 0, 4) . str_repeat('•', max(0, strlen($d) - 7)) . substr($d, -3);
}

function gh_first_name($name)
{
    $name = trim((string) $name);
    if ($name === '') {
        return '';
    }
    $parts = preg_split('/\s+/u', $name);
    return $parts[0];
}
