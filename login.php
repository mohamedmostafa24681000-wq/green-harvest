<?php
require_once __DIR__ . '/app/page.php';
$u = gh_page_user();
gh_page_start('تسجيل الدخول', 'login.php');
if ($u) {
    echo '<section class="section"><div class="wrap"><div class="panel" style="max-width:560px;margin:24px auto">'
       . '<h2>انت داخل بالفعل</h2><p class="muted">مسجّل باسم ' . htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') . '.</p>'
       . '<a class="btn primary" href="account.php">روح لحسابي</a></div></div></section>';
} else {
    echo '<section class="section"><div class="wrap"><div class="panel" style="max-width:520px;margin:24px auto">' . gh_inline_modal('', 'authModal') . '</div></div></section>';
}
gh_page_end('login.php', 'authModal');
