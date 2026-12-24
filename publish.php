<?php
require_once __DIR__ . '/app/his.php';
his_start('انشر محصولك', 'publish.php');
if (!his_is_farmer()) {
    his_page_hero('PUBLISH A CROP', 'انشر محصولك', 'عرض المحصول متاح لحسابات المزارعين.');
    his_refusal(his_role() === 'guest' ? 'farmer' : 'farmer');
} else {
    his_page_hero('PUBLISH A CROP', 'انشر محصولك في السوق', 'اكتب بيانات المحصول، و هيظهر للمشترين على طول.');
    ?>
<section class="section"><div class="wrap"><div class="panel reveal" style="max-width:620px;margin:0 auto">
 <label data-ar="المحصول" data-en="Crop">المحصول</label><input id="lCrop" placeholder="مثلاً: طماطم">
 <div class="row">
  <div><label data-ar="الكمية (كيلو)" data-en="Quantity (kg)">الكمية (كيلو)</label><input id="lQty" inputmode="decimal" placeholder="مثلاً: 500"></div>
  <div><label data-ar="السعر للكيلو (جنيه)" data-en="Price per kg (EGP)">السعر للكيلو (جنيه)</label><input id="lPrice" inputmode="decimal" placeholder="مثلاً: 8.5"></div>
 </div>
 <div class="row">
  <div><label data-ar="المحافظة" data-en="Governorate">المحافظة</label><select id="lGov"><option value="">اختار المحافظة</option></select></div>
  <div><label data-ar="المركز / القرية" data-en="Area">المركز / القرية</label><input id="lArea" placeholder="مثلاً: المحلة الكبرى"></div>
 </div>
 <label data-ar="وصف مختصر (اختياري)" data-en="Short description (optional)">وصف مختصر (اختياري)</label><textarea id="lDesc" placeholder="مثلاً: طماطم طازة مقطوفة الصبح"></textarea>
 <div id="lErr" class="notice" style="display:none"></div>
 <button class="primary" id="saveListing" style="width:100%;margin-top:10px">انشر المحصول</button>
 <div id="lResult" class="result"></div>
</div></div></section>
    <?php
}
his_end('publish.php');
