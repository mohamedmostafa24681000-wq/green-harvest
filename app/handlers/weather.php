<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * الطقس و التنبيهات الزراعية — Open-Meteo (open-meteo.com).
 *
 * ليه Open-Meteo: مفيش مفتاح و مفيش تسجيل، فالميزة شغالة على طول.
 * ملاحظة مهمة: الطبقة المجانية من Open-Meteo مخصّصة للتقييم و النماذج الأولية
 * و مش مرخّصة للاستخدام التجاري. لو المشروع اتحوّل لمنتج تجاري، لازم اتفاق
 * ترخيص تجاري مع Open-Meteo أو مزوّد تاني (زي OpenWeather) قبل الإطلاق.
 * (الملاحظة دي مقصودة تكون هنا في الكود عشان ما تتنسيش.)
 *
 * التوثيق: https://open-meteo.com/en/docs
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

/** نداء واحد لـOpen-Meteo. بيرجّع مصفوفة الرد أو بيوقف بخطأ واضح. */
function gh_weather_get(array $query)
{
    $query['timezone'] = 'auto';
    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query($query);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'GreenHarvest/1.0 (+https://web-production-a1892681.up.railway.app)',
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $status < 200 || $status >= 300) {
        gh_log('weather_http_error', $status . ' ' . substr((string) $raw, 0, 200));
        gh_fail('upstream_error', 'خدمة الطقس مش راجعة دلوقتي. جرّب بعد شوية.', 'Weather provider error', 502);
    }
    $data = json_decode((string) $raw, true);
    if (!is_array($data) || (isset($data['error']) && $data['error'])) {
        gh_log('weather_bad_json', substr((string) $raw, 0, 200));
        gh_fail('upstream_error', 'رد غير مفهوم من خدمة الطقس.', 'Bad weather response', 502);
    }
    return $data;
}

/** أكواد WMO اللي بيرجّعها Open-Meteo → وصف عربي بسيط + مفتاح أيقونة. */
function gh_weather_code($code)
{
    $code = (int) $code;
    $map = [
        0  => ['صافي', 'clear'],
        1  => ['صافي تقريباً', 'clear'],
        2  => ['غيوم متفرقة', 'cloud'],
        3  => ['غيوم', 'cloud'],
        45 => ['شبورة', 'fog'],
        48 => ['شبورة متجمدة', 'fog'],
        51 => ['رذاذ خفيف', 'rain'],
        53 => ['رذاذ', 'rain'],
        55 => ['رذاذ غزير', 'rain'],
        61 => ['مطر خفيف', 'rain'],
        63 => ['مطر', 'rain'],
        65 => ['مطر غزير', 'rain'],
        71 => ['تلج خفيف', 'snow'],
        73 => ['تلج', 'snow'],
        75 => ['تلج غزير', 'snow'],
        80 => ['زخات مطر', 'rain'],
        81 => ['زخات مطر متوسطة', 'rain'],
        82 => ['زخات مطر غزيرة', 'rain'],
        95 => ['عواصف رعدية', 'storm'],
        96 => ['عواصف رعدية و تلج', 'storm'],
        99 => ['عواصف رعدية شديدة', 'storm'],
    ];
    if (isset($map[$code])) {
        return ['description' => $map[$code][0], 'icon' => $map[$code][1]];
    }
    return ['description' => 'حالة جوية غير معروفة', 'icon' => 'cloud'];
}

function gh_weather_current()
{
    gh_require_method('GET');
    list($lat, $lng) = gh_weather_coords();
    gh_rate_hit('weather', gh_ip(), 120, 3600);

    $d = gh_weather_get([
        'latitude'  => $lat,
        'longitude' => $lng,
        'current'   => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m',
        'wind_speed_unit' => 'ms',
    ]);

    $cur = isset($d['current']) && is_array($d['current']) ? $d['current'] : [];
    if (!$cur) {
        gh_fail('upstream_error', 'خدمة الطقس رجّعت رد فاضي.', 'Empty weather response', 502);
    }
    $w = gh_weather_code(isset($cur['weather_code']) ? $cur['weather_code'] : 0);

    gh_ok([
        'place'       => isset($d['timezone']) ? (string) $d['timezone'] : '',
        'temp_c'      => isset($cur['temperature_2m']) ? round((float) $cur['temperature_2m'], 1) : null,
        'feels_c'     => isset($cur['apparent_temperature']) ? round((float) $cur['apparent_temperature'], 1) : null,
        'humidity'    => isset($cur['relative_humidity_2m']) ? (int) $cur['relative_humidity_2m'] : null,
        'wind_mps'    => isset($cur['wind_speed_10m']) ? round((float) $cur['wind_speed_10m'], 1) : null,
        'rain_mm'     => isset($cur['precipitation']) ? round((float) $cur['precipitation'], 1) : null,
        'description' => $w['description'],
        'icon'        => $w['icon'],
        'observed_at' => isset($cur['time']) ? (string) $cur['time'] : null,
        'provider'    => 'open-meteo',
        'lat'         => $lat,
        'lng'         => $lng,
    ]);
}

