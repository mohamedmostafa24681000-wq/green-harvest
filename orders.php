<?php
require_once __DIR__ . '/app/his.php';
$role = his_role();
$farmer = his_is_farmer();
his_start('الطلبات', 'orders.php');
if ($role === 'guest') {
    his_page_hero('ORDERS', 'الطلبات', 'متابعة الطلبات محتاجة حساب.');
    his_refusal('buyer');
} elseif ($role === 'charity') {
    his_page_hero('ORDERS', 'الطلبات', 'حساب الجمعية مش بيعمل طلبات في السوق.');
    his_refusal('charity');
} else {
    his_page_hero('ORDERS', $farmer ? 'الطلبات الجاية و طلباتك' : 'طلباتي', $farmer ? 'اقبل أو ارفض الطلبات الجاية عليك، و تابع طلباتك انت كمان.' : 'تابع حالة كل طلب عملته من السوق.');
    ?>
<section class="section"><div class="wrap">
 <?php if ($farmer): ?>
 <div class="panel reveal" style="margin-bottom:18px"><h3><?= his_icon('list', 20) ?> الطلبات الجاية عليك</h3><div id="ordersIn" class="orders-list"></div></div>
 <?php endif; ?>
 <div class="panel reveal"><h3><?= his_icon('list', 20) ?> <?= $farmer ? 'طلباتي أنا' : 'طلباتي' ?></h3><div id="ordersOut" class="orders-list"></div></div>
</div></section>
    <?php
}
his_end('orders.php');
