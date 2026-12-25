<?php
require_once __DIR__ . '/app/his.php';
his_start('السوق', 'market.php');
his_page_hero('FARM TO MARKET', 'سوق Green Harvest', 'محاصيل معروضة من مزارعين، بالسعر و المنطقة. اطلب اللي محتاجه و المزارع يرد عليك.');
?>
<section class="section"><div class="wrap">
 <div class="panel reveal" style="margin-bottom:18px">
  <div class="row">
   <div><label data-ar="المحصول" data-en="Crop">المحصول</label><input id="fCrop" placeholder="مثلاً: طماطم"></div>
   <div><label data-ar="المحافظة" data-en="Governorate">المحافظة</label><select id="fGov"><option value="">كل المحافظات</option></select></div>
   <div><label data-ar="ابحث بالمنطقة" data-en="Search area">ابحث بالمنطقة</label><input id="fArea" placeholder="المركز / القرية"></div>
  </div>
  <div class="actions"><button class="primary" id="searchBtn">بحث</button><button class="outline" id="resetBtn">إلغاء الفلتر</button></div>
 </div>
 <?php if (his_user()): ?>
 <div class="chiprow" id="marketChips">
  <button class="chip on" id="chipAll">كل المحاصيل</button>
  <button class="chip" id="chipFollowing">متابعاتي</button>
 </div>
 <?php endif; ?>
 <div id="marketGrid" class="grid"></div>
 <div id="marketEmpty" class="empty" style="display:none">مفيش محاصيل مطابقة للفلتر ده.</div>
 <div id="marketMore" style="text-align:center;margin-top:18px;display:none"><button class="outline" id="moreBtn">عرض المزيد</button></div>
 <?php if (his_is_farmer()): ?>
 <div style="text-align:center;margin-top:22px"><a href="publish.php" style="text-decoration:none"><button class="primary" data-ar="انشر محصولك" data-en="Publish your crop">انشر محصولك</button></a></div>
 <?php else: ?>
 <div class="notice" style="margin-top:20px" data-ar="عرض المحصول و التبرع بالفائض متاحين لحسابات المزارعين. لو انت مزارع، حوّل حسابك من صفحة حسابي." data-en="Listing crops and donating surplus are for farmer accounts. If you farm, switch your account from the account page.">عرض المحصول و التبرع بالفائض متاحين لحسابات المزارعين. لو انت مزارع، حوّل حسابك من صفحة حسابي.</div>
 <?php endif; ?>
</div></section>

<div class="modal" id="orderModal"><div class="modalbox">
 <div style="display:flex;justify-content:space-between;align-items:center"><h2 style="margin:0;font-size:20px" id="orderTitle">اطلب محصول</h2><button class="iconbtn" id="orderClose">✕</button></div>
 <p class="hint" id="orderMeta"></p>
 <label data-ar="الكمية (كيلو)" data-en="Quantity (kg)">الكمية (كيلو)</label>
 <input id="orderQty" inputmode="decimal" placeholder="مثلاً: 50">
 <label data-ar="ملاحظة للمزارع (اختياري)" data-en="Note to the farmer (optional)">ملاحظة للمزارع (اختياري)</label>
 <textarea id="orderNote" placeholder="مثلاً: استلام يوم الجمعة"></textarea>
 <div id="orderErr" class="notice" style="display:none"></div>
 <div class="modal-actions"><button class="primary" id="orderSubmit">أكّد الطلب</button><button class="outline" id="orderCancel">إلغاء</button></div>
</div></div>
<?php his_end('market.php');
