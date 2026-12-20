<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Jobs CRUD, Search, Stats & Formatting Service
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

const SOMOOD_VALID_STATUSES = ['draft', 'published', 'hidden', 'closed', 'archived'];
const SOMOOD_VALID_TYPES = ['local', 'international', 'both'];
const SOMOOD_VALID_BENEFIT_STATES = ['unspecified', 'yes', 'no'];

function somood_clean_text(mixed $value, int $maxLen = 255): ?string
{
    if ($value === null) {
        return null;
    }
    $s = trim(str_replace("\0", '', (string)$value));
    if ($s === '') {
        return null;
    }
    return mb_substr($s, 0, $maxLen);
}

function somood_clean_date(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }
    $s = trim((string)$value);
    if ($s === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    if (!checkdate($m, $d, $y)) {
        return null;
    }
    return $s;
}

function somood_clean_datetime(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }
    $s = trim((string)$value);
    if ($s === '') {
        return null;
    }
    $s = str_replace('T', ' ', $s);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) {
        $s .= ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        $s .= ' 09:00:00';
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $s, $m)) {
        return null;
    }
    if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[4] > 23 || (int)$m[5] > 59 || (int)$m[6] > 59) {
        return null;
    }
    return $s;
}

function somood_generate_slug(string $titleEn, string $titleAr, ?int $excludeId = null): string
{
    $base = strtolower(trim($titleEn));
    $base = preg_replace('/[^a-z0-9]+/', '-', $base) ?? '';
    $base = trim($base, '-');
    if ($base === '' || strlen($base) < 3) {
        $base = 'job-' . bin2hex(random_bytes(3));
    }
    $base = substr($base, 0, 80);

    $pdo = somood_db();
    $candidate = $base;
    $suffix = 2;

    while (true) {
        if ($excludeId !== null) {
            $stmt = $pdo->prepare('SELECT id FROM jobs WHERE slug = :slug AND id <> :id LIMIT 1');
            $stmt->execute([':slug' => $candidate, ':id' => $excludeId]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM jobs WHERE slug = :slug LIMIT 1');
            $stmt->execute([':slug' => $candidate]);
        }
        if (!$stmt->fetch()) {
            return $candidate;
        }
        $candidate = $base . '-' . $suffix;
        $suffix++;
        if ($suffix > 999) {
            return $base . '-' . bin2hex(random_bytes(3));
        }
    }
}

function somood_decode_aliases(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }
    $arr = json_decode($json, true);
    if (!is_array($arr)) {
        return [];
    }
    $out = [];
    foreach ($arr as $item) {
        $t = trim((string)$item);
        if ($t !== '') {
            $out[] = mb_substr($t, 0, 80);
        }
    }
    return array_values(array_unique($out));
}

