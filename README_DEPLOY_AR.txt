Green Harvest - نسخة الباك إند الكاملة (PHP + MySQL)
=====================================================

إيه اللي في الحزمة:
- index.html        واجهة الموقع، بتتكلم مع الـAPI الحقيقي (مش بيانات مزيفة).
- assets/app.js     كل منطق الواجهة (تسجيل، سوق، تبرع، مساعد، صوت).
- sw.js             خدمة offline بنسخة كاش متغيرة.
- api/index.php     نقطة الدخول لكل الـAPI. الاستخدام: api/index.php?action=...
- app/              كود السيرفر: قاعدة البيانات، الجلسات، OTP، السوق، الذكاء الاصطناعي، الطقس.
- config/           الإعدادات: config.example.php (نموذج) + config.local.php (بيتحط على السيرفر فقط).
- Dockerfile + docker/  صورة جاهزة لأي منصة Docker (Railway مثلاً). شوف RAILWAY_DEPLOY_AR.txt.
- database/         schema.mysql.sql + seed_demo.sql.
- storage/          رفع الصور و السجلات (ممنوع الوصول المباشر ليها من المتصفح).

خطوات النشر على InfinityFree (أو أي استضافة PHP + MySQL)
--------------------------------------------------------
1) اعمل Website/Hosting Account، و اختار دومين فرعي مجاني.
2) من لوحة التحكم: MySQL Databases -> Create Database.
   خد: Host (زي sqlXXX.infinityfree.com) و Database name و Username و Password.
3) افتح phpMyAdmin -> قاعدة البيانات -> Import -> ارفع database/schema.mysql.sql.
   بعدين استورد database/seed_demo.sql (بيانات تجريبية للجمعيات فقط).
4) ارفع كل ملفات الحزمة جوه htdocs (مش في مجلد فرعي).
5) اعمل ملف config/config.local.php على السيرفر بنسخة من config/config.example.php
   و املأ بيانات قاعدة البيانات. لا ترفعه على GitHub ولا تبعته في أي محادثة.
   (بديل: متغيرات البيئة DB_HOST و DB_NAME و DB_USER و DB_PASS و مفاتيح الخدمات - و ده اللي بيستخدمه النشر على Railway.)
6) افتح: https://<الدومين>/api/index.php?action=health
   لازم ترجع "ok": true و "missing_tables": [].
7) افتح الموقع و جرّب: حساب جديد -> نشر محصول -> طلب.

مفاتيح الخدمات (كلها اختيارية، و الموقع بيقول "غير مفعّل" لو مش موجودة)
--------------------------------------------------------------------
- Gemini (تحليل الصور + المساعد): config/services/gemini/api_key
  الموديل الافتراضي gemini-3.8-flash و هو على الخطة المجانية.
- OpenWeather (الطقس و التنبيهات): services/openweather/api_key
  بنستخدم /data/2.5/weather و /data/2.5/forecast (الخطة المجانية).
- الخرايط: Leaflet + OpenStreetMap، من غير مفتاح و من غير فلوس.

التحقق من رقم الموبايل (OTP)
---------------------------
- القناة الحالية: إيميل. محتاج services/otp/email/provider و api_key
  (Brevo أو Resend) لأن استضافة InfinityFree مش بتسمح بـmail().
- SMS: services/otp/sms - متوقف لحد ما يبقى فيه مزود و رصيد.
- WhatsApp Cloud API: services/otp/whatsapp - متوقف (مدفوع لكل رسالة).
- dev: بيكتب الكود في storage/logs/otp.log - للتجربة المحلية فقط،
  و بيتقفل تلقائياً لو app.env مش development.

أمان
----
- كل الاستعلامات Prepared Statements.
- كلمة السر بـpassword_hash، و أكواد OTP بتتخزن hash فقط.
- الجلسة توكن عشوائي في كوكي HttpOnly + SameSite=Lax، و التعديلات JSON بس.
- حدود محاولات على التسجيل/الدخول/OTP/الذكاء الاصطناعي.
- رفع الصور: تحقق من النوع + إعادة ترميز بـGD (بيشيل أي بيانات مخفية).
- .htaccess بيمنع الوصول لـconfig/ app/ storage/ database/ و لملفات .sql و .log.
- ممنوع أي مفتاح أو كلمة سر في ملف عام أو مستودع عام.

ملاحظات مهمة
------------
- أسماء الجمعيات في seed_demo.sql كلها "جمعية تجريبية" و is_demo = 1.
  ممنوع تحط جمعية حقيقية غير بعد التحقق من بياناتها و تأكيدها إنها بتستقبل محاصيل.
- الكميات في السوق بتتحجز وقت الطلب، و بترجع لو الطلب اترفض أو اتلغى.
