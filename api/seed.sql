-- SOMOOD Job Manager — Initial Migration of Existing 13 Website Jobs
-- Uses INSERT IGNORE on unique `slug` so running it multiple times NEVER duplicates or overwrites edited jobs!

SET NAMES utf8mb4;

INSERT IGNORE INTO `jobs` (
    `slug`, `title_ar`, `title_en`, `description_ar`, `description_en`,
    `employment_type`, `market_index`, `sector_id`, `image_url`,
    `status`, `is_featured`, `featured_order`, `is_urgent`,
    `published_at`, `aliases_json`
) VALUES
(
    'live-engineers',
    'مهندسون – جميع التخصصات',
    'Engineers – all disciplines',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 0, 'assets/job-specialty-0.webp',
    'published', 1, 1, 0,
    '2026-12-20',
    '["مهندس","مهندسين","هندسة","مهندس مدني","مهندس معماري","مهندس كهرباء","مهندس ميكانيكا","مهندس مساحة","مهندس طرق","مهندس انشاءات","مهندس كيميائي","مهندس صناعي","مهندس انتاج","مهندس اتصالات","engineer","civil engineer","architect","electrical engineer","mechanical engineer","survey engineer","roads engineer","chemical engineer","industrial engineer","production engineer","telecommunications engineer"]'
),
(
    'live-site-workers',
    'عمال مواقع',
    'Site workers',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/job-specialty-1.webp',
    'published', 1, 2, 0,
    '2026-12-20',
    '["عامل موقع","عمال موقع","عامل مواقع","عامل بناء","عامل معماري","عمال بناء","عمالة","عمالة مواقع","construction labor","site worker","laborer","labourer","general worker"]'
),
(
    'live-steel-fixers',
    'حدادون',
    'Steel fixers',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/job-specialty-2.webp',
    'published', 1, 3, 0,
    '2026-12-20',
    '["حداد","حداد مسلح","حدادين","حديد تسليح","حدادة","steel fixer","rebar worker","steel fixing"]'
),
(
    'live-carpenters',
    'نجارون',
    'Carpenters',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/job-specialty-3.webp',
    'published', 1, 4, 0,
    '2026-12-20',
    '["نجار","نجار مسلح","نجارين","نجارة","نجارة مسلحة","carpenter","formwork carpenter","formwork"]'
),
(
    'live-cleaners',
    'عمال نظافة',
    'Cleaning workers',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 13, 'assets/job-specialty-4.webp',
    'published', 1, 5, 0,
    '2026-12-20',
    '["عامل نظافة","عامل نظافه","عمال نظافه","نظافة","نظافه","كلينر","cleaner","cleaning","housekeeping"]'
),
(
    'live-accountants',
    'محاسبون',
    'Accountants',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 9, 'assets/job-specialty-5.webp',
    'published', 1, 6, 0,
    '2026-12-20',
    '["محاسب","محاسبين","محاسبة","محاسب مالي","محاسب تكاليف","accountant","accounting","financial accountant","cost accountant"]'
),
(
    'live-sales-reps',
    'مندوبو مبيعات',
    'Sales representatives',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 14, 'assets/job-specialty-6.webp',
    'published', 1, 7, 0,
    '2026-12-20',
    '["مندوب مبيعات","مناديب مبيعات","مندوب بيع","مبيعات","مندوب","sales rep","sales representative","salesman","sales"]'
),
(
    'live-kitchen-techs',
    'فنيو مطابخ',
    'Kitchen technicians',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 6, 'assets/job-specialty-7.webp',
    'published', 1, 8, 0,
    '2026-12-20',
    '["فني مطبخ","فنى مطبخ","فني مطابخ","فنى مطابخ","فني إعاشة","فني اعاشة","فني مطعم","مطابخ","مطبخ","kitchen technician","kitchen staff","catering technician"]'
),
(
    'live-site-techs',
    'فنيو مواقع',
    'Site technicians',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 4, 'assets/sector-4.webp',
    'published', 0, 9, 0,
    '2026-12-20',
    '["فني موقع","فنى موقع","فني مواقع","فنى مواقع","فني صيانة","فني","فنيين","فنيون","فني كهرباء مواقع","فني ميكانيكا مواقع","site technician","technical worker","maintenance technician"]'
),
(
    'live-masons',
    'صنايعية بناء',
    'Masons',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/sector-1.webp',
    'published', 0, 10, 0,
    '2026-12-20',
    '["صنايعي بناء","صنايعى بناء","صنايعية بناء","بناء","بنّاء","عامل بناء","بنا","مباني","عامل مباني","mason","bricklayer","builder"]'
),
(
    'live-plumbers',
    'سباكون',
    'Plumbers',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 4, 'assets/sector-4.webp',
    'published', 0, 11, 0,
    '2026-12-20',
    '["سباك","سباكين","سباكة","فني سباكة","plumber","plumbing"]'
),
(
    'live-painters',
    'نقاشون',
    'Painters',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/sector-1.webp',
    'published', 0, 12, 0,
    '2026-12-20',
    '["نقاش","نقاشين","نقاشة","دهان","دهانات","فني دهانات","painter","painting","decorator"]'
),
(
    'live-gypsum-board',
    'فنيو جبس بورد',
    'Gypsum board technicians',
    'التخصص مطلوب للتوظيف داخل مصر وخارجها حسب فرص العمل المتاحة. تُحدد الدولة وجهة العمل والراتب والشروط أثناء التواصل مع فريق صمود.',
    'This occupation is requested for recruitment in Egypt and overseas, subject to available opportunities. The destination, employer, salary and requirements are confirmed by the SOMOOD team.',
    'both', NULL, 1, 'assets/sector-1.webp',
    'published', 0, 13, 0,
    '2026-12-20',
    '["جبس بورد","جيس بورد","جبس","فني جبس بورد","فني جبس","جبسوم بورد","gypsum board","drywall","plasterboard"]'
);

-- Record one-time seed migration (if schema_migrations table exists)
INSERT IGNORE INTO `schema_migrations` (`migration_name`) VALUES ('002_seed_initial_13_jobs');
