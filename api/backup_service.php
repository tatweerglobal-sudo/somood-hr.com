<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Full Backup & Restore Service
 * Supports ZIP archives containing BOTH `jobs.json` AND all uploaded image files,
 * plus backwards-compatible JSON-only restore.
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

function somood_extract_upload_filename(?string $imageUrl): ?string
{
    if ($imageUrl === null || trim($imageUrl) === '') {
        return null;
    }
    $u = trim($imageUrl);
    if (preg_match('#^(?:api/media|uploads/jobs)/(job_[a-f0-9]{16,40}\.(?:jpg|jpeg|png|webp))$#i', $u, $m)) {
        return $m[1];
    }
    return null;
}

function somood_handle_admin_backup(): never
{
    somood_require_admin();
    somood_auto_expire_jobs();
    $pdo = somood_db();

    $rows = $pdo->query('SELECT * FROM jobs ORDER BY id ASC')->fetchAll();
    $jobs = array_map(fn(array $r) => somood_format_job($r, true), $rows);

    $uploadDir = somood_uploads_dir();
    $includedImages = [];
    $imagePaths = [];
    foreach ($jobs as $job) {
        $fn = somood_extract_upload_filename($job['imageUrl'] ?? null);
        if ($fn === null || isset($imagePaths[$fn])) {
            continue;
        }
        $full = $uploadDir . DIRECTORY_SEPARATOR . $fn;
        if (is_file($full)) {
            $imagePaths[$fn] = $full;
            $includedImages[] = $fn;
        }
    }

    $manifest = [
        'app' => 'SOMOOD Job Manager',
        'version' => '2.0',
        'exportedAt' => gmdate('c'),
        'count' => count($jobs),
        'imageCount' => count($includedImages),
        'images' => $includedImages,
        'jobs' => $jobs,
    ];

    $format = strtolower((string)($_GET['format'] ?? 'zip'));
    if ($format !== 'json' && class_exists('ZipArchive')) {
        $tmpZip = tempnam(sys_get_temp_dir(), 'somood_bk_');
        if ($tmpZip === false) {
            somood_json_error('تعذر إنشاء ملف النسخة الاحتياطية المؤقت.', 500, 'BACKUP_TMP_FAILED');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpZip);
            somood_json_error('تعذر إنشاء أرشيف ZIP.', 500, 'BACKUP_ZIP_FAILED');
        }

        $zip->addFromString('jobs.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        foreach ($imagePaths as $fn => $full) {
            $zip->addFile($full, 'images/' . $fn);
        }
        $zip->close();

        somood_audit('export_backup', null, sprintf('Exported ZIP: %d jobs, %d images', count($jobs), count($includedImages)));

        $filename = 'somood-jobs-full-backup-' . date('Y-m-d-His') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string)filesize($tmpZip));
        header('X-Content-Type-Options: nosniff');
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    // Fallback JSON-only export (when explicitly requested or ZipArchive unavailable)
    somood_audit('export_backup', null, sprintf('Exported JSON: %d jobs', count($jobs)));
    $filename = 'somood-jobs-backup-' . date('Y-m-d-His') . '.json';
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function somood_restore_jobs_array(array $jobs, string $mode, int $adminId): array
{
    if (empty($jobs)) {
        somood_json_error('ملف النسخة الاحتياطية لا يحتوي على وظائف صالحة.', 422, 'INVALID_BACKUP');
    }
    if (count($jobs) > 1000) {
        somood_json_error('الحد الأقصى للاستعادة في العملية الواحدة هو 1000 وظيفة.', 422, 'BACKUP_TOO_LARGE');
    }

    $validated = [];
    foreach ($jobs as $idx => $item) {
        if (!is_array($item)) {
            somood_json_error('سجل غير صالح في النسخة الاحتياطية رقم ' . ($idx + 1), 422, 'INVALID_BACKUP_ITEM');
        }
        $validated[] = somood_validate_job_payload($item, true, null);
    }

    $pdo = somood_db();
    $pdo->beginTransaction();
    try {
        if ($mode === 'replace') {
            $pdo->exec('DELETE FROM jobs');
        }

        $restored = 0;
        $updated = 0;

        foreach ($validated as $data) {
            $check = $pdo->prepare('SELECT id FROM jobs WHERE slug = :slug LIMIT 1');
            $check->execute([':slug' => $data['slug']]);
            $existingId = $check->fetchColumn();

            if ($existingId && $mode === 'merge') {
                $sets = [];
                $params = [':id' => (int)$existingId];
                foreach ($data as $k => $v) {
                    $sets[] = "`{$k}` = :{$k}";
                    $params[':' . $k] = $v;
                }
                $upd = $pdo->prepare('UPDATE jobs SET ' . implode(', ', $sets) . ' WHERE id = :id');
                $upd->execute($params);
                $updated++;
            } else {
                $data['created_by'] = $adminId;
                if ($existingId) {
                    $data['slug'] = somood_generate_slug((string)$data['title_en'], (string)$data['title_ar'], null);
                }
                $cols = array_keys($data);
                $placeholders = array_map(fn(string $c) => ':' . $c, $cols);
                $ins = $pdo->prepare('INSERT INTO jobs (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')');
                $params = [];
                foreach ($data as $k => $v) {
                    $params[':' . $k] = $v;
                }
                $ins->execute($params);
                $restored++;
            }
        }

        $pdo->commit();
        return ['inserted' => $restored, 'updated' => $updated];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('SOMOOD Restore Error: ' . $e->getMessage());
        somood_json_error('فشلت عملية الاستعادة. لم يتم تعديل البيانات الحالية.', 500, 'RESTORE_FAILED');
    }
}

