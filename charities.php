<?php
require_once __DIR__ . '/app/page.php';
gh_page_start('الجمعيات و نقاط الاستلام', 'charities.php');
$charity = file_get_contents(__DIR__ . '/partials/charity.html');
if (!gh_is_farmer()) {
    $charity = preg_replace('#<div class="panel" id="donationPanel">.*?</div>\s*</div>\s*</div>\s*</section>#s', '</div></div></section>', $charity, 1);
}
echo $charity;
gh_page_end('charities.php');
