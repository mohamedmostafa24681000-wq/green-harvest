<?php
require_once __DIR__ . '/app/page.php';
$u = gh_page_user();
$role = gh_page_role();
gh_page_start('الرئيسية', 'index.php');
echo file_get_contents(__DIR__ . '/partials/hero.html');
?>
<section class="section"><div class="wrap">
  <div class="section-head ruled">
    <div class="ruleline"><span class="kicker">WHAT YOU CAN DO HERE</span><span class="ledgerline">GUIDE</span></div>
    <h2>الموقع بيشتغل إزاي</h2>
    <p>كل حاجة ليها صفحتها. دوس على اللي انت عايزه و انتقل على طول.</p>
  </div>
  <div class="guide-grid">
    <a class="guide-card" href="market.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9h18l-2 11H5z"/><path d="M8 9c0-4 8-4 8 0"/></svg></span>
      <b>السوق</b>
      <p>شوف المحاصيل المعروضة بالأسعار و المناطق، فلتر بالمحصول أو المحافظة، و اطلب اللي محتاجه.</p>
      <span class="guide-go">افتح السوق ←</span>
    </a>
    <a class="guide-card" href="publish.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21C7 21 3 17 3 12 3 7 8 3 21 3c0 13-4 18-9 18z"/><path d="M12 21c0-6 3-10 7-13"/></svg></span>
      <b>انشر محصولك</b>
      <p>للمزارعين: اكتب المحصول و الكمية و السعر، و المحصول يظهر في السوق فوراً.</p>
      <span class="guide-go">انشر محصول ←</span>
    </a>
    <a class="guide-card" href="orders.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18H6z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg></span>
      <b>الطلبات</b>
      <p>المشتري يتابع طلباته، و المزارع يشوف الطلبات الجاية عليه و يقبلها أو يرفضها.</p>
      <span class="guide-go">افتح الطلبات ←</span>
    </a>
    <a class="guide-card" href="charities.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20C4 14 3 9 6.5 6.5 9 4.5 12 6 12 8c0-2 3-3.5 5.5-1.5C21 9 20 14 12 20z"/></svg></span>
      <b>الجمعيات و نقاط الاستلام</b>
      <p>خريطة بالجمعيات القريبة منك، و الفلاح يقدر يعرض فائض محصوله للتبرع.</p>
      <span class="guide-go">افتح الجمعيات ←</span>
    </a>
    <a class="guide-card" href="assistant.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/></svg></span>
      <b>المساعد و فحص الصورة</b>
      <p>اسأل عن محصولك أو صوّر الورقة و خلي المساعد يقولك المشكلة و العلاج.</p>
      <span class="guide-go">افتح المساعد ←</span>
    </a>
    <a class="guide-card" href="account.php">
      <span class="licon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg></span>
      <b>حسابي</b>
      <p>بياناتك، تأكيد الرقم، تبديل نوع الحساب، و الوضع الليلي.</p>
      <span class="guide-go">افتح حسابي ←</span>
    </a>
  </div>
</div></section>
<?php
echo file_get_contents(__DIR__ . '/partials/academy.html');
gh_page_end('index.php');
