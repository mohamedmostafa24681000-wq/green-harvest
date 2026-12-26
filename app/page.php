<?php
/**
 * قشرة الصفحات: هيدر + ناف + فوتر + مودالات، و فحص الدور قبل أي HTML.
 * كل صفحة بتستدعي gh_page_start() و gh_page_end().
 */

require_once __DIR__ . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

function gh_page_user()
{
    $u = gh_current_user();
    return $u ?: null;
}

function gh_page_role()
{
    $u = gh_page_user();
    return $u ? (string) $u['role'] : 'guest';
}

function gh_is_farmer()
{
    $r = gh_page_role();
    return $r === 'farmer' || $r === 'admin';
}

/** الصفحات المسموحة لكل دور: الباقي بياخد رسالة رفض واضحة. */
function gh_page_guard($needs)
{
    $role = gh_page_role();
    if ($needs === 'any') {
        return true;
    }
    if ($needs === 'farmer') {
        return $role === 'farmer' || $role === 'admin';
    }
    if ($needs === 'charity') {
        return $role === 'charity' || $role === 'admin';
    }
    if ($needs === 'buyer') {
        return $role === 'buyer' || $role === 'admin';
    }
    return true;
}

function gh_refusal($needs)
{
    $role = gh_page_role();
    if ($role === 'guest') {
        $title = 'الصفحة دي محتاجة حساب';
        $body  = 'سجّل دخولك الأول (أو اعمل حساب جديد) عشان تشوف الصفحة دي.';
        $cta   = '<a class="btn primary" href="login.php">تسجيل الدخول / حساب جديد</a>';
    } elseif ($needs === 'farmer' && $role === 'buyer') {
        $title = 'الصفحة دي للمزارعين';
        $body  = 'حسابك حساب مشتري: تقدر تشتري من السوق و تتابع طلباتك، لكن نشر المحصول و التبرع بالفائض لحسابات المزارعين. لو انت مزارع، حوّل حسابك من صفحة الحساب.';
        $cta   = '<a class="btn primary" href="account.php">حوّل حسابي لمزارع</a> <a class="btn" href="market.php">روح للسوق</a>';
    } elseif ($needs === 'charity') {
        $title = 'الصفحة دي للجمعيات';
        $body  = 'الحساب ده مش حساب جمعية. لو انت جمعية خيرية، سجّل حساب نوعه «جمعية خيرية» عشان تستلم عروض الفائض.';
        $cta   = '<a class="btn primary" href="login.php">تسجيل حساب جمعية</a>';
    } else {
        $title = 'الحساب ده مش مسموح له بالصفحة دي';
        $body  = 'نوع حسابك الحالي مش بيسمح بالصفحة دي.';
        $cta   = '<a class="btn" href="index.php">رجوع للرئيسية</a>';
    }
    echo '<section class="section"><div class="wrap"><div class="panel" style="max-width:620px;margin:24px auto">'
        . '<h2 style="margin-bottom:8px">' . $title . '</h2>'
        . '<p class="muted" style="margin-bottom:16px">' . $body . '</p>'
        . '<div style="display:flex;gap:10px;flex-wrap:wrap">' . $cta . '</div>'
        . '</div></div></section>';
}

/** الناف: كل صفحة ليها رابط حقيقي، و الحالية عليها علامة. */
function gh_nav_items()
{
    $farmer = gh_is_farmer();
    $role = gh_page_role();
    $items = [
        ['index.php', 'الرئيسية', 'Home'],
        ['market.php', 'السوق', 'Market'],
    ];
    if ($farmer) {
        $items[] = ['publish.php', 'انشر محصول', 'Publish'];
        $items[] = ['orders.php', 'الطلبات', 'Orders'];
        $items[] = ['charities.php', 'الجمعيات', 'Charities'];
    } elseif ($role === 'charity') {
        $items[] = ['charities.php', 'عروض الفائض', 'Surplus offers'];
    } else {
        $items[] = ['orders.php', 'طلباتي', 'My orders'];
        $items[] = ['charities.php', 'الجمعيات', 'Charities'];
    }
    $items[] = ['assistant.php', 'المساعد', 'Assistant'];
    $items[] = ['account.php', 'حسابي', 'Account'];
    return $items;
}

