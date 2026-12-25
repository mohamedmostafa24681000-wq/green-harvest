<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * Green Harvest - نموذج إعدادات.
 * انسخ الملف ده باسم config.php في نفس المجلد و املأ القيم.
 * ملف config.php الحقيقي لازم يفضل على السيرفر فقط: ممنوع رفعه على GitHub
 * أو إرساله في أي محادثة.
 */
return [
    'app' => [
        // development | production
        'env'        => 'production',
        'debug'      => false,
        'timezone'   => 'Africa/Cairo',
        'base_url'   => '', // مثال: https://greenharvest.infinityfreeapp.com
        'site_name'  => 'Green Harvest',
        // رقم واتساب الفريق لخطوة تأكيد سريع اختيارية (wa.me). سيبه فاضي لو مش عايزها تظهر.
        'whatsapp_contact' => '',
    ],

    'db' => [
        // mysql للإنتاج (InfinityFree)، sqlite للتشغيل المحلي فقط
        'driver'  => 'mysql',
        'host'    => 'sql000.infinityfree.com',
        'port'    => 3306,
        'name'    => 'if0_00000000_greenharvest',
        'user'    => 'if0_00000000',
        'pass'    => '',
        'charset' => 'utf8mb4',
        // يُستخدم فقط عندما driver = sqlite
        'path'    => __DIR__ . '/../storage/greenharvest.sqlite',
    ],

    'owner' => [
        // حساب المالك بيتحوّل admin تلقائياً عند التسجيل (بالبريد أو الرقم). مفيش حساب بيتعمل من نفسه.
        'email' => '',
        'phone' => '',
    ],

    'security' => [
        'session_ttl_days'        => 30,
        'session_cookie'          => 'gh_session',
        'password_min_length'     => 8,
        'otp_ttl_minutes'         => 10,
        'otp_max_attempts'        => 5,
        'otp_resend_seconds'      => 60,
        'login_max_attempts'      => 8,     // لكل 15 دقيقة لكل IP+رقم
        'login_window_minutes'    => 15,
        'ai_max_per_hour'         => 30,    // لكل مستخدم
        'upload_max_bytes'        => 5242880, // 5 ميجا
        'require_phone_verified'  => true,  // لازم رقم متحقق قبل النشر/الطلب
    ],

    'services' => [
        'gemini' => [
            'api_key' => '',
            // موديل على الخطة المجانية (Free of charge) حسب صفحة أسعار جوجل في 24 ديسمبر 2026
            'model'   => 'gemini-3.8-flash',
            // موديلات بديلة تُجرّب لو الأساسي رجع 503/429 (زحمة عند جوجل).
            // الاتنين دول متأكدين على الـAPI في 25 ديسمبر 2026.
            'fallback_models' => ['gemini-3.6-flash', 'gemini-3.5-flash'],
            // إصدار الـInteractions API. من غيره الـendpoint بيرفض شكل الـinput.
            'api_revision'    => '2026-05-20',
            // أقصى وقت لكل موديل بالثواني (قبل ما نجرّب البديل)
            'timeout_seconds' => 25,
            // سيبها فاضية في الإنتاج؛ موجودة عشان نقدر نختبر برد وهمي محلياً
            'endpoint' => '',
        ],
        'openweather' => [
            'api_key' => '',
        ],
        'otp' => [
            // القناة الافتراضية: email | sms | whatsapp | dev
            'default_channel' => 'email',
            'sms'    => ['enabled' => false, 'provider' => '', 'api_key' => '', 'sender' => ''],
            // email: لازم مزود إرسال حقيقي. mail() بتاعة PHP مش بتشتغل على الاستضافة السحابية.
            // provider: brevo | resend | smtp  (فاضي = مفيش إرسال، و الكود مش بيحاول)
            'email'  => [
                'enabled'   => true,
                'provider'  => '',
                'api_key'   => '',
                'from'      => 'no-reply@example.com',
                'from_name' => 'Green Harvest',
                // smtp: أي مزود SMTP، مثل Gmail (smtp.gmail.com:587 مع App Password)
                'smtp'      => ['host' => '', 'port' => 587, 'user' => '', 'pass' => '', 'secure' => 'tls'],
            ],
            // WhatsApp Cloud API (Meta) - يحتاج حساب أعمال و رقم مرسل.
            // أي رسالة بيبدأها البزنس (زي كود التحقق) لازم تكون template معتمد من نوع authentication،
            // مش رسالة نصية عادية. من غير template القناة دي مش بتتبعت خالص.
            'whatsapp' => [
                'enabled'         => false,
                'phone_number_id' => '',
                'token'           => '',
                'template'        => '',   // اسم قالب authentication المعتمد
                'template_lang'   => 'ar', // كود لغة القالب
            ],
            // dev: يكتب الكود في storage/logs/otp.log - للتجربة المحلية فقط
            'dev'    => ['enabled' => false],
        ],
    ],
];
