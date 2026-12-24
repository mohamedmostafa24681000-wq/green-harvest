<?php
require_once __DIR__ . '/app/page.php';
$u = gh_page_user();
gh_page_start('حسابي', 'account.php');
if (!$u) {
    gh_refusal('buyer');
} else {
    echo '<section class="section"><div class="wrap"><div class="section-head ruled">'
       . '<div class="ruleline"><span class="kicker">ACCOUNT</span><span class="ledgerline">' . htmlspecialchars($u['role']) . '</span></div>'
       . '<h2>حسابي</h2><p>بياناتك و تأكيد الرقم و نوع الحساب.</p></div>'
       . '<div class="panel" style="max-width:560px">' . gh_inline_modal('', 'accountModal') . '</div>'
       . '</div></section>';
}
gh_page_end('account.php', 'accountModal');
