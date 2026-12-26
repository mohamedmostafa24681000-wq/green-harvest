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


/** أيقونات SVG بسيطة بنفس روح التصميم (بدل الإيموجي اللي بيطلع مربع على أجهزة ملهاش خط إيموجي). */
function his_icon($name, $size = 22)
{
    $paths = [
        'leaf'    => '<path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/>',
        'home'    => '<path d="M3 11 12 4l9 7v9h-6v-6H9v6H3z"/>',
        'market'  => '<path d="M3 9h18l-2 11H5z"/><path d="M8 9c0-4 8-4 8 0"/>',
        'doctor'  => '<circle cx="12" cy="12" r="8"/><path d="M12 8v8M8 12h8"/>',
        'account' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'mic'     => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/>',
        'moon'    => '<path d="M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z"/>',
        'camera'  => '<path d="M4 8h3l2-2h6l2 2h3v11H4z"/><circle cx="12" cy="13" r="3"/>',
        'heart'   => '<path d="M12 20C4 14 3 9 6.5 6.5 9 4.5 12 6 12 8c0-2 3-3.5 5.5-1.5C21 9 20 14 12 20z"/>',
        'wheat'   => '<path d="M12 21V7"/><path d="M12 11c-3 0-5-2-5-5 3 0 5 2 5 5z"/><path d="M12 11c3 0 5-2 5-5-3 0-5 2-5 5z"/>',
        'list'    => '<path d="M6 4h12v16H6z"/><path d="M9 9h6M9 13h6M9 17h4"/>',
        'pin'     => '<path d="M12 21s7-6.5 7-11a7 7 0 1 0-14 0c0 4.5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'hand'    => '<path d="M7 12V6a2 2 0 0 1 4 0v5"/><path d="M11 11V5a2 2 0 0 1 4 0v6"/><path d="M15 11V7a2 2 0 0 1 4 0v7a7 7 0 0 1-7 7h-1a7 7 0 0 1-7-7v-3l3 1"/>',
        'gear'    => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.5 5.5 7.6 7.6M16.4 16.4l2.1 2.1M18.5 5.5 16.4 7.6M7.6 16.4 5.5 18.5"/>',
        'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    ];
    $d = isset($paths[$name]) ? $paths[$name] : $paths['leaf'];
    return '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:-3px">' . $d . '</svg>';
}

function his_start($title, $active)
{
    $u = his_user();
    ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#123c2b">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | Green Harvest</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%F0%9F%8C%B1%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/gh.css">
<noscript><style>.reveal{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body data-page="<?= htmlspecialchars($active, ENT_QUOTES, 'UTF-8') ?>">
<header class="topbar"><div class="wrap nav">
 <a class="brand" href="index.php" style="text-decoration:none;color:inherit"><div class="logo"><?= his_icon('leaf', 22) ?></div><span class="en">GREEN HARVEST</span></a>
 <nav class="navlinks">
  <?php foreach (his_nav() as $it): ?>
   <a href="<?= $it[0] ?>" data-ar="<?= $it[1] ?>" data-en="<?= $it[2] ?>"<?= $it[0] === $active ? ' class="active"' : '' ?>><?= $it[1] ?></a>
  <?php endforeach; ?>
 </nav>
 <div class="navtools">
  <button class="langbtn" id="langBtn">EN</button>
  <button class="iconbtn" id="themeBtn" aria-label="تغيير المظهر"><?= his_icon('moon', 18) ?></button>
  <button class="iconbtn" id="voiceCmdBtn" title="تحكم صوتي" aria-label="تحكم صوتي"><?= his_icon('mic', 18) ?></button>
  <?php if ($u): ?>
   <a class="primary" id="authBtn" href="account.php" style="text-decoration:none;display:inline-block"><?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?></a>
  <?php else: ?>
   <a class="primary" id="authBtn" href="login.php" style="text-decoration:none;display:inline-block"><span class="ab-wide" data-ar="دخول / حساب جديد" data-en="Login / Sign up">دخول / حساب جديد</span><span class="ab-short" data-ar="دخول" data-en="Login">دخول</span></a>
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
<footer class="footer"><div class="wrap footer-grid"><div><div class="brand"><div class="logo"><?= his_icon('leaf', 22) ?></div><span class="en">GREEN HARVEST</span></div><p data-ar="نزرع بذكاء، ونحصد مستقبلاً أفضل." data-en="Grow smarter. Harvest a better future.">نزرع بذكاء، ونحصد مستقبلاً أفضل.</p></div><div><b data-ar="منصة في خدمة الفلاح" data-en="Built for farmers">منصة في خدمة الفلاح</b><p>AI · Voice Access · Smart Farming · Community</p></div><div><p>© 2026 Green Harvest. <span data-ar="نموذج أولي تجريبي" data-en="Prototype demo">نموذج أولي تجريبي</span></p></div></div></footer>
<nav class="bottomnav">
 <a href="index.php" data-nav="index.php"<?= $active === 'index.php' ? ' class="on"' : '' ?>><?= his_icon('home', 18) ?> <span data-ar="الرئيسية" data-en="Home">الرئيسية</span></a>
 <a href="market.php" data-nav="market.php"<?= $active === 'market.php' ? ' class="on"' : '' ?>><?= his_icon('market', 18) ?> <span data-ar="السوق" data-en="Market">السوق</span></a>
 <a href="assistant.php" data-nav="assistant.php"<?= $active === 'assistant.php' ? ' class="on"' : '' ?>><?= his_icon('doctor', 18) ?> <span data-ar="الفحص" data-en="Check">الفحص</span></a>
 <a href="account.php" data-nav="account.php"<?= $active === 'account.php' ? ' class="on"' : '' ?>><?= his_icon('account', 18) ?> <span data-ar="حسابي" data-en="Account">حسابي</span></a>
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
