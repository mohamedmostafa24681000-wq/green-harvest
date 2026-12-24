<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** التسجيل و الدخول و التحقق من رقم الموبايل. */

function gh_auth_register()
{
    gh_require_json_post();
    gh_rate_hit('register', gh_ip(), 10, 3600);

    $name = gh_text(gh_input('name'), 120);
    $phoneRaw = gh_input('phone');
    $password = (string) gh_input('password');
    $role = gh_text(gh_input('role', 'farmer'), 20);
    $email = gh_text(gh_input('email'), 190);

    $errors = [];
    if (mb_strlen($name) < 2) {
        $errors['name'] = 'اكتب اسمك';
    }
    $phone = gh_norm_phone($phoneRaw);
    if ($phone === null) {
        $errors['phone'] = 'رقم الموبايل مش صحيح';
    }
    if (mb_strlen($password) < (int) gh_config('security.password_min_length', 8)) {
        $errors['password'] = 'كلمة السر لازم تكون 8 حروف على الأقل';
    }
    if (!in_array($role, ['farmer', 'buyer', 'charity'], true)) {
        $errors['role'] = 'نوع الحساب غير معروف';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = gh_email_problem($email);
    }
    if ($errors) {
        gh_fail('validation', 'راجع البيانات', 'Please check the form', 422, ['fields' => $errors]);
    }

    if (gh_one('SELECT id FROM users WHERE phone = ?', [$phone]) !== null) {
        gh_fail('conflict', 'الرقم ده متسجل قبل كده. جرّب تسجيل الدخول.', 'Phone already registered', 409, ['fields' => ['phone' => 'مسجل بالفعل']]);
    }
    if ($email !== '' && gh_one('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
        gh_fail('conflict', 'الإيميل ده متسجل قبل كده', 'Email already registered', 409, ['fields' => ['email' => 'مسجل بالفعل']]);
    }

    $now = gh_now();
    // حساب المالك: لو البريد أو الرقم مطابق للمالك المضبوط في الإعدادات، الدور يبقى admin.
    $ownerEmail = strtolower(trim((string) gh_config('owner.email', '')));
    $ownerPhone = gh_normalize_owner_phone((string) gh_config('owner.phone', ''));
    if (($ownerEmail !== '' && strtolower($email) === $ownerEmail) || ($ownerPhone !== '' && $phone === $ownerPhone)) {
        $role = 'admin';
    }

    gh_exec(
        'INSERT INTO users (name, phone, email, password_hash, role, phone_verified, email_verified, is_active, created_at, updated_at)
         VALUES (?,?,?,?,?,0,0,1,?,?)',
        [$name, $phone, $email !== '' ? $email : null, password_hash($password, PASSWORD_DEFAULT), $role, $now, $now]
    );
    $userId = gh_last_id();
    gh_audit('register', ['role' => $role], $userId);
    gh_session_create($userId);

    $user = gh_one('SELECT * FROM users WHERE id = ?', [$userId]);
    $otp = gh_otp_issue($user, null, 'phone_verify');

    gh_ok(['user' => gh_user_public($user), 'otp' => $otp], 201);
}

function gh_auth_login()
{
    gh_require_json_post();
    $phone = gh_norm_phone(gh_input('phone'));
    $password = (string) gh_input('password');

    if ($phone === null || $password === '') {
        gh_fail('validation', 'اكتب رقم الموبايل و كلمة السر', 'Phone and password required', 422);
    }

    $window = (int) gh_config('security.login_window_minutes', 15) * 60;
    $limit = (int) gh_config('security.login_max_attempts', 8);
    if (!gh_rate_hit('login', gh_ip() . '|' . $phone, $limit, $window)) {
        gh_fail('rate_limited', 'محاولات دخول كتير. استنى ربع ساعة.', 'Too many login attempts', 429);
    }

    $user = gh_one('SELECT * FROM users WHERE phone = ?', [$phone]);
    if ($user === null || !password_verify($password, $user['password_hash'])) {
        gh_audit('login_failed', ['phone' => $phone]);
        gh_fail('unauthorized', 'الرقم أو كلمة السر غلط', 'Wrong phone or password', 401);
    }
    if ((int) $user['is_active'] !== 1) {
        gh_fail('forbidden', 'الحساب ده موقوف', 'Account disabled', 403);
    }

    gh_rate_reset('login', gh_ip() . '|' . $phone);
    gh_session_create((int) $user['id']);
    gh_audit('login', null, (int) $user['id']);
    gh_ok(['user' => gh_user_public($user)]);
}

function gh_auth_logout()
{
    gh_require_json_post();
    $user = gh_current_user();
    gh_session_destroy();
    if ($user) {
        gh_audit('logout', null, (int) $user['id']);
    }
    gh_ok(['logged_out' => true]);
}

function gh_auth_me()
{
    gh_require_method('GET');
    $user = gh_current_user();
    if ($user === null) {
        gh_ok(['user' => null]);
    }
    gh_ok(['user' => gh_user_public($user)]);
}

function gh_auth_otp_request()
{
    gh_require_json_post();
    $user = gh_require_user();
    $channel = gh_text(gh_input('channel'), 20);
    if ($channel === '') {
        $channel = null;
    }
    $otp = gh_otp_issue($user, $channel, 'phone_verify');
    gh_ok(['otp' => $otp]);
}

function gh_auth_otp_verify()
{
    gh_require_json_post();
    $user = gh_require_user();
    if (!gh_rate_hit('otp_verify', gh_ip() . '|' . $user['id'], 12, 600)) {
        gh_fail('rate_limited', 'محاولات كتير. استنى شوية.', 'Too many attempts', 429);
    }
    $code = preg_replace('/\D+/', '', (string) gh_input('code'));
    if (strlen($code) !== 6) {
        gh_fail('validation', 'الكود 6 أرقام', 'Code must be 6 digits', 422);
    }
    gh_otp_verify($user, $code);
    $fresh = gh_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);
    gh_ok(['user' => gh_user_public($fresh), 'verified' => true]);
}