function somood_encode_aliases(mixed $value): ?string
{
    $list = [];
    if (is_array($value)) {
        $list = $value;
    } elseif (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            $list = $decoded;
        } else {
            $list = preg_split('/[,،\n]+/u', $trimmed) ?: [];
        }
    }
    $clean = [];
    foreach ($list as $item) {
        $t = trim((string)$item);
        if ($t !== '') {
            $clean[] = mb_substr($t, 0, 80);
        }
    }
    $clean = array_values(array_unique(array_slice($clean, 0, 60)));
    if (empty($clean)) {
        return null;
    }
    return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function somood_format_job(array $row, bool $isAdmin = false): array
{
    $hideEmployer = ((int)($row['hide_employer'] ?? 0)) === 1;
    $employerName = $row['employer_name'] ?? null;

    $job = [
        'id' => (int)$row['id'],
        'slug' => (string)$row['slug'],
        'titleAr' => (string)$row['title_ar'],
        'titleEn' => (string)$row['title_en'],
        'descriptionAr' => $row['description_ar'] ?? null,
        'descriptionEn' => $row['description_en'] ?? null,
        'employmentType' => (string)$row['employment_type'],
        'marketIndex' => $row['market_index'] !== null ? (int)$row['market_index'] : null,
        'countryAr' => $row['country_ar'] ?? null,
        'countryEn' => $row['country_en'] ?? null,
        'cityAr' => $row['city_ar'] ?? null,
        'cityEn' => $row['city_en'] ?? null,
        'sectorId' => (int)$row['sector_id'],
        'specialtyAr' => $row['specialty_ar'] ?? null,
        'specialtyEn' => $row['specialty_en'] ?? null,
        'hideEmployer' => $hideEmployer,
        // CRITICAL: Never expose employer name publicly when hide_employer is enabled!
        'employerName' => ($isAdmin || !$hideEmployer) ? ($employerName ?: null) : null,
        'headcount' => $row['headcount'] !== null ? (int)$row['headcount'] : null,
        'salaryText' => $row['salary_text'] ?? null,
        'currency' => $row['currency'] ?? null,
        'experienceYears' => $row['experience_years'] ?? null,
        'qualificationAr' => $row['qualification_ar'] ?? null,
        'qualificationEn' => $row['qualification_en'] ?? null,
        'requirementsAr' => $row['requirements_ar'] ?? null,
        'requirementsEn' => $row['requirements_en'] ?? null,
        'housingStatus' => (string)($row['housing_status'] ?? 'unspecified'),
        'mealsStatus' => (string)($row['meals_status'] ?? 'unspecified'),
        'transportStatus' => (string)($row['transport_status'] ?? 'unspecified'),
        'extraBenefitsAr' => $row['extra_benefits_ar'] ?? null,
        'extraBenefitsEn' => $row['extra_benefits_en'] ?? null,
        'interviewDate' => $row['interview_date'] ?? null,
        'interviewLocationAr' => $row['interview_location_ar'] ?? null,
        'interviewLocationEn' => $row['interview_location_en'] ?? null,
        'publishedAt' => $row['published_at'] ?? null,
        'expiresAt' => $row['expires_at'] ?? null,
        'imageUrl' => somood_validate_image_url($row['image_url'] ?? null),
        'status' => (string)$row['status'],
        'isFeatured' => ((int)($row['is_featured'] ?? 0)) === 1,
        'featuredOrder' => (int)($row['featured_order'] ?? 0),
        'isUrgent' => ((int)($row['is_urgent'] ?? 0)) === 1,
        'aliases' => somood_decode_aliases($row['aliases_json'] ?? null),
        'updatedAt' => $row['updated_at'] ?? null,
    ];

    if ($isAdmin) {
        $job['createdAt'] = $row['created_at'] ?? null;
    }

    return $job;
}

