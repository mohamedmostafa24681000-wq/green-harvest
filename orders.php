<?php
require_once __DIR__ . '/app/page.php';
gh_page_start('الطلبات', 'orders.php');
$role = gh_page_role();
if ($role === 'guest') {
    gh_refusal('buyer');
} elseif ($role === 'charity') {
    gh_refusal('charity');
} else {
    $farmer = gh_is_farmer();
    echo '<section class="section"><div class="wrap"><div class="section-head ruled">'
       . '<div class="ruleline"><span class="kicker">ORDERS</span><span class="ledgerline">' . ($farmer ? 'FARMER' : 'BUYER') . '</span></div>'
       . '<h2>' . ($farmer ? 'الطلبات الجاية عليك و طلباتك' : 'طلباتي') . '</h2>'
       . '<p>' . ($farmer ? 'اقبل أو ارفض الطلبات الجاية، و تابع طلباتك انت كمان.' : 'تابع حالة كل طلب عملته من السوق.') . '</p></div>'
       . '<div class="panel">' . gh_inline_modal('', 'ordersModal') . '</div>'
       . '</div></section>';
    if (!$farmer) {
        echo '<style>#ordersTabs,#ordersIn{display:none!important}</style>';
    }
}
gh_page_end('orders.php', 'ordersModal');
