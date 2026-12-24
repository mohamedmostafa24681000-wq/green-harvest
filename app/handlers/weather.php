<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * الطقس و التنبيهات الزراعية (OpenWeather).
 * بنستخدم endpoints الخطة المجانية: /data/2.5/weather و /data/2.5/forecast.
 */

function gh_weather_routes()
{
    return [
        'weather/current' => 'gh_weather_current',
        'weather/alerts'  => 'gh_weather_alerts',
    ];
}

function gh_weather_coords()
{
    $lat = gh_num(gh_input('lat'));
    $lng = gh_num(gh_input('lng'));
    if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
        gh_fail('validation', 'مطلوب موقع صحيح (lat/lng)', 'Valid lat/lng required', 422);
    }
    return [(float) $lat, (float) $lng];
}

function gh_weather_get($path, array $query)
{
    $svc = gh_service_weather();
    if (!$svc['configured']) {
        gh_not_configured(
            'openweather',
            'خدمة الطقس مش متفعّلة لسه: مفتاح OpenWeather مش مضاف.',
            'Weather is not configured yet: no OpenWeather API key.'
        );
    }
    $query['appid'] = trim((string) gh_config('services.openweather.api_key', ''));
    $url = 'https://api.openweathermap.org' . $path . '?' . http_build_query($query);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $status < 200 || $status >= 300) {
        gh_log('weather_http_error', $status . ' ' . substr((string) $raw, 0, 200));
        gh_fail('upstream_error', 'خدمة الطقس مش راجعة دلوقتي.', 'Weather provider error', 502);
    }
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        gh_fail('upstream_error', 'رد غير مفهوم من خدمة الطقس.', 'Bad weather response', 502);
    }
    return $data;
}

function gh_weather_current()
{
    gh_require_method('GET');
    list($lat, $lng) = gh_weather_coords();
    gh_rate_hit('weather', gh_ip(), 120, 3600);

    $d = gh_weather_get('/data/2.5/weather', [
        'lat'   => $lat,
        'lon'   => $lng,
        'units' => 'metric',
        'lang'  => 'ar',
    ]);

    $main = isset($d['main']) ? $d['main'] : [];
    $wind = isset($d['wind']) ? $d['wind'] : [];
    $weather = isset($d['weather'][0]) ? $d['weather'][0] : [];

    gh_ok([
        'place'       => isset($d['name']) ? $d['name'] : '',
        'temp_c'      => isset($main['temp']) ? round((float) $main['temp'], 1) : null,
        'feels_c'     => isset($main['feels_like']) ? round((float) $main['feels_like'], 1) : null,
        'humidity'    => isset($main['humidity']) ? (int) $main['humidity'] : null,
        'wind_mps'    => isset($wind['speed']) ? round((float) $wind['speed'], 1) : null,
        'description' => isset($weather['description']) ? $weather['description'] : '',
        'icon'        => isset($weather['icon']) ? $weather['icon'] : '',
        'observed_at' => isset($d['dt']) ? gmdate('c', (int) $d['dt']) : null,
    ]);
}

/** تنبيهات بسيطة من توقعات 5 أيام: مطر، حرارة، رياح، برد. */
function gh_weather_alerts()
{
    gh_require_method('GET');
    list($lat, $lng) = gh_weather_coords();
    gh_rate_hit('weather', gh_ip(), 120, 3600);

    $d = gh_weather_get('/data/2.5/forecast', [
        'lat'   => $lat,
        'lon'   => $lng,
        'units' => 'metric',
        'lang'  => 'ar',
    ]);

    $list = isset($d['list']) && is_array($d['list']) ? $d['list'] : [];
    $alerts = [];
    $rainTotal = 0.0;
    $maxTemp = -100.0;
    $minTemp = 100.0;
    $maxWind = 0.0;
    $next = array_slice($list, 0, 8); // أول 24 ساعة تقريباً

    foreach ($next as $slot) {
        if (isset($slot['rain']['3h'])) {
            $rainTotal += (float) $slot['rain']['3h'];
        }
        if (isset($slot['main']['temp_max'])) {
            $maxTemp = max($maxTemp, (float) $slot['main']['temp_max']);
        }
        if (isset($slot['main']['temp_min'])) {
            $minTemp = min($minTemp, (float) $slot['main']['temp_min']);
        }
        if (isset($slot['wind']['speed'])) {
            $maxWind = max($maxWind, (float) $slot['wind']['speed']);
        }
    }

    if ($rainTotal >= 5) {
        $alerts[] = ['level' => 'high', 'type' => 'rain', 'title' => 'مطر غزير متوقع', 'detail' => 'متوقع حوالي ' . round($rainTotal, 1) . ' مم في الـ24 ساعة الجاية. أجّل الرش و التسميد، و اتأكد من الصرف.'];
    } elseif ($rainTotal >= 1) {
        $alerts[] = ['level' => 'medium', 'type' => 'rain', 'title' => 'مطر خفيف متوقع', 'detail' => 'متوقع حوالي ' . round($rainTotal, 1) . ' مم. ممكن تأجل الري لو الأرض هتاخد كفايتها.'];
    }
    if ($maxTemp >= 38) {
        $alerts[] = ['level' => 'high', 'type' => 'heat', 'title' => 'حرارة عالية', 'detail' => 'أعلى حرارة متوقعة ' . round($maxTemp, 0) . '°. اروي الفجر أو بعد المغرب و تجنّب الرش في الشمس.'];
    }
    if ($minTemp <= 5) {
        $alerts[] = ['level' => 'medium', 'type' => 'cold', 'title' => 'برد ليلي', 'detail' => 'أقل حرارة متوقعة ' . round($minTemp, 0) . '°. خد بالك من الشتلات الحساسة.'];
    }
    if ($maxWind >= 10) {
        $alerts[] = ['level' => 'medium', 'type' => 'wind', 'title' => 'رياح قوية', 'detail' => 'سرعة رياح متوقعة لحد ' . round($maxWind, 1) . ' م/ث. الرش بالمرشات هيتأثر.'];
    }

    gh_ok([
        'place'        => isset($d['city']['name']) ? $d['city']['name'] : '',
        'window_hours' => 24,
        'rain_mm'      => round($rainTotal, 1),
        'max_temp_c'   => $maxTemp > -100 ? round($maxTemp, 1) : null,
        'min_temp_c'   => $minTemp < 100 ? round($minTemp, 1) : null,
        'max_wind_mps' => round($maxWind, 1),
        'alerts'       => $alerts,
        'checked_at'   => gmdate('c'),
    ]);
}
