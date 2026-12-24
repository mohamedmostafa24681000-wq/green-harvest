<?php
require_once __DIR__ . '/app/his.php';
$u = his_user();
his_start('تسجيل الدخول', 'login.php');
if ($u) {
    his_page_hero('ACCOUNT', 'انت داخل بالفعل', 'مسجّل باسم ' . htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') . '.');
    echo '<section class="section"><div class="wrap"><div class="panel" style="max-width:520px;margin:0 auto"><div class="actions"><a class="primary" href="account.php" style="text-decoration:none;display:inline-block">روح لحسابي</a><a class="outline" href="market.php" style="text-decoration:none;display:inline-block">السوق</a></div></div></div></section>';
} else {
    his_page_hero('WELCOME', 'أهلاً بيك في Green Harvest', 'سجّل دخولك أو اعمل حساب جديد خطوة بخطوة.');
    ?>
<section class="section"><div class="wrap"><div class="split">
 <div class="panel reveal">
  <h3 id="authTitle">تسجيل الدخول</h3>
  <div id="loginForm">
   <label data-ar="رقم الموبايل" data-en="Mobile number">رقم الموبايل</label><input id="loginPhone" inputmode="tel" placeholder="01xxxxxxxxx">
   <label data-ar="كلمة السر" data-en="Password">كلمة السر</label><input id="loginPass" type="password" placeholder="••••••••">
   <button class="primary" id="loginBtn" style="width:100%">دخول</button>
   <div class="hint" style="margin-top:10px">معندكش حساب؟ <a href="#" id="toRegister" style="color:var(--green2);font-weight:900">اعمل حساب جديد</a></div>
  </div>
  <div id="registerForm" style="display:none">
   <label data-ar="اسمك" data-en="Your name">اسمك</label><input id="regName" placeholder="اكتب اسمك">
   <label data-ar="رقم الموبايل" data-en="Mobile number">رقم الموبايل</label><input id="regPhone" inputmode="tel" placeholder="01xxxxxxxxx">
   <label data-ar="البريد الإلكتروني (اختياري)" data-en="Email (optional)">البريد الإلكتروني (اختياري)</label><input id="regEmail" type="email" inputmode="email" dir="ltr" placeholder="name@example.com">
   <label data-ar="كلمة السر" data-en="Password">كلمة السر</label><input id="regPass" type="password" placeholder="8 حروف على الأقل">
   <label data-ar="نوع الحساب" data-en="Account type">نوع الحساب</label>
   <select id="regRole"><option value="">اختار نوع الحساب</option><option value="farmer">فلاح / مزارع</option><option value="buyer">مشتري</option><option value="charity">جمعية خيرية</option></select>
   <button class="primary" id="regBtn" style="width:100%">إنشاء الحساب</button>
   <div class="hint" style="margin-top:10px">عندك حساب؟ <a href="#" id="toLogin" style="color:var(--green2);font-weight:900">سجّل دخولك</a></div>
  </div>
  <div id="otpForm" style="display:none">
   <p class="hint" id="otpInfo">بعتنالك كود تحقق. اكتبه هنا.</p>
   <label data-ar="كود التحقق" data-en="Verification code">كود التحقق</label><input id="otpCode2" inputmode="numeric" placeholder="6 أرقام">
   <div class="actions"><button class="primary" id="otpVerifyBtn2">تأكيد</button><button class="outline" id="otpSendBtn2">إعادة إرسال</button></div>
  </div>
  <div id="authErr" class="notice" style="display:none"></div>
 </div>
 <div class="panel reveal">
  <h3><?= his_icon('leaf', 20) ?> ليه حساب؟</h3>
  <div class="list-row"><div class="thumb" style="color:var(--green)"><?= his_icon('wheat', 22) ?></div><div><b>مزارع</b><div class="muted">تنشر محاصيلك، تستقبل الطلبات، و تعرض فائضك للتبرع.</div></div></div>
  <div class="list-row"><div class="thumb" style="color:var(--green)"><?= his_icon('market', 22) ?></div><div><b>مشتري</b><div class="muted">تشوف السوق و تطلب، و تتابع طلباتك.</div></div></div>
  <div class="list-row"><div class="thumb" style="color:var(--green)"><?= his_icon('heart', 22) ?></div><div><b>جمعية خيرية</b><div class="muted">تستقبل عروض فائض المحاصيل.</div></div></div>
 </div>
</div></div></section>
    <?php
}
his_end('login.php');