function somood_handle_admin_restore(): never
{
    $admin = somood_require_admin();
    somood_require_csrf();

    // Case A: Multipart ZIP upload (full jobs + images restore)
    if (isset($_FILES['backup']) && is_array($_FILES['backup'])) {
        $file = $_FILES['backup'];
        $mode = (string)($_POST['mode'] ?? 'merge');
        if (!in_array($mode, ['merge', 'replace'], true)) {
            somood_json_error('وضع الاستعادة غير صالح.', 422, 'INVALID_MODE');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            somood_json_error('حدث خطأ أثناء رفع ملف النسخة الاحتياطية.', 400, 'UPLOAD_ERROR');
        }
        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            somood_json_error('ملف النسخة الاحتياطية غير صالح.', 400, 'INVALID_UPLOAD');
        }
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === 'json') {
            $raw = file_get_contents($tmpPath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $jobs = is_array($decoded) ? (isset($decoded['jobs']) && is_array($decoded['jobs']) ? $decoded['jobs'] : $decoded) : [];
            $res = somood_restore_jobs_array($jobs, $mode, $admin['id']);
            somood_audit('restore_backup', null, sprintf('JSON mode=%s inserted=%d updated=%d', $mode, $res['inserted'], $res['updated']));
            somood_json([
                'ok' => true,
                'message' => sprintf('تمت الاستعادة بنجاح: إضافة %d وتحديث %d وظيفة.', $res['inserted'], $res['updated']),
                'inserted' => $res['inserted'],
                'updated' => $res['updated'],
                'imagesRestored' => 0,
            ]);
        }

        if ($ext !== 'zip') {
            somood_json_error('يُسمح بملفات النسخ الاحتياطي بصيغة ZIP أو JSON فقط.', 422, 'INVALID_BACKUP_FORMAT');
        }
        if (!class_exists('ZipArchive')) {
            somood_json_error('إضافة ZipArchive غير مفعلة على الخادم لاستعادة ملفات ZIP.', 500, 'ZIP_REQUIRED');
        }
        if ((int)($file['size'] ?? 0) > 64 * 1024 * 1024) {
            somood_json_error('حجم ملف النسخة الاحتياطية يتجاوز الحد المسموح (64 ميجابايت).', 422, 'BACKUP_TOO_LARGE');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            somood_json_error('تعذر فتح ملف ZIP. تأكد من سلامة الملف.', 422, 'INVALID_ZIP');
        }

        $jobsRaw = $zip->getFromName('jobs.json');
        if ($jobsRaw === false) {
            $zip->close();
            somood_json_error('ملف الأرشيف لا يحتوي على jobs.json.', 422, 'MISSING_JOBS_JSON');
        }
        $decoded = json_decode($jobsRaw, true);
        $jobs = is_array($decoded) && isset($decoded['jobs']) && is_array($decoded['jobs']) ? $decoded['jobs'] : [];
        if (empty($jobs)) {
            $zip->close();
            somood_json_error('ملف jobs.json داخل الأرشيف فارغ أو غير صالح.', 422, 'INVALID_JOBS_JSON');
        }

        // Validate & restore images safely (re-encode via GD — fail closed!)
        $uploadDir = somood_uploads_dir();
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0750, true)) {
            $zip->close();
            somood_json_error('تعذر تجهيز مجلد الصور للاستعادة.', 500, 'UPLOAD_DIR_ERROR');
        }
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $imagesRestored = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string)$zip->getNameIndex($i);
            if (!preg_match('#^images/(job_[a-f0-9]{16,40}\.(jpg|jpeg|png|webp))$#i', $entryName, $m)) {
                continue; // skip anything unexpected or unsafe (blocks path traversal!)
            }
            $stat = $zip->statIndex($i);
            if (!$stat || ($stat['size'] ?? 0) > 5 * 1024 * 1024 || ($stat['size'] ?? 0) <= 0) {
                continue;
            }
            $bytes = $zip->getFromIndex($i);
            if ($bytes === false) {
                continue;
            }
            $tmpImg = tempnam(sys_get_temp_dir(), 'somood_rst_');
            if ($tmpImg === false) {
                continue;
            }
            file_put_contents($tmpImg, $bytes);
            $mime = (string)$finfo->file($tmpImg);
            if (in_array($mime, $allowedMimes, true)) {
                $target = $uploadDir . DIRECTORY_SEPARATOR . $m[1];
                if (somood_reencode_image_to_file($tmpImg, $mime, $target)) {
                    $imagesRestored++;
                }
            }
            @unlink($tmpImg);
        }
        $zip->close();

        // Restore jobs transactionally
        $res = somood_restore_jobs_array($jobs, $mode, $admin['id']);
        somood_audit('restore_backup', null, sprintf('ZIP mode=%s inserted=%d updated=%d images=%d', $mode, $res['inserted'], $res['updated'], $imagesRestored));

        somood_json([
            'ok' => true,
            'message' => sprintf('تمت الاستعادة الكاملة بنجاح: إضافة %d وتحديث %d وظيفة، واستعادة %d صورة.', $res['inserted'], $res['updated'], $imagesRestored),
            'inserted' => $res['inserted'],
            'updated' => $res['updated'],
            'imagesRestored' => $imagesRestored,
        ]);
    }

    // Case B: Direct JSON body restore (backwards-compatible)
    $body = somood_read_json_body();
    $mode = (string)($body['mode'] ?? 'merge');
    if (!in_array($mode, ['merge', 'replace'], true)) {
        somood_json_error('وضع الاستعادة غير صالح.', 422, 'INVALID_MODE');
    }
    $jobs = $body['jobs'] ?? null;
    if (!is_array($jobs)) {
        somood_json_error('ملف النسخة الاحتياطية لا يحتوي على وظائف صالحة.', 422, 'INVALID_BACKUP');
    }
    $res = somood_restore_jobs_array($jobs, $mode, $admin['id']);
    somood_audit('restore_backup', null, sprintf('JSON mode=%s inserted=%d updated=%d', $mode, $res['inserted'], $res['updated']));

    somood_json([
        'ok' => true,
        'message' => sprintf('تمت الاستعادة بنجاح: إضافة %d وتحديث %d وظيفة.', $res['inserted'], $res['updated']),
        'inserted' => $res['inserted'],
        'updated' => $res['updated'],
        'imagesRestored' => 0,
    ]);
}
