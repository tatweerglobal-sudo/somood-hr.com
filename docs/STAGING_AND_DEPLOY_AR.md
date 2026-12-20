# دليل النسخة التجريبية (`staging.somood-hr.com`) وإعادة النشر الآمن

هذا الدليل يوضح كيفية فصل **Staging** و**Production** بصورة صريحة باستخدام مسارات مطلقة خارج مجلدات النشر، وضمان عدم فقدان أي وظائف أو صور عند إعادة النشر من GitHub.

---

## 1. هيكل المجلدات المقترح على Hostinger (خارج مجلدات Git)

```text
/home/USER/
├── somood-config/
│   ├── staging.php         ← إعدادات قاعدة staging (خارج GitHub)
│   └── production.php      ← إعدادات قاعدة production (خارج GitHub)
├── somood-data/
│   ├── staging/
│   │   └── uploads/jobs/   ← صور staging (خارج مجلد النشر)
│   └── production/
│       └── uploads/jobs/   ← صور production (خارج مجلد النشر)
└── domains/somood-hr.com/
    ├── public_html/        ← مجلد نشر production (فرع main لاحقًا)
    └── staging/            ← مجلد نشر staging (فرع feature/job-management-dashboard)
```

> يتعرف `api/bootstrap.php` تلقائيًا على البيئة من اسم النطاق (`staging.somood-hr.com` → `staging.php`، `somood-hr.com` → `production.php`) أو من متغير البيئة `SOMOOD_ENV` أو `SOMOOD_CONFIG_PATH`.

---

## 2. متطلبات PHP على Hostinger

تأكد من تفعيل الإضافات التالية في **hPanel → Advanced → PHP Configuration** (إصدار PHP 8.1 أو 8.2):
- `pdo_mysql`
- `mbstring`
- `fileinfo`
- `gd` (**إلزامية** — يرفض النظام رفع أي صورة إذا كانت GD غير مفعلة أو فشلت إعادة الترميز)
- `zip` (للنسخ الاحتياطي والاستعادة الكاملة مع الصور بصيغة ZIP)
- `json`

---

## 3. إنشاء قاعدة بيانات Staging والترحيل لمرة واحدة

1. أنشئ قاعدة بيانات مستقلة في **hPanel → Databases → Management** (منفصلة تمامًا عن الإنتاج ونظام Somood Recruitment CRM).
2. انسخ `api/config.example.php` إلى `/home/USER/somood-config/staging.php` وعدّل:
   - بيانات قاعدة الـ staging
   - `uploads.dir` → `/home/USER/somood-data/staging/uploads/jobs`
   - `uploads.public_prefix` → `'api/media/'`
3. شغّل الترحيل المرقّم عبر SSH:
   ```bash
   cd /home/USER/domains/somood-hr.com/staging
   SOMOOD_ENV=staging php scripts/migrate.php
   ```
   > يُسجّل النظام الترحيلات داخل جدول `schema_migrations`؛ فإذا حُذفت إحدى الوظائف الـ13 الأصلية وأُعيد تشغيل `migrate.php` **فلن تعود أبدًا**.
   > في حال الاستيراد اليدوي عبر phpMyAdmin: استورد `api/schema.sql` ثم `api/seed.sql` **مرة واحدة فقط** عند التأسيس.

---

## 4. إنشاء حساب المدير بطريقة آمنة (إدخال مخفي)

```bash
SOMOOD_ENV=staging php scripts/create-admin.php admin "مدير الموقع"
```
سيطلب منك السكربت **كلمة المرور بشكل تفاعلي مخفي** (مع تأكيدها) — ويرفض تمرير كلمة المرور كمعامل في أمر SSH حتى لا تظهر في `~/.bash_history` أو `ps aux`.

---

## 5. اختبار صلاحيات مجلد الصور

```bash
mkdir -p /home/USER/somood-data/staging/uploads/jobs
chmod 750 /home/USER/somood-data/staging/uploads/jobs
```
تُخدم الصور المرفوعة بأمان عبر `GET /api/media/{filename}` دون الحاجة لوضعها داخل مجلد النشر أو استخدام symlinks، وتُفحص تلقائيًا بصلاحيات الكتابة (`is_writable`) قبل الحفظ.

---

## 6. النسخ الاحتياطي الشامل (البيانات + الصور)

من داخل **لوحة التحكم → النسخ الاحتياطي**:
- **تصدير كامل (ZIP):** يحفظ `jobs.json` + جميع الصور المرفوعة داخل مجلد `images/` في ملف واحد.
- **الاستعادة (ZIP أو JSON):** تستعيد الوظائف داخل Transaction مع فحص كل صورة وإعادة ترميزها عبر GD قبل حفظها.

---

## 7. ضمان عدم فقدان البيانات عند إعادة النشر من GitHub

لأن:
- **قاعدة البيانات** مستقلة عن Git،
- **ملفات الإعدادات** موجودة في `/home/USER/somood-config/` خارج مجلد النشر،
- **الصور المرفوعة** موجودة في `/home/USER/somood-data/` خارج مجلد النشر،

فحتى لو تم **مسح مجلد الكود بالكامل وإعادة استنساخه من GitHub**، تبقى جميع الوظائف والصور وإعدادات الاتصال سليمة 100%.
