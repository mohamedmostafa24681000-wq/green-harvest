<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** حالة الخدمات الخارجية: كل حاجة لسه مش مربوطة بتقول كده بوضوح. */

function gh_service_gemini()
{
    $key = trim((string) gh_config('services.gemini.api_key', ''));
    return [
        'configured' => $key !== '',
        'provider'   => 'gemini',
        'model'      => (string) gh_config('services.gemini.model', 'gemini-2.5-flash'),
    ];
}

function gh_service_weather()
{
    // Open-Meteo: مفيش مفتاح، فالميزة متفعّلة دايمًا. (الترخيص المجاني للتقييم فقط،
    // مش للاستخدام التجاري — راجع الملاحظة في app/handlers/weather.php.)
    return ['configured' => true, 'provider' => 'open-meteo'];
}

function gh_service_otp()
{
    $cfg = gh_config('services.otp');
    $channels = [];
    foreach (['sms', 'email', 'whatsapp', 'dev'] as $ch) {
        $channels[$ch] = (bool) (isset($cfg[$ch]['enabled']) ? $cfg[$ch]['enabled'] : false);
    }
    if (gh_env() !== 'development') {
        $channels['dev'] = false;
    }
    $default = (string) (isset($cfg['default_channel']) ? $cfg['default_channel'] : 'email');
    $available = array_keys(array_filter($channels));
    if (!in_array($default, $available, true)) {
        $default = $available ? $available[0] : null;
    }
    return [
        'configured' => count($available) > 0,
        'channels'   => $channels,
        'available'  => $available,
        'default'    => $default,
    ];
}

function gh_meta()
{
    $ai = gh_service_gemini();
    $weather = gh_service_weather();
    $otp = gh_service_otp();
    return [
        'site'     => (string) gh_config('app.site_name', 'Green Harvest'),
        'env'      => gh_env(),
        'features' => [
            'ai'       => ['configured' => $ai['configured'], 'provider' => 'gemini', 'model' => $ai['model']],
            'chatbot'  => ['configured' => $ai['configured'], 'provider' => 'gemini'],
            'weather'  => ['configured' => $weather['configured'], 'provider' => 'open-meteo'],
            'maps'     => ['configured' => true, 'provider' => 'leaflet+openstreetmap', 'needs_key' => false],
            'otp'      => $otp,
            'database' => ['connected' => gh_db_connected(), 'driver' => gh_db_driver()],
        ],
        'require_phone_verified' => (bool) gh_config('security.require_phone_verified', true),
        'whatsapp_contact'       => (string) gh_config('app.whatsapp_contact', ''),
    ];
}
