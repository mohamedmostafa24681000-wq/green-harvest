<?php
/** تحميل كل الطبقات + إعدادات الأخطاء. */

if (!defined('GH_APP')) {
    define('GH_APP', true);
}

require __DIR__ . '/config.php';

$env = gh_env();
error_reporting(E_ALL);
ini_set('display_errors', gh_debug() ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
date_default_timezone_set((string) gh_config('app.timezone', 'Africa/Cairo'));

// أي خطأ فادح يرجّع JSON واضح بدل صفحة HTML
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e === null || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    gh_log('fatal', $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'ok'         => false,
        'code'       => 'server_error',
        'message'    => 'حصل خطأ في السيرفر. جرّب تاني بعد شوية.',
        'message_en' => 'Server error',
    ], JSON_UNESCAPED_UNICODE);
});

require __DIR__ . '/response.php';
require __DIR__ . '/db.php';
require __DIR__ . '/validate.php';
require __DIR__ . '/ratelimit.php';
require __DIR__ . '/services.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/otp.php';
