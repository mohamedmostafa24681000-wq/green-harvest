<?php
require_once __DIR__ . '/app/his.php';
$farmer = his_is_farmer();
his_start('الجمعيات و نقاط الاستلام', 'charities.php');
his_page_hero('HARVEST WITH HEART', 'الجمعيات و نقاط الاستلام', 'جمعيات و نقاط استلام، و خريطة توضح الأقرب لك. الفلاح يقدر يعرض فائض محصوله للتبرع.');
?>
<section class="section"><div class="wrap">
 <div class="split">
  <div class="panel reveal">
   <h3><?= his_icon('pin', 20) ?> الجمعيات و الخريطة</h3>
   <div id="charityMap" style="height:260px;border-radius:18px;overflow:hidden;background:var(--surface2)"></div>
   <div class="actions" style="margin-top:12px"><button class="smallbtn" id="locateBtn"><?= his_icon('pin', 16) ?> اعرف موقعي و أقرب جمعية</button></div>
   <div id="weatherBox" class="notice" style="display:none;margin-top:12px"></div>
   <div class="notice" style="margin-top:12px" data-ar="الجمعيات الحقيقية تُنشر بعد التحقق من بياناتها و تأكيد قبولها للمحاصيل. الصفوف المكتوب عليها «بيانات تجريبية» مش جهات حقيقية." data-en="Real charities are published only after verification and confirmation that they accept produce. Rows marked demo are not real organisations.">الجمعيات الحقيقية تُنشر بعد التحقق من بياناتها و تأكيد قبولها للمحاصيل. الصفوف المكتوب عليها «بيانات تجريبية» مش جهات حقيقية.</div>
   <figure class="band"><img src="assets/img/field.jpg" alt="حقل أرشيفي" loading="lazy" width="1200" height="800"><figcaption>ARCHIVE FIELD c.1945 · PUBLIC DOMAIN / UNSPLASH</figcaption></figure>
   <div class="charity-list" id="charityList" style="margin-top:14px;grid-template-columns:1fr"></div>
  </div>
  <?php if ($farmer): ?>
  <div class="panel reveal">
   <h3><?= his_icon('hand', 20) ?> جهّز طلب التبرع</h3>
   <label data-ar="نوع المحصول" data-en="Crop type">نوع المحصول</label><input id="donCrop" placeholder="مثلاً: بطاطس">
   <label data-ar="الكمية التقريبية" data-en="Approximate quantity">الكمية التقريبية</label><input id="donQty" placeholder="مثلاً: 100 كيلو">
   <label data-ar="المنطقة" data-en="Area">المنطقة</label><input id="donArea" placeholder="المركز / القرية">
   <label data-ar="الجمعية (اختياري)" data-en="Charity (optional)">الجمعية (اختياري)</label><select id="donCharity"><option value="">بدون تحديد</option></select>
   <label data-ar="ملاحظات" data-en="Notes">ملاحظات</label><textarea id="donNote" placeholder="مثلاً: متاح الاستلام يوم الجمعة"></textarea>
   <button class="primary" id="donBtn" style="width:100%;margin-top:8px">سجّل طلب التبرع</button>
   <div id="donResult" class="result"></div>
  </div>
  <?php else: ?>
  <div class="panel reveal">
   <h3><?= his_icon('wheat', 20) ?> فائض المحصول</h3>
   <p data-ar="عرض فائض المحصول للتبرع متاح لحسابات المزارعين. لو عندك فائض، حوّل حسابك لمزارع من صفحة حسابي." data-en="Offering surplus produce for donation is for farmer accounts. If you have surplus, switch to a farmer account from the account page.">عرض فائض المحصول للتبرع متاح لحسابات المزارعين. لو عندك فائض، حوّل حسابك لمزارع من صفحة حسابي.</p>
   <div class="actions"><a class="outline" href="account.php" style="text-decoration:none;display:inline-block">حسابي</a><a class="primary" href="market.php" style="text-decoration:none;display:inline-block">السوق</a></div>
  </div>
  <?php endif; ?>
 </div>
</div></section>
<?php his_end('charities.php');
