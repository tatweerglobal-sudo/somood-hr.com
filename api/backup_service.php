<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — JSON Backup & Restore Service (Jobs Table Only)
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

function somood_handle_admin_backup(): never
{
    somood_require_admin();
    somood_auto_expire_jobs();
    $pdo = somood_db();

    $rows = $pdo->query('SELECT * FROM jobs ORDER BY id ASC')->fetchAll();
    $jobs = array_map(fn(array $r) => somood_format_job($r, true), $rows);

    $payload = [
        'app' => 'SOMOOD Job Manager',
        'version' => '1.0',
        'exportedAt' => gmdate('c'),
        'count' => count($jobs),
        'jobs' => $jobs,
    ];

    somood_audit('export_backup', null, 'Exported ' . count($jobs) . ' jobs');

    $filename = 'somood-jobs-backup-' . date('Y-m-d-His') . '.json';
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function somood_handle_admin_restore(): never
{
    $admin = somood_require_admin();
    somood_require_csrf();
    $body = somood_read_json_body();

    $mode = (string)($body['mode'] ?? 'merge');
    if (!in_array($mode, ['merge', 'replace'], true)) {
        somood_json_error('وضع الاستعادة غير صالح.', 422, 'INVALID_MODE');
    }

    $jobs = $body['jobs'] ?? null;
    if (!is_array($jobs) || empty($jobs)) {
        somood_json_error('ملف النسخة الاحتياطية لا يحتوي على وظائف صالحة.', 422, 'INVALID_BACKUP');
    }
    if (count($jobs) > 1000) {
        somood_json_error('الحد الأقصى للاستعادة في العملية الواحدة هو 1000 وظيفة.', 422, 'BACKUP_TOO_LARGE');
    }

    $pdo = somood_db();
    $validated = [];
    foreach ($jobs as $idx => $item) {
        if (!is_array($item)) {
            somood_json_error('سجل غير صالح في النسخة الاحتياطية رقم ' . ($idx + 1), 422, 'INVALID_BACKUP_ITEM');
        }
        $validated[] = somood_validate_job_payload($item, true, null);
    }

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
                $data['created_by'] = $admin['id'];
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
        somood_audit('restore_backup', null, sprintf('mode=%s inserted=%d updated=%d', $mode, $restored, $updated));

        somood_json([
            'ok' => true,
            'message' => sprintf('تمت الاستعادة بنجاح: إضافة %d وتحديث %d وظيفة.', $restored, $updated),
            'inserted' => $restored,
            'updated' => $updated,
        ]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('SOMOOD Restore Error: ' . $e->getMessage());
        somood_json_error('فشلت عملية الاستعادة. لم يتم تعديل البيانات الحالية.', 500, 'RESTORE_FAILED');
    }
}