function somood_validate_job_payload(array $data, bool $isCreate = true, ?int $existingId = null): array
{
    $errors = [];

    $titleAr = somood_clean_text($data['titleAr'] ?? $data['title_ar'] ?? null, 200);
    $titleEn = somood_clean_text($data['titleEn'] ?? $data['title_en'] ?? null, 200);
    if ($titleAr === null) {
        $errors['titleAr'] = 'المسمى الوظيفي بالعربية مطلوب.';
    }
    if ($titleEn === null) {
        $errors['titleEn'] = 'المسمى الوظيفي بالإنجليزية مطلوب.';
    }

    $employmentType = (string)($data['employmentType'] ?? $data['employment_type'] ?? 'both');
    if (!in_array($employmentType, SOMOOD_VALID_TYPES, true)) {
        $errors['employmentType'] = 'نوع التوظيف غير صالح.';
    }

    $sectorId = filter_var($data['sectorId'] ?? $data['sector_id'] ?? 0, FILTER_VALIDATE_INT);
    if ($sectorId === false || $sectorId < 0 || $sectorId > 14) {
        $errors['sectorId'] = 'القطاع غير صالح.';
        $sectorId = 0;
    }

    $rawMarket = $data['marketIndex'] ?? $data['market_index'] ?? null;
    $marketIndex = null;
    if ($rawMarket !== null && $rawMarket !== '') {
        $mi = filter_var($rawMarket, FILTER_VALIDATE_INT);
        if ($mi === false || $mi < 0 || $mi > 7) {
            $errors['marketIndex'] = 'سوق التوظيف غير صالح.';
        } else {
            $marketIndex = $mi;
        }
    }

    $status = (string)($data['status'] ?? 'draft');
    if (!in_array($status, SOMOOD_VALID_STATUSES, true)) {
        $errors['status'] = 'حالة الوظيفة غير صالحة.';
        $status = 'draft';
    }

    $rawHeadcount = $data['headcount'] ?? null;
    $headcount = null;
    if ($rawHeadcount !== null && $rawHeadcount !== '') {
        $hc = filter_var($rawHeadcount, FILTER_VALIDATE_INT);
        if ($hc === false || $hc < 1 || $hc > 100000) {
            $errors['headcount'] = 'عدد العمالة المطلوبة يجب أن يكون رقمًا صحيحًا موجبًا.';
        } else {
            $headcount = $hc;
        }
    }

    $housingStatus = (string)($data['housingStatus'] ?? $data['housing_status'] ?? 'unspecified');
    $mealsStatus = (string)($data['mealsStatus'] ?? $data['meals_status'] ?? 'unspecified');
    $transportStatus = (string)($data['transportStatus'] ?? $data['transport_status'] ?? 'unspecified');
    if (!in_array($housingStatus, SOMOOD_VALID_BENEFIT_STATES, true)) $housingStatus = 'unspecified';
    if (!in_array($mealsStatus, SOMOOD_VALID_BENEFIT_STATES, true)) $mealsStatus = 'unspecified';
    if (!in_array($transportStatus, SOMOOD_VALID_BENEFIT_STATES, true)) $transportStatus = 'unspecified';

    $publishedAt = somood_clean_date($data['publishedAt'] ?? $data['published_at'] ?? null);
    $expiresAt = somood_clean_date($data['expiresAt'] ?? $data['expires_at'] ?? null);
    if ($publishedAt === null && $status === 'published' && $isCreate) {
        $publishedAt = date('Y-m-d');
    }
    if ($publishedAt !== null && $expiresAt !== null && $expiresAt < $publishedAt) {
        $errors['expiresAt'] = 'تاريخ انتهاء الإعلان يجب أن يكون بعد تاريخ النشر أو مساويًا له.';
    }

    $rawImage = somood_clean_text($data['imageUrl'] ?? $data['image_url'] ?? null, 255);
    $imageUrl = null;
    if ($rawImage !== null) {
        $imageUrl = somood_validate_image_url($rawImage);
        if ($imageUrl === null) {
            $errors['imageUrl'] = 'رابط صورة الوظيفة غير صالح.';
        }
    }

    $currency = somood_clean_text($data['currency'] ?? null, 20);
    if ($currency !== null) {
        $currency = strtoupper($currency);
        if (!in_array($currency, somood_currencies(), true)) {
            $errors['currency'] = 'العملة المحددة غير مدعومة.';
        }
    }

    if (!empty($errors)) {
        somood_json_error('يرجى مراجعة البيانات المدخلة.', 422, 'VALIDATION_ERROR', ['fields' => $errors]);
    }

    $rawFeaturedOrder = $data['featuredOrder'] ?? $data['featured_order'] ?? 0;
    $featuredOrder = filter_var($rawFeaturedOrder, FILTER_VALIDATE_INT);
    if ($featuredOrder === false) {
        $featuredOrder = 0;
    }

    $rawSlug = somood_clean_text($data['slug'] ?? null, 100);
    if ($rawSlug !== null) {
        $cleanSlug = strtolower(trim(preg_replace('/[^a-zA-Z0-9-]+/', '-', $rawSlug) ?? '', '-'));
        $slug = $cleanSlug !== '' ? substr($cleanSlug, 0, 100) : somood_generate_slug((string)$titleEn, (string)$titleAr, $existingId);
    } else {
        $slug = somood_generate_slug((string)$titleEn, (string)$titleAr, $existingId);
    }

    return [
        'slug' => $slug,
        'title_ar' => $titleAr,
        'title_en' => $titleEn,
        'description_ar' => somood_clean_text($data['descriptionAr'] ?? $data['description_ar'] ?? null, 8000),
        'description_en' => somood_clean_text($data['descriptionEn'] ?? $data['description_en'] ?? null, 8000),
        'employment_type' => $employmentType,
        'market_index' => $marketIndex,
        'country_ar' => somood_clean_text($data['countryAr'] ?? $data['country_ar'] ?? null, 120),
        'country_en' => somood_clean_text($data['countryEn'] ?? $data['country_en'] ?? null, 120),
        'city_ar' => somood_clean_text($data['cityAr'] ?? $data['city_ar'] ?? null, 120),
        'city_en' => somood_clean_text($data['cityEn'] ?? $data['city_en'] ?? null, 120),
        'sector_id' => $sectorId,
        'specialty_ar' => somood_clean_text($data['specialtyAr'] ?? $data['specialty_ar'] ?? null, 150),
        'specialty_en' => somood_clean_text($data['specialtyEn'] ?? $data['specialty_en'] ?? null, 150),
        'employer_name' => somood_clean_text($data['employerName'] ?? $data['employer_name'] ?? null, 200),
        'hide_employer' => !empty($data['hideEmployer'] ?? $data['hide_employer'] ?? false) ? 1 : 0,
        'headcount' => $headcount,
        'salary_text' => somood_clean_text($data['salaryText'] ?? $data['salary_text'] ?? null, 150),
        'currency' => $currency,
        'experience_years' => somood_clean_text($data['experienceYears'] ?? $data['experience_years'] ?? null, 100),
        'qualification_ar' => somood_clean_text($data['qualificationAr'] ?? $data['qualification_ar'] ?? null, 255),
        'qualification_en' => somood_clean_text($data['qualificationEn'] ?? $data['qualification_en'] ?? null, 255),
        'requirements_ar' => somood_clean_text($data['requirementsAr'] ?? $data['requirements_ar'] ?? null, 6000),
        'requirements_en' => somood_clean_text($data['requirementsEn'] ?? $data['requirements_en'] ?? null, 6000),
        'housing_status' => $housingStatus,
        'meals_status' => $mealsStatus,
        'transport_status' => $transportStatus,
        'extra_benefits_ar' => somood_clean_text($data['extraBenefitsAr'] ?? $data['extra_benefits_ar'] ?? null, 4000),
        'extra_benefits_en' => somood_clean_text($data['extraBenefitsEn'] ?? $data['extra_benefits_en'] ?? null, 4000),
        'interview_date' => somood_clean_datetime($data['interviewDate'] ?? $data['interview_date'] ?? null),
        'interview_location_ar' => somood_clean_text($data['interviewLocationAr'] ?? $data['interview_location_ar'] ?? null, 255),
        'interview_location_en' => somood_clean_text($data['interviewLocationEn'] ?? $data['interview_location_en'] ?? null, 255),
        'published_at' => $publishedAt,
        'expires_at' => $expiresAt,
        'image_url' => $imageUrl,
        'status' => $status,
        'is_featured' => !empty($data['isFeatured'] ?? $data['is_featured'] ?? false) ? 1 : 0,
        'featured_order' => max(0, min(9999, (int)$featuredOrder)),
        'is_urgent' => !empty($data['isUrgent'] ?? $data['is_urgent'] ?? false) ? 1 : 0,
        'aliases_json' => somood_encode_aliases($data['aliases'] ?? $data['aliases_json'] ?? null),
    ];
}

