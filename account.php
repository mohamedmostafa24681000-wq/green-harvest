<?php
require_once __DIR__ . '/app/his.php';
$u = his_user();
his_start('حسابي', 'account.php');
if (!$u) {
    his_page_hero('ACCOUNT', 'حسابي', 'محتاج تسجّل دخولك الأول.');
    his_refusal('buyer');
} else {
    his_page_hero('ACCOUNT', 'حسابي', 'بياناتك، تأكيد الرقم، و نوع الحساب.');
    ?>
<section class="section"><div class="wrap"><div class="split">
 <div class="panel reveal">
  <h3><?= his_icon('user', 20) ?> بياناتي</h3>
  <div class="list-row"><div><b id="accName">—</b><div class="muted" id="accPhone">—</div></div><span class="pill" id="accRole">—</span></div>
   <?php if (gh_otp_any_deliverable()): ?>
 <div class="list-row"><div><b data-ar="حالة الرقم" data-en="Phone status">حالة الرقم</b><div class="muted" id="accVerified">—</div></div><button class="btn-sm" id="accVerifyBtn">أكّد رقمك</button></div>
<div id="otpBox" style="display:none;margin-top:12px">
   <label data-ar="كود التحقق" data-en="Verification code">كود التحقق</label><input id="otpCode" inputmode="numeric" placeholder="6 أرقام">
   <div class="actions"><button class="btn-sm" id="otpVerifyBtn">تأكيد</button><button class="btn-sm ghost" id="otpSendBtn">ابعت الكود</button></div>
   <div class="hint" id="otpHint"></div>
  </div>
  <?php else: ?>
  <div class="list-row"><div><b data-ar="حالة الرقم" data-en="Phone status">حالة الرقم</b><div class="muted" id="accVerified">—</div></div></div>
  <div class="hint" style="margin-top:8px" data-ar="تأكيد الرقم مش متاح دلوقتي: مفيش خدمة إرسال أكواد مربوطة بالسيرفر." data-en="Phone confirmation is not available yet: no code-delivery service is connected.">تأكيد الرقم مش متاح دلوقتي: مفيش خدمة إرسال أكواد مربوطة بالسيرفر.</div>
  <?php endif; ?>
  <div class="actions" style="margin-top:14px"><button class="outline" id="logoutBtn">خروج</button></div>
 </div>
 <div class="panel reveal">
  <h3><?= his_icon('gear', 20) ?> إعدادات الحساب</h3>
  <?php if ($u['role'] === 'buyer'): ?>
  <p data-ar="حسابك مشتري: تشتري من السوق و تتابع طلباتك. لو انت مزارع، حوّله." data-en="Your account is a buyer: you can buy from the market and track orders. If you farm, switch it.">حسابك مشتري: تشتري من السوق و تتابع طلباتك. لو انت مزارع، حوّله.</p>
  <button class="primary" id="roleUpgradeBtn" style="width:100%">حوّل حسابي لمزارع</button>
  <?php elseif (his_is_farmer()): ?>
  <p data-ar="حسابك مزارع: تنشر محاصيلك، تستقبل الطلبات، و تعرض فائضك للتبرع." data-en="Your account is a farmer: you publish crops, receive orders, and offer surplus.">حسابك مزارع: تنشر محاصيلك، تستقبل الطلبات، و تعرض فائضك للتبرع.</p>
  <div class="actions"><a class="btn-sm" href="publish.php" style="text-decoration:none;display:inline-block">انشر محصول</a><a class="btn-sm ghost" href="orders.php" style="text-decoration:none;display:inline-block">الطلبات</a></div>
  <?php else: ?>
  <p data-ar="حسابك جمعية: تستقبل عروض الفائض من المزارعين." data-en="Your account is a charity: you receive surplus offers from farmers.">حسابك جمعية: تستقبل عروض الفائض من المزارعين.</p>
  <a class="btn-sm" href="charities.php" style="text-decoration:none;display:inline-block">عروض الفائض</a>
  <?php endif; ?>
  <div class="list-row" style="margin-top:16px"><div><b data-ar="الوضع الليلي" data-en="Dark mode">الوضع الليلي</b><div class="muted">☾ / ☀</div></div><button class="btn-sm ghost" id="themeBtn2">تبديل</button></div>
 </div>
</div></div></section>
    <?php
}
his_end('account.php');
