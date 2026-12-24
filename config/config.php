<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * الإعدادات.
 * الأولوية: متغيرات البيئة (الاستضافة السحابية) ثم config.local.php ثم القيم الافتراضية.
 * ممنوع تحط أي مفتاح أو كلمة سر في ملف عام أو مستودع عام.
 */
$cfg = require __DIR__ . '/config.example.php';

// ملف محلي اختياري (على الاستضافة المشتركة) - مش بيتوزع ولا بيترفع على Git.
$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $local = require $localFile;
    if (is_array($local)) {
        $cfg = array_replace_recursive($cfg, $local);
    }
}

// بعض البيئات (Apache/mod_php) مش بتوصّل متغيرات البيئة لـgetenv، فبندور كمان
// في $_SERVER و $_ENV. الأولوية دايمًا لمتغير البيئة الحقيقي.
$env = function ($key, $default = null) {
    $v = getenv($key);
    if ($v === false || $v === '') {
        $v = isset($_SERVER[$key]) ? $_SERVER[$key] : (isset($_ENV[$key]) ? $_ENV[$key] : false);
    }
    if ($v === false || $v === '') {
        return $default;
    }
    return $v;
};

$driver = $env('DB_DRIVER');
if ($driver !== null) {
    $cfg['db']['driver'] = $driver;
}
if ($env('DB_HOST') !== null) { $cfg['db']['host'] = $env('DB_HOST'); }
if ($env('DB_PORT') !== null) { $cfg['db']['port'] = (int) $env('DB_PORT'); }
if ($env('DB_NAME') !== null) { $cfg['db']['name'] = $env('DB_NAME'); }
if ($env('DB_USER') !== null) { $cfg['db']['user'] = $env('DB_USER'); }
if ($env('DB_PASS') !== null) { $cfg['db']['pass'] = $env('DB_PASS'); }
if ($env('DB_SQLITE_PATH') !== null) { $cfg['db']['path'] = $env('DB_SQLITE_PATH'); }

if ($env('APP_ENV') !== null) { $cfg['app']['env'] = $env('APP_ENV'); }
if ($env('APP_DEBUG') !== null) { $cfg['app']['debug'] = $env('APP_DEBUG') === '1'; }
if ($env('APP_BASE_URL') !== null) { $cfg['app']['base_url'] = $env('APP_BASE_URL'); }
if ($env('WHATSAPP_CONTACT') !== null) { $cfg['app']['whatsapp_contact'] = $env('WHATSAPP_CONTACT'); }

if ($env('OWNER_EMAIL') !== null) { $cfg['owner']['email'] = trim((string) $env('OWNER_EMAIL')); }
if ($env('OWNER_PHONE') !== null) { $cfg['owner']['phone'] = trim((string) $env('OWNER_PHONE')); }

if ($env('GEMINI_API_KEY') !== null) { $cfg['services']['gemini']['api_key'] = $env('GEMINI_API_KEY'); }
if ($env('GEMINI_MODEL') !== null) { $cfg['services']['gemini']['model'] = $env('GEMINI_MODEL'); }
if ($env('OPENWEATHER_API_KEY') !== null) { $cfg['services']['openweather']['api_key'] = $env('OPENWEATHER_API_KEY'); }

if ($env('OTP_CHANNEL') !== null) { $cfg['services']['otp']['default_channel'] = $env('OTP_CHANNEL'); }
if ($env('MAIL_PROVIDER') !== null) { $cfg['services']['otp']['email']['provider'] = $env('MAIL_PROVIDER'); }
if ($env('MAIL_API_KEY') !== null) { $cfg['services']['otp']['email']['api_key'] = $env('MAIL_API_KEY'); }
if ($env('MAIL_FROM') !== null) { $cfg['services']['otp']['email']['from'] = $env('MAIL_FROM'); }
if ($env('MAIL_FROM_NAME') !== null) { $cfg['services']['otp']['email']['from_name'] = $env('MAIL_FROM_NAME'); }
if ($env('OTP_EMAIL_ENABLED') !== null) { $cfg['services']['otp']['email']['enabled'] = $env('OTP_EMAIL_ENABLED') === '1'; }

// مفتاح مؤقت للتجربة: 0 = يسمح للنشر والطلب من غير تأكيد رقم. الافتراضي 1 (آمن).
if ($env('REQUIRE_PHONE_VERIFIED') !== null) { $cfg['security']['require_phone_verified'] = $env('REQUIRE_PHONE_VERIFIED') === '1'; }

return $cfg;