function somood_cleanup_unused_upload(?string $imageUrl, int $excludeId): void
{
    if ($imageUrl === null) {
        return;
    }
    $filename = null;
    if (preg_match('#^(?:api/media|uploads/jobs)/(job_[a-f0-9]{16,40}\.(?:jpg|jpeg|png|webp))$#i', $imageUrl, $m)) {
        $filename = $m[1];
    }
    if ($filename === null) {
        return;
    }

    $pdo = somood_db();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM jobs WHERE (image_url = :url OR image_url LIKE :likeFn) AND id <> :id');
    $stmt->execute([
        ':url' => $imageUrl,
        ':likeFn' => '%/' . $filename,
        ':id' => $excludeId,
    ]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $fullPath = somood_uploads_dir() . DIRECTORY_SEPARATOR . $filename;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function somood_build_filter_sql(array $query, bool $isAdmin): array
{
    $where = [];
    $params = [];

    if (!$isAdmin) {
        $where[] = "status = 'published'";
        $where[] = '(expires_at IS NULL OR expires_at >= CURDATE())';
    } else {
        $status = trim((string)($query['status'] ?? ''));
        if ($status !== '' && in_array($status, SOMOOD_VALID_STATUSES, true)) {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
    }

    $type = trim((string)($query['type'] ?? ''));
    if ($type === 'local') {
        $where[] = "(employment_type IN ('local', 'both') OR market_index = 0)";
    } elseif ($type === 'international') {
        $where[] = "(employment_type IN ('international', 'both') OR (market_index IS NOT NULL AND market_index > 0))";
    } elseif ($type === 'both') {
        $where[] = "employment_type = 'both'";
    }

    $sector = $query['sector'] ?? '';
    if ($sector !== '' && ctype_digit((string)$sector)) {
        $secId = (int)$sector;
        if ($secId >= 0 && $secId <= 14) {
            $where[] = 'sector_id = :sector';
            $params[':sector'] = $secId;
        }
    }

    $market = trim((string)($query['m'] ?? $query['market'] ?? ''));
    if ($market === 'abroad') {
        $where[] = "(employment_type IN ('international', 'both') OR (market_index IS NOT NULL AND market_index > 0))";
    } elseif ($market !== '' && ctype_digit($market)) {
        $mId = (int)$market;
        if ($mId === 0) {
            $where[] = "(employment_type IN ('local', 'both') OR market_index = 0)";
        } elseif ($mId >= 1 && $mId <= 7) {
            $where[] = "(market_index = :market OR employment_type = 'both')";
            $params[':market'] = $mId;
        }
    }

    if (isset($query['featured']) && ($query['featured'] === '1' || $query['featured'] === 'true')) {
        $where[] = 'is_featured = 1';
    }
    if (isset($query['urgent']) && ($query['urgent'] === '1' || $query['urgent'] === 'true')) {
        $where[] = 'is_urgent = 1';
    }

    $q = trim((string)($query['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(title_ar LIKE :q1 OR title_en LIKE :q2 OR description_ar LIKE :q3 OR description_en LIKE :q4 OR specialty_ar LIKE :q5 OR specialty_en LIKE :q6 OR country_ar LIKE :q7 OR country_en LIKE :q8 OR city_ar LIKE :q9 OR city_en LIKE :q10 OR aliases_json LIKE :q11' . ($isAdmin ? ' OR employer_name LIKE :q12' : '') . ')';
        for ($i = 1; $i <= ($isAdmin ? 12 : 11); $i++) {
            $params[':q' . $i] = $like;
        }
    }

    $sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    return [$sql, $params];
}

function somood_handle_public_meta(): never
{
    somood_auto_expire_jobs();
    $pdo = somood_db();
    $rows = $pdo->query(
        "SELECT title_ar, title_en, sector_id, market_index, employment_type, aliases_json
         FROM jobs
         WHERE status = 'published' AND (expires_at IS NULL OR expires_at >= CURDATE())"
    )->fetchAll();

    $marketCounts = array_fill(0, 8, 0);
    $sectorCounts = array_fill(0, 15, 0);
    $titlesAr = [];
    $titlesEn = [];

    foreach ($rows as $r) {
        $sec = (int)$r['sector_id'];
        if (isset($sectorCounts[$sec])) {
            $sectorCounts[$sec]++;
        }
        $type = (string)$r['employment_type'];
        $mi = $r['market_index'] !== null ? (int)$r['market_index'] : null;
        for ($i = 0; $i < 8; $i++) {
            if ($i === 0) {
                if ($type === 'local' || $type === 'both' || $mi === 0) {
                    $marketCounts[$i]++;
                }
            } elseif ($mi === $i || $type === 'both') {
                $marketCounts[$i]++;
            }
        }
        $titlesAr[(string)$r['title_ar']] = true;
        $titlesEn[(string)$r['title_en']] = true;
        foreach (somood_decode_aliases($r['aliases_json'] ?? null) as $al) {
            if (preg_match('/[\x{0600}-\x{06ff}]/u', $al)) {
                $titlesAr[$al] = true;
            } else {
                $titlesEn[$al] = true;
            }
        }
    }

    somood_json([
        'ok' => true,
        'publishedCount' => count($rows),
        'marketCounts' => $marketCounts,
        'sectorCounts' => $sectorCounts,
        'searchTitles' => [
            'ar' => array_slice(array_keys($titlesAr), 0, 200),
            'en' => array_slice(array_keys($titlesEn), 0, 200),
        ],
        'sectors' => somood_sectors(),
        'markets' => somood_markets(),
        'currencies' => somood_currencies(),
        'whatsappNumbers' => somood_whatsapp_numbers(),
        'zipSupported' => class_exists('ZipArchive'),
    ]);
}

function somood_parse_pagination(array $query, int $defaultLimit = 12, int $maxLimit = 100): array
{
    $page = isset($query['page']) && ctype_digit((string)$query['page']) ? max(1, (int)$query['page']) : 1;
    $limit = isset($query['limit']) && ctype_digit((string)$query['limit'])
        ? max(1, min($maxLimit, (int)$query['limit']))
        : $defaultLimit;
    $offset = ($page - 1) * $limit;
    return [$page, $limit, $offset];
}

function somood_handle_public_list_jobs(): never
{
    somood_auto_expire_jobs();
    $pdo = somood_db();
    [$whereSql, $params] = somood_build_filter_sql($_GET, false);
    [$page, $limit, $offset] = somood_parse_pagination($_GET, 12, 100);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM jobs {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $sql = "SELECT * FROM jobs {$whereSql}
            ORDER BY is_featured DESC, featured_order ASC, is_urgent DESC, COALESCE(published_at, DATE(created_at)) DESC, id DESC
            LIMIT {$limit} OFFSET {$offset}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $jobs = array_map(fn(array $r) => somood_format_job($r, false), $rows);

    somood_json([
        'ok' => true,
        'total' => $total,
        'jobs' => $jobs,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => $totalPages,
        ],
    ]);
}

function somood_handle_public_get_job(string $slugOrId): never
{
    somood_auto_expire_jobs();
    $pdo = somood_db();

    if (ctype_digit($slugOrId)) {
        $stmt = $pdo->prepare("SELECT * FROM jobs WHERE id = :id AND status = 'published' AND (expires_at IS NULL OR expires_at >= CURDATE()) LIMIT 1");
        $stmt->execute([':id' => (int)$slugOrId]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM jobs WHERE slug = :slug AND status = 'published' AND (expires_at IS NULL OR expires_at >= CURDATE()) LIMIT 1");
        $stmt->execute([':slug' => $slugOrId]);
    }

    $row = $stmt->fetch();
    if (!$row) {
        somood_json_error('الوظيفة غير متاحة حاليًا.', 404, 'JOB_NOT_FOUND');
    }

    somood_json([
        'ok' => true,
        'job' => somood_format_job($row, false),
    ]);
}

function somood_handle_admin_stats(): never
{
    somood_require_admin();
    somood_auto_expire_jobs();
    $pdo = somood_db();

    $row = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published,
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft,
            SUM(CASE WHEN status = 'hidden' THEN 1 ELSE 0 END) AS hidden,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed,
            SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) AS archived,
            SUM(CASE WHEN status = 'published' AND is_urgent = 1 THEN 1 ELSE 0 END) AS urgent,
            SUM(CASE WHEN status = 'published' AND is_featured = 1 THEN 1 ELSE 0 END) AS featured
         FROM jobs"
    )->fetch();

    $expiringSoon = (int)$pdo->query(
        "SELECT COUNT(*) FROM jobs
         WHERE status = 'published'
           AND expires_at IS NOT NULL
           AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
    )->fetchColumn();

    somood_json([
        'ok' => true,
        'stats' => [
            'total' => (int)($row['total'] ?? 0),
            'published' => (int)($row['published'] ?? 0),
            'draft' => (int)($row['draft'] ?? 0),
            'hidden' => (int)($row['hidden'] ?? 0),
            'closed' => (int)($row['closed'] ?? 0),
            'archived' => (int)($row['archived'] ?? 0),
            'urgent' => (int)($row['urgent'] ?? 0),
            'featured' => (int)($row['featured'] ?? 0),
            'expiringSoon' => $expiringSoon,
        ],
    ]);
}

function somood_handle_admin_list_jobs(): never
{
    somood_require_admin();
    somood_auto_expire_jobs();
    $pdo = somood_db();

    [$whereSql, $params] = somood_build_filter_sql($_GET, true);
    [$page, $limit, $offset] = somood_parse_pagination($_GET, 20, 100);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM jobs {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM jobs {$whereSql}
         ORDER BY updated_at DESC, id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $jobs = array_map(fn(array $r) => somood_format_job($r, true), $rows);

    somood_json([
        'ok' => true,
        'total' => $total,
        'jobs' => $jobs,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => $totalPages,
        ],
    ]);
}

function somood_handle_admin_get_job(int $id): never
{
    somood_require_admin();
    somood_auto_expire_jobs();
    $pdo = somood_db();
    $stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }
    somood_json([
        'ok' => true,
        'job' => somood_format_job($row, true),
    ]);
}

function somood_handle_admin_create_job(): never
{
    $admin = somood_require_admin();
    somood_require_csrf();
    $body = somood_read_json_body();
    $data = somood_validate_job_payload($body, true, null);

    $pdo = somood_db();
    // Ensure slug uniqueness
    $check = $pdo->prepare('SELECT id FROM jobs WHERE slug = :s LIMIT 1');
    $check->execute([':s' => $data['slug']]);
    if ($check->fetch()) {
        $data['slug'] = somood_generate_slug((string)$data['title_en'], (string)$data['title_ar'], null);
    }

    $data['created_by'] = $admin['id'];
    $cols = array_keys($data);
    $placeholders = array_map(fn(string $c) => ':' . $c, $cols);
    $sql = 'INSERT INTO jobs (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
    $stmt = $pdo->prepare($sql);
    $params = [];
    foreach ($data as $k => $v) {
        $params[':' . $k] = $v;
    }
    $stmt->execute($params);
    $id = (int)$pdo->lastInsertId();

    $fetch = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $fetch->execute([':id' => $id]);
    $row = $fetch->fetch();

    somood_audit('create_job', $id, 'Created job: ' . $data['title_ar']);

    somood_json([
        'ok' => true,
        'message' => 'تم إضافة الوظيفة بنجاح.',
        'job' => somood_format_job($row, true),
    ], 201);
}

function somood_handle_admin_update_job(int $id): never
{
    somood_require_admin();
    somood_require_csrf();
    $pdo = somood_db();

    $existingStmt = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $existingStmt->execute([':id' => $id]);
    $existing = $existingStmt->fetch();
    if (!$existing) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }

    $body = somood_read_json_body();
    // Preserve existing slug unless explicitly changed
    if (!isset($body['slug']) || trim((string)$body['slug']) === '') {
        $body['slug'] = $existing['slug'];
    }
    $data = somood_validate_job_payload($body, false, $id);

    // Guarantee slug uniqueness against other rows
    $check = $pdo->prepare('SELECT id FROM jobs WHERE slug = :s AND id <> :id LIMIT 1');
    $check->execute([':s' => $data['slug'], ':id' => $id]);
    if ($check->fetch()) {
        $data['slug'] = somood_generate_slug((string)$data['title_en'], (string)$data['title_ar'], $id);
    }

    $sets = [];
    $params = [':id' => $id];
    foreach ($data as $k => $v) {
        $sets[] = "`{$k}` = :{$k}";
        $params[':' . $k] = $v;
    }
    $sql = 'UPDATE jobs SET ' . implode(', ', $sets) . ' WHERE id = :id';
    $upd = $pdo->prepare($sql);
    $upd->execute($params);

    if (($existing['image_url'] ?? null) !== $data['image_url']) {
        somood_cleanup_unused_upload($existing['image_url'] ?? null, $id);
    }

    $fetch = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $fetch->execute([':id' => $id]);
    $row = $fetch->fetch();

    somood_audit('update_job', $id, 'Updated job: ' . $data['title_ar']);

    somood_json([
        'ok' => true,
        'message' => 'تم تحديث بيانات الوظيفة بنجاح.',
        'job' => somood_format_job($row, true),
    ]);
}

function somood_handle_admin_delete_job(int $id): never
{
    somood_require_admin();
    somood_require_csrf();
    $pdo = somood_db();

    $stmt = $pdo->prepare('SELECT id, title_ar, image_url FROM jobs WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }

    $del = $pdo->prepare('DELETE FROM jobs WHERE id = :id');
    $del->execute([':id' => $id]);

    somood_cleanup_unused_upload($existing['image_url'] ?? null, $id);
    somood_audit('delete_job', $id, 'Deleted job: ' . $existing['title_ar']);

    somood_json([
        'ok' => true,
        'message' => 'تم حذف الوظيفة نهائيًا.',
    ]);
}

function somood_handle_admin_duplicate_job(int $id): never
{
    $admin = somood_require_admin();
    somood_require_csrf();
    $pdo = somood_db();

    $stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $src = $stmt->fetch();
    if (!$src) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }

    unset($src['id'], $src['created_at'], $src['updated_at']);
    $src['title_ar'] = mb_substr((string)$src['title_ar'] . ' (نسخة)', 0, 200);
    $src['title_en'] = mb_substr((string)$src['title_en'] . ' (Copy)', 0, 200);
    $src['slug'] = somood_generate_slug((string)$src['title_en'], (string)$src['title_ar'], null);
    $src['status'] = 'draft';
    $src['is_featured'] = 0;
    $src['is_urgent'] = 0;
    $src['published_at'] = null;
    $src['created_by'] = $admin['id'];

    $cols = array_keys($src);
    $placeholders = array_map(fn(string $c) => ':' . $c, $cols);
    $sql = 'INSERT INTO jobs (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
    $ins = $pdo->prepare($sql);
    $params = [];
    foreach ($src as $k => $v) {
        $params[':' . $k] = $v;
    }
    $ins->execute($params);
    $newId = (int)$pdo->lastInsertId();

    $fetch = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $fetch->execute([':id' => $newId]);
    $row = $fetch->fetch();

    somood_audit('duplicate_job', $newId, 'Duplicated from job #' . $id);

    somood_json([
        'ok' => true,
        'message' => 'تم إنشاء نسخة من الوظيفة كمسودة.',
        'job' => somood_format_job($row, true),
    ], 201);
}

function somood_handle_admin_patch_status(int $id): never
{
    somood_require_admin();
    somood_require_csrf();
    $body = somood_read_json_body();
    $status = (string)($body['status'] ?? '');
    if (!in_array($status, SOMOOD_VALID_STATUSES, true)) {
        somood_json_error('حالة الوظيفة غير صالحة.', 422, 'INVALID_STATUS');
    }

    $pdo = somood_db();
    $stmt = $pdo->prepare('SELECT id, title_ar, published_at, expires_at FROM jobs WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }

    $publishedAt = $existing['published_at'];
    if ($status === 'published' && empty($publishedAt)) {
        $publishedAt = date('Y-m-d');
    }
    // If re-publishing an expired job without extending its expiry date, clear past expiry or warn
    if ($status === 'published' && !empty($existing['expires_at']) && $existing['expires_at'] < date('Y-m-d')) {
        somood_json_error(
            'انتهى تاريخ صلاحية هذا الإعلان بالفعل. افتح تعديل الوظيفة وحدّث تاريخ الانتهاء قبل إعادة النشر.',
            422,
            'JOB_EXPIRED'
        );
    }

    $upd = $pdo->prepare('UPDATE jobs SET status = :status, published_at = :pub WHERE id = :id');
    $upd->execute([':status' => $status, ':pub' => $publishedAt, ':id' => $id]);

    $fetch = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $fetch->execute([':id' => $id]);
    $row = $fetch->fetch();

    somood_audit('status_job', $id, 'Status -> ' . $status . ' (' . $existing['title_ar'] . ')');

    somood_json([
        'ok' => true,
        'message' => 'تم تحديث حالة الوظيفة.',
        'job' => somood_format_job($row, true),
    ]);
}

function somood_handle_admin_patch_flags(int $id): never
{
    somood_require_admin();
    somood_require_csrf();
    $body = somood_read_json_body();
    $pdo = somood_db();

    $stmt = $pdo->prepare('SELECT id, title_ar, is_urgent, is_featured FROM jobs WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        somood_json_error('الوظيفة غير موجودة.', 404, 'JOB_NOT_FOUND');
    }

    $isUrgent = array_key_exists('isUrgent', $body) ? ($body['isUrgent'] ? 1 : 0) : (int)$existing['is_urgent'];
    $isFeatured = array_key_exists('isFeatured', $body) ? ($body['isFeatured'] ? 1 : 0) : (int)$existing['is_featured'];

    $upd = $pdo->prepare('UPDATE jobs SET is_urgent = :u, is_featured = :f WHERE id = :id');
    $upd->execute([':u' => $isUrgent, ':f' => $isFeatured, ':id' => $id]);

    $fetch = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
    $fetch->execute([':id' => $id]);
    $row = $fetch->fetch();

    somood_audit('flags_job', $id, sprintf('urgent=%d featured=%d', $isUrgent, $isFeatured));

    somood_json([
        'ok' => true,
        'message' => 'تم تحديث خصائص الوظيفة.',
        'job' => somood_format_job($row, true),
    ]);
}

function somood_handle_admin_audit(): never
{
    somood_require_admin();
    $pdo = somood_db();
    $rows = $pdo->query(
        'SELECT a.id, a.action, a.entity_id, a.summary, a.ip_address, a.created_at, u.username
         FROM audit_logs a
         LEFT JOIN admin_users u ON u.id = a.admin_user_id
         ORDER BY a.id DESC
         LIMIT 50'
    )->fetchAll();

    somood_json([
        'ok' => true,
        'logs' => $rows,
    ]);
}
