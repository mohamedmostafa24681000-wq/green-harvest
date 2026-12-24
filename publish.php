<?php
require_once __DIR__ . '/app/page.php';
gh_page_start('انشر محصولك', 'publish.php');
if (!gh_page_guard('farmer')) {
    gh_refusal('farmer');
} else {
    echo '<section class="section"><div class="wrap"><div class="section-head ruled">'
       . '<div class="ruleline"><span class="kicker">PUBLISH A CROP</span><span class="ledgerline">FARMER</span></div>'
       . '<h2>انشر محصولك في السوق</h2><p>اكتب بيانات المحصول، و هيظهر للمشترين على طول.</p></div>'
       . '<div class="panel" style="max-width:560px">' . gh_inline_modal('', 'listingModal') . '</div>'
       . '</div></section>';
}
gh_page_end('publish.php', 'listingModal');
