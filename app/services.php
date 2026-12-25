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

/**
 * هل القناة دي فعلاً قادرة تبعت كود دلوقتي؟ (مش مجرد "مفعّلة" في الإعدادات)
 * الهدف: مفيش زرار في الواجهة بيوعد بحاجة السيرفر مش قادر يعملها.
 */
function gh_otp_email_deliverable()
{
    $cfg = gh_config('services.otp.email');
    if (empty($cfg['enabled'])) {
        return false;
    }
    $from = isset($cfg['from']) ? trim((string) $cfg['from']) : '';
    if ($from === '') {
        return false;
    }
    $provider = isset($cfg['provider']) ? strtolower(trim((string) $cfg['provider'])) : '';
    if ($provider === 'brevo' || $provider === 'resend') {
        return !empty($cfg['api_key']);
    }
    if ($provider === 'smtp') {
        $smtp = (isset($cfg['smtp']) && is_array($cfg['smtp'])) ? $cfg['smtp'] : [];
        return !empty($smtp['host']) && !empty($smtp['user']) && !empty($smtp['pass']);
    }
    // mail() مش متاحة على الاستضافة السحابية، فمفيش provider = مفيش إرسال
    return false;
}

function gh_otp_whatsapp_deliverable()
{
    $cfg = gh_config('services.otp.whatsapp');
    return !empty($cfg['enabled'])
        && !empty($cfg['phone_number_id'])
        && !empty($cfg['token'])
        && !empty($cfg['template']); // من غير قالب authentication الرسالة مش هتتقبل
}

function gh_otp_sms_deliverable()
{
    $cfg = gh_config('services.otp.sms');
    return !empty($cfg['enabled']) && !empty($cfg['provider']) && !empty($cfg['api_key']);
}

function gh_otp_channel_deliverable($channel)
{
    switch ((string) $channel) {
        case 'email':
            return gh_otp_email_deliverable();
        case 'whatsapp':
            return gh_otp_whatsapp_deliverable();
        case 'sms':
            return gh_otp_sms_deliverable();
        case 'dev':
            return gh_env() === 'development';
    }
    return false;
}

function gh_otp_any_deliverable()
{
    foreach (['email', 'whatsapp', 'sms', 'dev'] as $ch) {
        if (gh_otp_channel_deliverable($ch)) {
            return true;
        }
    }
    return false;
}

function gh_service_otp()
{
    $channels = [];
    foreach (['sms', 'email', 'whatsapp', 'dev'] as $ch) {
        $channels[$ch] = gh_otp_channel_deliverable($ch);
    }
    $cfg = gh_config('services.otp');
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
