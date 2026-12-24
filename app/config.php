<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** تحميل الإعدادات مع قيم افتراضية آمنة. */
function gh_config($path = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $defaults = require __DIR__ . '/../config/config.example.php';
        $file = __DIR__ . '/../config/config.php';
        $local = is_file($file) ? require $file : [];
        if (!is_array($local)) {
            $local = [];
        }
        $cfg = gh_config_merge($defaults, $local);
    }
    if ($path === null) {
        return $cfg;
    }
    $node = $cfg;
    foreach (explode('.', $path) as $key) {
        if (!is_array($node) || !array_key_exists($key, $node)) {
            return $default;
        }
        $node = $node[$key];
    }
    return $node;
}

function gh_config_merge(array $base, array $over)
{
    foreach ($over as $k => $v) {
        if (is_array($v) && isset($base[$k]) && is_array($base[$k])) {
            $base[$k] = gh_config_merge($base[$k], $v);
        } else {
            $base[$k] = $v;
        }
    }
    return $base;
}

function gh_env()
{
    return (string) gh_config('app.env', 'production');
}

function gh_debug()
{
    return (bool) gh_config('app.debug', false) || gh_env() === 'development';
}
