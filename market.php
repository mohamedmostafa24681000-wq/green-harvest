<?php
require_once __DIR__ . '/app/page.php';
gh_page_start('السوق', 'market.php');
$market = file_get_contents(__DIR__ . '/partials/market.html');
if (!gh_is_farmer()) {
    // المشتري و الزائر: مفيش أي زرار نشر في الصفحة أصلاً
    $market = preg_replace('#<button[^>]*id="newListingBtn".*?</button>#s', '', $market);
}
echo $market;
gh_page_end('market.php');