function gh_auth_password_change()
{
    gh_require_json_post();
    $user = gh_require_user();
    $current = (string) gh_input('current_password');
    $new = (string) gh_input('new_password');
    if (!password_verify($current, $user['password_hash'])) {
        gh_fail('unauthorized', 'كلمة السر الحالية غلط', 'Current password is wrong', 401);
    }
    if (mb_strlen($new) < (int) gh_config('security.password_min_length', 8)) {
        gh_fail('validation', 'كلمة السر الجديدة لازم تكون 8 حروف على الأقل', 'Password too short', 422);
    }
    gh_exec('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), gh_now(), (int) $user['id']]);
    // اطرد باقي الجلسات
    gh_exec('DELETE FROM sessions WHERE user_id = ?', [(int) $user['id']]);
    gh_session_create((int) $user['id']);
    gh_audit('password_change', null, (int) $user['id']);
    gh_ok(['changed' => true]);
}

/**
 * سبب رفض الإيميل بكلام واضح، عشان الغلطة تبان (زي & مكان @).
 * بيرجّع رسالة عربية قصيرة.
 */
function gh_email_problem($email)
{
    $email = (string) $email;
    $atPos = strpos($email, '@');
    if (strpos($email, '&') !== false && $atPos === false) {
        return 'في علامة & مكان @ في الإيميل';
    }
    if ($atPos === false) {
        return 'الإيميل ناقص @ — اكتبه بالشكل you@example.com';
    }
    if (strpos($email, ' ') !== false || strpos($email, "\t") !== false) {
        return 'في مسافة جوه الإيميل، شيلها';
    }
    if ($atPos === 0) {
        return 'الإيميل ناقص الاسم قبل @';
    }
    $domain = substr($email, $atPos + 1);
    if ($domain === '') {
        return 'الإيميل ناقص الجزء اللي بعد @';
    }
    if (strpos($domain, '.') === false) {
        return 'الإيميل ناقص امتداد بعد @ زي .com';
    }
    if (strpos($domain, '&') !== false || strpos($domain, '@') !== false) {
        return 'في علامة غلط في الجزء اللي بعد @';
    }
    return 'الإيميل مش صحيح، راجعه';
}

/**
 * تحويل حساب مشتري لمزارع — بطلب صريح من المستخدم نفسه.
 * مفيش تحويل تلقائي: لازم المستخدم يضغط الزرار و يأكد.
 */
function gh_auth_become_farmer()
{
    gh_require_json_post();
    $user = gh_require_user();
    $confirm = gh_input('confirm');
    if ($confirm !== true && $confirm !== 1 && $confirm !== '1' && $confirm !== 'true') {
        gh_fail(
            'validation',
            'لازم تأكد إنك عايز تحوّل حسابك لمزارع.',
            'Confirm that you want a farmer account.',
            422
        );
    }
    if ($user['role'] === 'farmer' || $user['role'] === 'admin') {
        gh_ok(['user' => $user, 'changed' => false]);
    }
    if ($user['role'] !== 'buyer') {
        gh_fail(
            'forbidden',
            'الحساب ده مش حساب مشتري، فمش بيتحوّل من هنا.',
            'Only buyer accounts can switch to farmer here.',
            403
        );
    }
    gh_exec('UPDATE users SET role = ?, updated_at = ? WHERE id = ?', ['farmer', gh_now(), (int) $user['id']]);
    gh_audit('role_change', ['from' => 'buyer', 'to' => 'farmer'], (int) $user['id']);
    $fresh = gh_one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);
    gh_ok(['user' => gh_user_public($fresh), 'changed' => true]);
}

/** تطبيع رقم المالك بنفس طريقة أرقام المستخدمين. */
function gh_normalize_owner_phone($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    $n = gh_norm_phone($raw);
    return $n === null ? '' : $n;
}
