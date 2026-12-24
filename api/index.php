<?php
/**
 * نقطة الدخول لكل الـAPI.
 * الاستخدام: /api/index.php?action=market/listings
 * كل الردود JSON. الأفعال POST لازم تكون application/json.
 */

require __DIR__ . '/../app/bootstrap.php';

require __DIR__ . '/../app/handlers/health.php';
require __DIR__ . '/../app/handlers/auth.php';
require __DIR__ . '/../app/handlers/market.php';
require __DIR__ . '/../app/handlers/charities.php';
if (is_file(__DIR__ . '/../app/handlers/ai.php')) {
    require __DIR__ . '/../app/handlers/ai.php';
}
if (is_file(__DIR__ . '/../app/handlers/weather.php')) {
    require __DIR__ . '/../app/handlers/weather.php';
}

$action = isset($_GET['action']) ? trim((string) $_GET['action']) : 'health';

$routes = [
    // عام
    'health'               => 'gh_health',
    'meta'                 => function () { gh_require_method('GET'); gh_ok(gh_meta()); },

    // حساب
    'auth/register'        => 'gh_auth_register',
    'auth/login'           => 'gh_auth_login',
    'auth/logout'          => 'gh_auth_logout',
    'auth/me'              => 'gh_auth_me',
    'auth/otp/request'     => 'gh_auth_otp_request',
    'auth/otp/verify'      => 'gh_auth_otp_verify',
    'auth/password/change' => 'gh_auth_password_change',
    'auth/become-farmer'   => 'gh_auth_become_farmer',

    // سوق
    'market/listings'      => 'gh_market_listings',
    'market/listing'       => 'gh_market_listing_view',
    'market/listing/create' => 'gh_market_listing_create',
    'market/listing/close' => 'gh_market_listing_close',
    'market/order/create'  => 'gh_market_order_create',
    'market/follow'        => 'gh_market_follow',
    'market/unfollow'      => 'gh_market_unfollow',
    'market/following'     => 'gh_market_following',
    'market/orders'        => 'gh_market_orders',
    'market/order/action'  => 'gh_market_order_action',

    // جمعيات و تبرعات
    'charities/list'       => 'gh_charities_list',
    'charities/nearest'    => 'gh_charities_nearest',
    'donations/create'     => 'gh_donations_create',
    'donations/mine'       => 'gh_donations_mine',
];

if (function_exists('gh_ai_routes')) {
    $routes += gh_ai_routes();
}
if (function_exists('gh_weather_routes')) {
    $routes += gh_weather_routes();
}

if (!isset($routes[$action])) {
    gh_fail('not_found', 'الفعل المطلوب مش موجود', 'Unknown action', 404);
}

try {
    call_user_func($routes[$action]);
} catch (Throwable $e) {
    gh_log('unhandled', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    gh_fail(
        'server_error',
        'حصل خطأ غير متوقع. جرّب تاني.',
        'Unexpected server error',
        500,
        gh_debug() ? ['debug' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()] : []
    );
}
