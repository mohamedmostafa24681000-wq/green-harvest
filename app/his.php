<?php
/**
 * صفحات نسخة تصميم صاحب المشروع (Green Harvest Demo).
 * نفس الهيدر و الناف و الفوتر و التذييل اللي في ملفه، و كل صفحة ليها رابطها.
 */

require_once __DIR__ . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

function his_user()
{
    $u = gh_current_user();
    return $u ?: null;
}

function his_role()
{
    $u = his_user();
    return $u ? (string) $u['role'] : 'guest';
}

function his_is_farmer()
{
    $r = his_role();
    return $r === 'farmer' || $r === 'admin';
}

function his_nav()
{
    $role = his_role();
    $items = [['index.php', 'الرئيسية', 'Home']];
    $items[] = ['market.php', 'السوق', 'Market'];
    if ($role === 'farmer' || $role === 'admin') {
        $items[] = ['publish.php', 'انشر محصول', 'Publish'];
        $items[] = ['orders.php', 'الطلبات', 'Orders'];
        $items[] = ['charities.php', 'الجمعيات', 'Charities'];
    } elseif ($role === 'buyer') {
        $items[] = ['orders.php', 'طلباتي', 'My orders'];
        $items[] = ['charities.php', 'الجمعيات', 'Charities'];
    } elseif ($role === 'charity') {
        $items[] = ['charities.php', 'عروض الفائض', 'Surplus'];
    } else {
        $items[] = ['charities.php', 'الجمعيات', 'Charities'];
    }
    $items[] = ['assistant.php', 'طبيب النبات', 'Plant doctor'];
    $items[] = ['account.php', 'حسابي', 'Account'];
    return $items;
}

function his_start($title, $active)
{
    $u = his_user();
    ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#123c2b">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | Green Harvest</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%F0%9F%8C%B1%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/gh.css">
</head>
<body data-page="<?= htmlspecialchars($active, ENT_QUOTES, 'UTF-8') ?>">
<header class="topbar"><div class="wrap nav">
 <a class="brand" href="index.php" style="text-decoration:none;color:inherit"><div class="logo">🌱</div><span class="en">GREEN HARVEST</span></a>
 <nav class="navlinks">
  <?php foreach (his_nav() as $it): ?>
   <a href="<?= $it[0] ?>" data-ar="<?= $it[1] ?>" data-en="<?= $it[2] ?>"<?= $it[0] === $active ? ' class="active"' : '' ?>><?= $it[1] ?></a>
  <?php endforeach; ?>
 </nav>
 <div class="navtools">
  <button class="langbtn" id="langBtn">EN</button>
  <button class="iconbtn" id="themeBtn" aria-label="تغيير المظهر">☾</button>
  <button class="iconbtn" id="voiceCmdBtn" title="تحكم صوتي" aria-label="تحكم صوتي">🎙️</button>
  <?php if ($u): ?>
   <a class="primary" id="authBtn" href="account.php" style="text-decoration:none;display:inline-block"><?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?></a>
  <?php else: ?>
   <a class="primary" id="authBtn" href="login.php" data-ar="دخول / حساب جديد" data-en="Login / Sign up" style="text-decoration:none;display:inline-block">دخول / حساب جديد</a>
  <?php endif; ?>
 </div>
</div></header>
<main>
    <?php
}

function his_page_hero($kicker, $title, $sub)
{
    echo '<section class="page-hero"><div class="wrap"><div class="kicker">' . $kicker . '</div>'
       . '<h1>' . $title . '</h1><p>' . $sub . '</p></div></section>';
}

function his_end($active)
{
    ?>
</main>
<footer class="footer"><div class="wrap footer-grid"><div><div class="brand"><div class="logo">🌱</div><span class="en">GREEN HARVEST</span></div><p data-ar="نزرع بذكاء، ونحصد مستقبلاً أفضل." data-en="Grow smarter. Harvest a better future.">نزرع بذكاء، ونحصد مستقبلاً أفضل.</p></div><div><b data-ar="منصة في خدمة الفلاح" data-en="Built for farmers">منصة في خدمة الفلاح</b><p>AI · Voice Access · Smart Farming · Community</p></div><div><p>© 2026 Green Harvest. <span data-ar="نموذج أولي تجريبي" data-en="Prototype demo">نموذج أولي تجريبي</span></p></div></div></footer>
<nav class="bottomnav">
 <a href="index.php" data-nav="index.php"<?= $active === 'index.php' ? ' class="on"' : '' ?>>🏡 <span data-ar="الرئيسية" data-en="Home">الرئيسية</span></a>
 <a href="market.php" data-nav="market.php"<?= $active === 'market.php' ? ' class="on"' : '' ?>>🛒 <span data-ar="السوق" data-en="Market">السوق</span></a>
 <a href="assistant.php" data-nav="assistant.php"<?= $active === 'assistant.php' ? ' class="on"' : '' ?>>🩺 <span data-ar="الفحص" data-en="Check">الفحص</span></a>
 <a href="account.php" data-nav="account.php"<?= $active === 'account.php' ? ' class="on"' : '' ?>>👤 <span data-ar="حسابي" data-en="Account">حسابي</span></a>
</nav>
<div class="toast" id="toast"></div>
<div class="voice-hud" id="voiceHud" aria-live="polite"><b id="voiceHudMain"></b><span id="voiceHudSub"></span></div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/gh.js"></script>
</body></html>
    <?php
}

function his_refusal($needs)
{
    $role = his_role();
    if ($role === 'guest') {
        $title = 'الصفحة دي محتاجة حساب';
        $body  = 'سجّل دخولك الأول أو اعمل حساب جديد، و بعدها الصفحة دي هتفتح لك.';
        $cta   = '<a class="primary" href="login.php" style="text-decoration:none;display:inline-block">تسجيل الدخول / حساب جديد</a>';
    } elseif ($needs === 'farmer' && $role === 'buyer') {
        $title = 'الصفحة دي للمزارعين';
        $body  = 'حسابك حساب مشتري: تقدر تشتري من السوق و تتابع طلباتك. لو انت مزارع، حوّل حسابك من صفحة حسابي.';
        $cta   = '<a class="primary" href="account.php" style="text-decoration:none;display:inline-block">حوّل حسابي لمزارع</a> <a class="outline" href="market.php" style="text-decoration:none;display:inline-block">روح للسوق</a>';
    } elseif ($needs === 'charity') {
        $title = 'الصفحة دي للجمعيات';
        $body  = 'الحساب ده مش حساب جمعية. لو انت جمعية خيرية، سجّل حساب نوعه «جمعية خيرية».';
        $cta   = '<a class="primary" href="login.php" style="text-decoration:none;display:inline-block">تسجيل حساب جمعية</a>';
    } else {
        $title = 'الحساب ده مش مسموح له بالصفحة دي';
        $body  = 'نوع حسابك الحالي مش بيسمح بالصفحة دي.';
        $cta   = '<a class="outline" href="index.php" style="text-decoration:none;display:inline-block">رجوع للرئيسية</a>';
    }
    echo '<section class="section"><div class="wrap"><div class="panel" style="max-width:620px;margin:0 auto">'
       . '<h3>' . $title . '</h3><p>' . $body . '</p>'
       . '<div class="actions">' . $cta . '</div></div></div></section>';
}
