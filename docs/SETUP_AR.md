# دليل إعداد وتشغيل SOMOOD Job Manager على Hostinger

هذا الدليل يشرح خطوة بخطوة كيفية تفعيل **لوحة إدارة الوظائف (SOMOOD Job Manager)** وقاعدة البيانات المستقلة على استضافة **Hostinger** دون المساس بنظام Somood Recruitment CRM أو أي قاعدة بيانات أخرى.

---

## 1. المتطلبات على Hostinger

من لوحة **hPanel**:
1. تأكد أن إصدار **PHP** هو **8.1 أو أحدث** (8.2 موصى به) من قسم **Advanced → PHP Configuration**.
2. تأكد من تفعيل الإضافات التالية (مفعّلة افتراضيًا عادةً على Hostinger):
   - `pdo_mysql`
   - `fileinfo`
   - `gd` (لتنظيف الصور وإعادة ضغطها أمنيًا)
   - `mbstring`
   - `json`
3. تأكد من وجود شهادة **SSL (HTTPS)** مفعلة على `somood-hr.com`.

---

## 2. إنشاء قاعدة بيانات مستقلة

1. افتح **hPanel → Databases → Management**.
2. أنشئ قاعدة بيانات جديدة **مستقلة تمامًا** خاصة بموقع صمود (مثال مقترح: `uXXXX_somood_jobs`).
3. أنشئ مستخدم قاعدة بيانات بكلمة مرور قوية واحفظ القيم الثلاث (اسم القاعدة، اسم المستخدم، كلمة المرور).
4. **مهم:** لا تستخدم قاعدة بيانات نظام CRM الحالي.

---

## 3. إنشاء الجداول وترحيل الوظائف الـ13 الحالية

### الطريقة أ: عبر phpMyAdmin (بدون SSH)
1. افتح **phpMyAdmin** لقاعدة البيانات الجديدة.
2. انتقل إلى تبويب **Import**.
3. استورد الملف `api/schema.sql` أولًا.
4. استورد الملف `api/seed.sql` ثانيًا (يستخدم `INSERT IGNORE` على `slug` الفريد، لذا لن تتكرر الوظائف حتى لو أعدت استيراده).

### الطريقة ب: عبر SSH
```bash
cd /home/USER/domains/somood-hr.com/public_html
php scripts/migrate.php
```

---

## 4. إعداد ملف الاتصال `api/config.php`

1. انسخ `api/config.example.php` إلى `api/config.php` على الخادم فقط.
2. عدّل القيم داخل `api/config.php`:
   - `env` → `'production'`
   - `db.host` → `'localhost'` أو `'127.0.0.1'` (حسب Hostinger)
   - `db.name` → اسم قاعدة البيانات الجديدة
   - `db.user` → اسم المستخدم
   - `db.pass` → كلمة المرور
3. **تحذير أمني:** ملف `api/config.php` مضاف إلى `.gitignore`؛ لا ترفعه أبدًا إلى GitHub.

---

## 5. إنشاء حساب مدير الموقع

### عبر SSH (الطريقة الموصى بها)
```bash
cd /home/USER/domains/somood-hr.com/public_html
php scripts/create-admin.php admin "كلمة_مرور_قوية_لا_تقل_عن_10_أحرف" "مدير الموقع"
```

> لإعادة تعيين كلمة المرور مستقبلًا، أعد تشغيل نفس الأمر بكلمة المرور الجديدة.

### في حال عدم توفر SSH
يمكنك توليد تجزئة Bcrypt/Argon2id آمنة محليًا أو عبر أداة موثوقة وإدخالها في جدول `admin_users` عبر phpMyAdmin:
```sql
INSERT INTO admin_users (username, display_name, password_hash, is_active)
VALUES ('admin', 'مدير الموقع', '<PASSWORD_HASH>', 1);
```
> لا تحفظ كلمة المرور النصية داخل أي ملف على الخادم أو في GitHub.

---

## 6. صلاحيات مجلد الصور

تأكد أن المجلد `uploads/jobs/` موجود وقابل للكتابة بصلاحية `755`، مع بقاء ملف `uploads/jobs/.htaccess` بداخله لمنع تنفيذ أي ملفات برمجية.

---

## 7. الإغلاق التلقائي للوظائف المنتهية

يقوم الـ API تلقائيًا بإغلاق أي وظيفة منشورة تجاوزت `expires_at` فور استعراض الوظائف أو لوحة التحكم.
وإذا رغبت في مهمة Cron يومية اختيارية من **hPanel → Advanced → Cron Jobs**:
```bash
5 0 * * * /usr/bin/php /home/USER/domains/somood-hr.com/public_html/scripts/cron-expire.php >/dev/null 2>&1
```

---

## 8. الدخول إلى لوحة التحكم والنسخ الاحتياطي

- رابط اللوحة: `https://somood-hr.com/admin/`
- النسخ الاحتياطي والاستعادة: من قسم **النسخ الاحتياطي** داخل اللوحة يمكنك تحميل ملف JSON لجميع الوظائف واستعادته بوضع **دمج وتحديث** أو **استبدال كامل**.

---

## 9. فصل بيئة التطوير عن الإنتاج

- يُنصح باختبار الفرع `feature/job-management-dashboard` على نطاق فرعي تجريبي (مثل `staging.somood-hr.com`) مع قاعدة بيانات تجريبية منفصلة وملف `api/config.php` خاص بها قبل الدمج إلى `main`.
- لا تدمج إلى `main` قبل التحقق الكامل وموافقة مدير المشروع.

---

## 10. قائمة التحقق الأمني

- [ ] `api/config.php` غير موجود في GitHub.
- [ ] HTTPS مفعل على الموقع ولوحة التحكم.
- [ ] كلمة مرور المدير طويلة وقوية (10+ أحرف).
- [ ] ملف `uploads/jobs/.htaccess` يمنع تنفيذ ملفات PHP أو أي نصوص برمجية.
- [ ] الوصول المباشر إلى `api/config.php` و`api/schema.sql` و`api/seed.sql` يعيد `403 Forbidden`.
- [ ] لا يتم عرض أسماء الشركات المخفية في `GET /api/jobs`.
- [ ] تمت تجربة تصدير نسخة احتياطية JSON بنجاح.
