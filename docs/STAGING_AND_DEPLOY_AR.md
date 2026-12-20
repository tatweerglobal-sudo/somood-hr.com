# دليل النسخة التجريبية (`staging.somood-hr.com`) وإعادة النشر الآمن

هذا الدليل يوضح كيفية تشغيل النسخة التجريبية على Hostinger وضمان عدم فقدان الوظائف أو الصور أو إعدادات قاعدة البيانات عند إعادة نشر الكود من GitHub.

---

## 1. إعداد النسخة التجريبية على Hostinger (`staging.somood-hr.com`)

1. من **hPanel → Domains → Subdomains**:
   - أنشئ النطاق الفرعي `staging.somood-hr.com` بمجلد جذر مستقل (مثال: `/home/USER/domains/somood-hr.com/public_html/staging` أو خارج `public_html`).
   - فعّل شهادة SSL مجانية (AutoSSL) للنطاق الفرعي.
2. من **hPanel → Databases → Management**:
   - أنشئ قاعدة بيانات مستقلة **خاصة بالنسخة التجريبية فقط** (مثال: `uXXXX_somood_jobs_staging`).
   - **لا تربطها** بقاعدة بيانات الموقع الفعلي أو نظام Somood Recruitment CRM.
3. من **hPanel → Advanced → Git**:
   - اربط المستودع `https://github.com/tatweerglobal-sudo/somood-hr.com`.
   - اختر الفرع **`feature/job-management-dashboard`** (وليس `main`).
   - وجّه مسار النشر إلى مجلد `staging`.
4. استورد الجداول والبيانات الأولية في قاعدة الـ staging:
   - استورد `api/schema.sql` ثم `api/seed.sql` عبر phpMyAdmin، **أو** شغّل عبر SSH:
     ```bash
     php scripts/migrate.php
     ```
5. ملف الإعدادات (خارج GitHub):
   - الأفضل أمنيًا: انسخ `api/config.example.php` إلى **`../somood-jobs-config.php`** (خارج مجلد الويب `staging`)، وسيتعرف عليه النظام تلقائيًا مع أولوية أعلى من `api/config.php`.
   - أو انسخه إلى `api/config.php` داخل مجلد الويب (وهو مضاف إلى `.gitignore` ومحمي بـ `.htaccess`).
6. أنشئ حساب المدير بأمان عبر SSH:
   ```bash
   php scripts/create-admin.php admin "StrongPass!Min10Chars" "مدير الموقع"
   ```

---

## 2. ضمان عدم ضياع البيانات عند إعادة النشر من GitHub

- **الوظائف وبياناتها:** مخزنة بالكامل داخل قاعدة MariaDB/MySQL المستقلة؛ لا تُمس إطلاقًا عند تحديث الكود أو سحب Commit جديد من GitHub.
- **الصور المرفوعة (`uploads/jobs/`):** المجلد مضاف إلى `.gitignore` (مع الإبقاء على `.htaccess` و`.gitkeep`). عند تشغيل `git pull` لا تُحذف أي صورة مرفوعة.
  - **مهم جدًا:** ممنوع تشغيل `git clean -fd` أو حذف المجلد واستبداله يدويًا دون نسخ `uploads/jobs/` و`api/config.php`!
  - لتحديث الكود بأمان: استخدم دائمًا زر **Pull / Deploy** في Hostinger Git أو `git pull origin feature/job-management-dashboard`.
  - خيار إضافي لحماية مطلقة: يمكن وضع مجلد الصور خارج مجلد الويب وضبط `uploads.dir` في `somood-jobs-config.php` أو ربطه بـ symlink، والاحتفاظ بنسخة احتياطية JSON دورية من قسم **النسخ الاحتياطي** داخل `/admin/`.
- **إعدادات قاعدة البيانات:** ملف `api/config.php` في `.gitignore`، والأفضل وضعه خارج مجلد الويب في `../somood-jobs-config.php` (أو تحديد مساره عبر متغير البيئة `SOMOOD_CONFIG_PATH`).

---

## 3. إنشاء حساب المدير بطريقة آمنة

- **الطريقة الموصى بها (SSH):** `php scripts/create-admin.php <username> <password> "<display_name>"` (يُشفّر كلمة المرور بـ `PASSWORD_ARGON2ID` أو `PASSWORD_BCRYPT`).
- **لا تشارك** كلمة المرور في البريد أو المحادثات أو داخل ملفات المستودع.
- غيّر كلمة المرور دوريًا من داخل **إعدادات الحساب والأمان** في `/admin/`.
- تأكد من أن `scripts/` محظورة من الويب عبر `.htaccess` وأن السكربتات ترفض التشغيل إلا من `CLI`.

---

## 4. قبل الدمج إلى `main`

- [ ] تشغيل الموقع على `https://staging.somood-hr.com/` والتأكد من عمل جميع الأقسام.
- [ ] التحقق من `https://staging.somood-hr.com/admin/` وتجربة الإضافة والتعديل والحذف والنشر والإخفاء ورفع الصور.
- [ ] التحقق من أن `https://staging.somood-hr.com/api/config.php` و`api/schema.sql` و`api/seed.sql` تعيد `403`.
- [ ] أخذ نسخة احتياطية JSON من الوظائف.
- [ ] الحصول على الموافقة الصريحة قبل الدمج إلى `main`.