/** تنبيهات بسيطة من توقعات يومين: مطر، حرارة، رياح، برد. */
function gh_weather_alerts()
{
    gh_require_method('GET');
    list($lat, $lng) = gh_weather_coords();
    gh_rate_hit('weather', gh_ip(), 120, 3600);

    $d = gh_weather_get([
        'latitude'  => $lat,
        'longitude' => $lng,
        'daily'     => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,wind_speed_10m_max',
        'forecast_days' => 2,
        'wind_speed_unit' => 'ms',
    ]);

    $daily = isset($d['daily']) && is_array($d['daily']) ? $d['daily'] : [];
    $rain = isset($daily['precipitation_sum']) && is_array($daily['precipitation_sum']) ? $daily['precipitation_sum'] : [];
    $tmax = isset($daily['temperature_2m_max']) && is_array($daily['temperature_2m_max']) ? $daily['temperature_2m_max'] : [];
    $tmin = isset($daily['temperature_2m_min']) && is_array($daily['temperature_2m_min']) ? $daily['temperature_2m_min'] : [];
    $wind = isset($daily['wind_speed_10m_max']) && is_array($daily['wind_speed_10m_max']) ? $daily['wind_speed_10m_max'] : [];

    $rainTotal = 0.0;
    foreach ($rain as $v) { if ($v !== null) { $rainTotal += (float) $v; } }
    $maxTemp = null; $minTemp = null; $maxWind = null;
    foreach ($tmax as $v) { if ($v !== null) { $maxTemp = $maxTemp === null ? (float) $v : max($maxTemp, (float) $v); } }
    foreach ($tmin as $v) { if ($v !== null) { $minTemp = $minTemp === null ? (float) $v : min($minTemp, (float) $v); } }
    foreach ($wind as $v) { if ($v !== null) { $maxWind = $maxWind === null ? (float) $v : max($maxWind, (float) $v); } }

    $alerts = [];
    if ($rainTotal >= 5) {
        $alerts[] = ['level' => 'high', 'type' => 'rain', 'title' => 'مطر غزير متوقع', 'detail' => 'متوقع حوالي ' . round($rainTotal, 1) . ' مم في الـ48 ساعة الجاية. أجّل الرش و التسميد، و اتأكد من الصرف.'];
    } elseif ($rainTotal >= 1) {
        $alerts[] = ['level' => 'medium', 'type' => 'rain', 'title' => 'مطر خفيف متوقع', 'detail' => 'متوقع حوالي ' . round($rainTotal, 1) . ' مم. ممكن تأجل الري لو الأرض هتاخد كفايتها.'];
    }
    if ($maxTemp !== null && $maxTemp >= 38) {
        $alerts[] = ['level' => 'high', 'type' => 'heat', 'title' => 'حرارة عالية', 'detail' => 'أعلى حرارة متوقعة ' . round($maxTemp, 0) . '°. اروي الفجر أو بعد المغرب و تجنّب الرش في الشمس.'];
    }
    if ($minTemp !== null && $minTemp <= 5) {
        $alerts[] = ['level' => 'medium', 'type' => 'cold', 'title' => 'برد ليلي', 'detail' => 'أقل حرارة متوقعة ' . round($minTemp, 0) . '°. خد بالك من الشتلات الحساسة.'];
    }
    if ($maxWind !== null && $maxWind >= 10) {
        $alerts[] = ['level' => 'medium', 'type' => 'wind', 'title' => 'رياح قوية', 'detail' => 'سرعة رياح متوقعة لحد ' . round($maxWind, 1) . ' م/ث. الرش بالمرشات هيتأثر.'];
    }

    gh_ok([
        'place'        => isset($d['timezone']) ? (string) $d['timezone'] : '',
        'window_hours' => 48,
        'rain_mm'      => round($rainTotal, 1),
        'max_temp_c'   => $maxTemp,
        'min_temp_c'   => $minTemp,
        'max_wind_mps' => $maxWind,
        'alerts'       => $alerts,
        'provider'     => 'open-meteo',
        'checked_at'   => gmdate('c'),
    ]);
}
