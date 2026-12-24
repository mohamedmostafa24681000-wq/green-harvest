<?php
require_once __DIR__ . '/app/his.php';
his_start('طبيب النبات', 'assistant.php');
his_page_hero('YOUR DIGITAL FARM COMPANION', 'اسأل طبيب النبات', 'صوّر النبات أو اشرح اللي ملاحظه بصوتك. التحليل رأي مبدئي بالذكاء الاصطناعي، مش تشخيص زراعي نهائي.');
?>
<section class="section"><div class="wrap"><div class="split">
 <div class="panel reveal">
  <h3><?= his_icon('camera', 20) ?> افحص صورة النبات</h3>
  <p data-ar="اختار صورة واضحة للورقة أو الساق أو الثمرة." data-en="Choose a clear photo of the leaf, stem or fruit.">اختار صورة واضحة للورقة أو الساق أو الثمرة.</p>
  <label class="upload"><input type="file" id="plantImage" accept="image/*"><div style="font-size:35px">＋</div><b data-ar="اضغط لاختيار صورة" data-en="Tap to choose a photo">اضغط لاختيار صورة</b><div class="hint" data-ar="JPG أو PNG من كاميرا الموبايل" data-en="JPG or PNG from your phone camera">JPG أو PNG من كاميرا الموبايل</div></label>
  <div id="preview" style="margin-top:12px"></div>
  <label data-ar="اسم المحصول (اختياري)" data-en="Crop name (optional)">اسم المحصول (اختياري)</label><input id="plantCrop" placeholder="مثلاً: طماطم">
  <button class="primary" id="diagnoseBtn" style="width:100%;margin-top:8px">حلّل الصورة</button>
  <div class="result" id="diagnosis" aria-live="polite"></div>
 </div>
 <div class="panel reveal">
  <h3><?= his_icon('mic', 20) ?> اتكلم مع المساعد</h3>
  <p data-ar="اكتب سؤالك أو اضغط الميكروفون واتكلم." data-en="Type your question or tap the microphone to speak.">اكتب سؤالك أو اضغط الميكروفون واتكلم.</p>
  <figure class="band"><img src="assets/img/cucumber.jpg" alt="خيار طازة" loading="lazy" width="1200" height="800"><figcaption>PHOTO · UNSPLASH</figcaption></figure>
  <div class="chatlog" id="chatlog"><div class="bubble bot">أهلاً بيك! أنا مساعد Green Harvest. اسألني عن محصولك، أو قول لي عايز تنشر محصول أو تشتري، و أنا أجهزلك الخطوة.</div></div>
  <div class="chatcontrols"><input id="chatInput" placeholder="اكتب سؤالك هنا..." aria-label="رسالتك"><button class="smallbtn" id="sendChat">إرسال</button><button class="smallbtn" id="micBtn" title="تحدث"><?= his_icon('mic', 16) ?></button></div>
  <div class="hint" style="margin-top:9px" data-ar="اضغط 🔊 بجانب أي رد لسماعه." data-en="Tap 🔊 beside any reply to hear it.">اضغط 🔊 بجانب أي رد لسماعه.</div>
 </div>
</div></div></section>
<?php his_end('assistant.php');
