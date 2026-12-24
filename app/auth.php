<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** جلسات مبنية على توكن عشوائي مخزّن كـhash في قاعدة البيانات، في كوكي HttpOnly. */

function gh_is_https()
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function gh_cookie_name()
{
    return (string) gh_config('security.session_cookie', 'gh_session');
}

function gh_cookie_send($value, $expiresAt)
{
    if (headers_sent()) {
        return;
    }
    setcookie(gh_cookie_name(), $value, [
        'expires'  => $expiresAt,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => gh_is_https(),
    ]);
}

function gh_session_create($userId)
{
    $days = (int) gh_config('security.session_ttl_days', 30);
    $token = bin2hex(random_bytes(32));
    $expires = time() + $days * 86400;
    gh_exec(
        'INSERT INTO sessions (user_id, token_hash, ip, user_agent, created_at, expires_at) VALUES (?,?,?,?,?,?)',
        [
            $userId,
            hash('sha256', $token),
            gh_ip(),
            gh_text(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 255),
            gmdate('Y-m-d H:i:s'),
            gmdate('Y-m-d H:i:s', $expires),
        ]
    );
    gh_cookie_send($token, $expires);
    // تنظيف الجلسات المنتهية بشكل عشوائي (10% من الطلبات)
    if (random_int(1, 10) === 1) {
        try {
            gh_exec('DELETE FROM sessions WHERE expires_at < ?', [gmdate('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            gh_log('session_cleanup_failed', $e->getMessage());
        }
    }
    return $token;
}

function gh_current_user()
{
    static $cached = false;
    static $user = null;
    if ($cached) {
        return $user;
    }
    $cached = true;
    $token = isset($_COOKIE[gh_cookie_name()]) ? (string) $_COOKIE[gh_cookie_name()] : '';
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    try {
        $row = gh_one(
            'SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.expires_at > ? AND u.is_active = 1',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s')]
        );
    } catch (Throwable $e) {
        gh_log('session_lookup_failed', $e->getMessage());
        return null;
    }
    $user = $row;
    return $user;
}

function gh_require_user()
{
    $u = gh_current_user();
    if ($u === null) {
        gh_fail('unauthorized', 'لازم تسجّل دخولك الأول', 'Please sign in first', 401);
    }
    return $u;
}

function gh_require_role(array $roles)
{
    $u = gh_require_user();
    if (!in_array($u['role'], $roles, true)) {
        gh_fail('forbidden', 'الحساب ده مش مسموح له بالعملية دي', 'This account type cannot do that', 403);
    }
    return $u;
}

/** لازم رقم متحقق - يُستخدم قبل النشر و الطلب في السوق. */
function gh_require_verified_phone($user)
{
    if (!(bool) gh_config('security.require_phone_verified', true)) {
        return $user;
    }
    if ((int) $user['phone_verified'] !== 1) {
        gh_fail(
            'phone_unverified',
            'لازم تأكد رقم موبايلك الأول قبل الخطوة دي',
            'Verify your phone number first',
            403,
            ['needs' => 'phone_verify']
        );
    }
    return $user;
}

function gh_session_destroy()
{
    $token = isset($_COOKIE[gh_cookie_name()]) ? (string) $_COOKIE[gh_cookie_name()] : '';
    if ($token !== '') {
        try {
            gh_exec('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $token)]);
        } catch (Throwable $e) {
            gh_log('session_delete_failed', $e->getMessage());
        }
    }
    gh_cookie_send('', time() - 3600);
}

function gh_user_public($row)
{
    if (!$row) {
        return null;
    }
    return [
        'id'             => (int) $row['id'],
        'name'           => $row['name'],
        'phone'          => $row['phone'],
        'phone_masked'   => gh_mask_phone($row['phone']),
        'email'          => $row['email'],
        'role'           => $row['role'],
        'phone_verified' => (int) $row['phone_verified'] === 1,
        'email_verified' => (int) $row['email_verified'] === 1,
        'created_at'     => $row['created_at'],
    ];
}
