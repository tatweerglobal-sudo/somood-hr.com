<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Hardened Job Image Upload Service
 * Validates extension, real MIME (finfo), image dimensions (getimagesize),
 * rejects SVG/HTML/PHP/polyglots, and re-encodes via GD when available.
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

function somood_handle_admin_upload(): never
{
    somood_require_admin();
    somood_require_csrf();

    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
        somood_json_error('يرجى اختيار صورة للرفع.', 400, 'NO_FILE');
    }

    $file = $_FILES['image'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        somood_json_error('حدث خطأ أثناء رفع الصورة. تأكد من الحجم والمحاولة مجددًا.', 400, 'UPLOAD_ERROR');
    }

    $cfg = somood_config();
    $upCfg = $cfg['uploads'] ?? [];
    $maxBytes = (int)($upCfg['max_bytes'] ?? (3 * 1024 * 1024));
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        somood_json_error('حجم الصورة يجب أن يكون أقل من 3 ميجابايت.', 422, 'FILE_TOO_LARGE');
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        somood_json_error('ملف الرفع غير صالح.', 400, 'INVALID_UPLOAD');
    }

    $origName = (string)($file['name'] ?? '');
    $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($origExt, $allowedExts, true)) {
        somood_json_error('يُسمح برفع الصور بصيغة JPG أو PNG أو WEBP فقط.', 422, 'INVALID_EXTENSION');
    }

    // Real MIME type inspection via fileinfo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpPath);
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeMap[$mime])) {
        somood_json_error('محتوى الملف لا يطابق صورة صالحة (JPG / PNG / WEBP).', 422, 'INVALID_MIME');
    }

    // Verify genuine raster image header and safe dimensions
    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        somood_json_error('تعذر قراءة أبعاد الصورة.', 422, 'INVALID_IMAGE');
    }
    $width = (int)$imgInfo[0];
    $height = (int)$imgInfo[1];
    if ($width > 4500 || $height > 4500 || $width < 50 || $height < 50) {
        somood_json_error('أبعاد الصورة يجب أن تكون بين 50×50 و 4500×4500 بكسل.', 422, 'INVALID_DIMENSIONS');
    }

    $uploadDir = (string)($upCfg['dir'] ?? (dirname(__DIR__) . '/uploads/jobs'));
    $publicPrefix = (string)($upCfg['public_prefix'] ?? 'uploads/jobs/');
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        somood_json_error('تعذر تجهيز مجلد حفظ الصور على الخادم.', 500, 'UPLOAD_DIR_ERROR');
    }

    $safeExt = $mimeMap[$mime];
    $newName = 'job_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
    $targetPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $newName;

    // Re-encode with GD when available to strip EXIF metadata & neutralize polyglot payloads
    $saved = false;
    if (function_exists('imagecreatetruecolor')) {
        $srcImg = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $srcImg = @imagecreatefromjpeg($tmpPath);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $srcImg = @imagecreatefrompng($tmpPath);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $srcImg = @imagecreatefromwebp($tmpPath);
        }

        if ($srcImg !== false && $srcImg !== null) {
            // Optional resize if wider than 1600px to keep website fast
            $outImg = $srcImg;
            if ($width > 1600) {
                $newW = 1600;
                $newH = max(1, (int)round($height * ($newW / $width)));
                $resized = imagecreatetruecolor($newW, $newH);
                if ($mime === 'image/png' || $mime === 'image/webp') {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                }
                imagecopyresampled($resized, $srcImg, 0, 0, 0, 0, $newW, $newH, $width, $height);
                imagedestroy($srcImg);
                $outImg = $resized;
            } elseif ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($outImg, false);
                imagesavealpha($outImg, true);
            }

            if ($mime === 'image/jpeg') {
                $saved = imagejpeg($outImg, $targetPath, 86);
            } elseif ($mime === 'image/png') {
                $saved = imagepng($outImg, $targetPath, 6);
            } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
                $saved = imagewebp($outImg, $targetPath, 84);
            }
            imagedestroy($outImg);
        }
    }

    if (!$saved) {
        $saved = move_uploaded_file($tmpPath, $targetPath);
    }

    if (!$saved || !is_file($targetPath)) {
        somood_json_error('تعذر حفظ الصورة على الخادم.', 500, 'SAVE_FAILED');
    }

    @chmod($targetPath, 0644);
    $publicUrl = rtrim($publicPrefix, '/') . '/' . $newName;
    somood_audit('upload_image', null, 'Uploaded ' . $newName);

    somood_json([
        'ok' => true,
        'url' => $publicUrl,
        'message' => 'تم رفع الصورة بنجاح.',
    ], 201);
}