function gh_page_start($title, $active)
{
    $u = gh_page_user();
    $head = file_get_contents(__DIR__ . '/../partials/head.html');
    $head = str_replace('<title>Green Harvest | حصاد أخضر</title>', '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' | Green Harvest</title>', $head);
    echo $head;
    echo '<body data-page="' . htmlspecialchars($active, ENT_QUOTES, 'UTF-8') . '">';
    ?>
<header class="topbar"><div class="wrap nav">
  <a class="brand" href="index.php"><div class="logo"><span class="licon "><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/></svg></span></div><span class="en brandname">GREEN HARVEST</span></a>
  <nav class="navlinks">
    <?php foreach (gh_nav_items() as $it): ?>
      <a href="<?= $it[0] ?>" data-ar="<?= $it[1] ?>" data-en="<?= $it[2] ?>"<?= $it[0] === $active ? ' class="active" aria-current="page"' : '' ?>><?= $it[1] ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="navtools">
    <?php if (gh_otp_any_deliverable()): ?>
    <span class="verify-chip" id="verifyChip" data-ar="أكّد رقمك" data-en="Verify phone">أكّد رقمك</span>
    <?php endif; ?>
    <button class="langbtn" id="langBtn">EN</button>
    <button class="iconbtn" id="voiceCmdBtn" aria-label="تحكم صوتي" title="تحكم صوتي"><span class="licon "><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/></svg></span></button>
    <button class="iconbtn" id="themeBtn" aria-label="theme" title="الوضع الليلي"><span class="licon "><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z"/></svg></span></button>
    <?php if ($u): ?>
      <a class="primary authbtn" id="authBtn" href="account.php"><?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php else: ?>
      <a class="primary authbtn" id="authBtn" href="login.php"><span class="ab-wide" data-ar="دخول / حساب جديد" data-en="Login / Sign up">دخول / حساب جديد</span><span class="ab-short" data-ar="دخول" data-en="Login">دخول</span></a>
    <?php endif; ?>
  </div>
</div></header>
<main>
    <?php
}

function gh_page_end($active, $skip_modal = '')
{
    echo '</main>';
    echo file_get_contents(__DIR__ . '/../partials/footer.html');
    ?>
<nav class="bottomnav">
  <a href="index.php" data-nav="home"<?= $active === 'index.php' ? ' class="on"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11 12 4l9 7v9h-6v-6h-6v6H3z"/></svg><span data-ar="الرئيسية" data-en="Home">الرئيسية</span></a>
  <a href="market.php" data-nav="market"<?= $active === 'market.php' ? ' class="on"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9h18l-2 11H5z"/><path d="M8 9c0-4 8-4 8 0"/></svg><span data-ar="السوق" data-en="Market">السوق</span></a>
  <a href="assistant.php" data-nav="assistant"<?= $active === 'assistant.php' ? ' class="on"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/></svg><span data-ar="المساعد" data-en="Assistant">المساعد</span></a>
  <a href="account.php" data-nav="account"<?= $active === 'account.php' ? ' class="on"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg><span data-ar="حسابي" data-en="Account">حسابي</span></a>
</nav>
    <?php
    $modals = file_get_contents(__DIR__ . '/../partials/modals.html');
    if ($skip_modal !== '') {
        // الصفحة اللي بتعرض النموذج جوه الصفحة نفسها مش بتحتاج نسخة مودال منه (منع تكرار نفس الـid)
        $modals = preg_replace('#<div class="modal" id="' . preg_quote($skip_modal, '#') . '">.*?\n</div></div>\n#s', '', $modals, 1);
    }
    echo $modals;
    ?>
<div class="voice-hud" id="voiceHud" aria-live="polite"><b id="voiceHudMain"></b><span id="voiceHudSub"></span></div>
<div class="toast" id="toast"></div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/app.js"></script>
</body></html>
    <?php
}

/** مودال -> بلوك جوه الصفحة (نفس المحتوى، بدون طبقة المودال). */
function gh_inline_modal($file, $id, $heading = '')
{
    $html = file_get_contents(__DIR__ . '/../partials/modals.html');
    if (!preg_match('#<div class="modal" id="' . preg_quote($id, '#') . '">(.*?)\n</div></div>#s', $html, $m)) {
        return '';
    }
    $inner = $m[1];
    // شيل زرار القفل و عنوان المودال المكرر
    $inner = preg_replace('#<div style="display:flex;justify-content:space-between;align-items:center">\s*<h2[^>]*>.*?</h2>\s*<button class="iconbtn" data-close="' . preg_quote($id, '#') . '">×</button>\s*</div>#s', '', $inner, 1);
    $inner = preg_replace('#<h2[^>]*>.*?</h2>#s', '', $inner, 1);
    return $inner;
}
