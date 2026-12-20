<?php
declare(strict_types=1);

/**
 * SOMOOD Job Manager — Hardened Job Image Upload & Media Serving Service
 *
 * Security invariants:
 *   1. Validates extension, real MIME (finfo), and image dimensions (getimagesize).
 *   2. Rejects SVG/HTML/PHP/polyglots.
 *   3. FAILS CLOSED if GD extension is missing or re-encoding fails (never saves raw untrusted bytes!).
 *   4. Checks directory creation and write permissions explicitly.
 *   5. Serves images stored outside public_html via strict-regex `GET /api/media/{filename}`.
 */

if (!defined('SOMOOD_API_INIT')) {
    http_response_code(403);
    exit;
}

/**
 * Re-encode a raster image via GD, strip EXIF/payloads, optionally resize to max 1600px,
 * and write safely to $targetPath. Returns true strictly on success.
 */
function somood_reencode_image_to_file(string $srcPath, string $mime, string $targetPath): bool
{
    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
        return false;
    }

    $imgInfo = @getimagesize($srcPath);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        return false;
    }
    $width = (int)$imgInfo[0];
    $height = (int)$imgInfo[1];
    if ($width < 16 || $height < 16 || $width > 4500 || $height > 4500) {
        return false;
    }

    $srcImg = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $srcImg = @imagecreatefromjpeg($srcPath);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $srcImg = @imagecreatefrompng($srcPath);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $srcImg = @imagecreatefromwebp($srcPath);
    }
    if ($srcImg === false || $srcImg === null) {
        return false;
    }

    $newW = $width;
    $newH = $height;
    if ($width > 1600) {
        $newW = 1600;
        $newH = max(1, (int)round($height * ($newW / $width)));
    }

    $outImg = imagecreatetruecolor($newW, $newH);
    if ($outImg === false) {
        imagedestroy($srcImg);
        return false;
    }

    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($outImg, false);
        imagesavealpha($outImg, true);
        $transparent = imagecolorallocatealpha($outImg, 0, 0, 0, 127);
        imagefilledrectangle($outImg, 0, 0, $newW, $newH, $transparent);
    }

    imagecopyresampled($outImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $width, $height);
    imagedestroy($srcImg);

    $saved = false;
    if ($mime === 'image/jpeg' && function_exists('imagejpeg')) {
        $saved = @imagejpeg($outImg, $targetPath, 86);
    } elseif ($mime === 'image/png' && function_exists('imagepng')) {
        $saved = @imagepng($outImg, $targetPath, 6);
    } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
        $saved = @imagewebp($outImg, $targetPath, 84);
    }
    imagedestroy($outImg);

    if (!$saved || !is_file($targetPath) || filesize($targetPath) === 0) {
        @unlink($targetPath);
        return false;
    }
    @chmod($targetPath, 0644);
    return true;
}

function somood_handle_admin_upload(): never
{
    somood_require_admin();
    somood_require_csrf();

    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
        somood_json_error('إضافة GD غير مفعلة على الخادم؛ تم رفض رفع الصورة لأسباب أمنية.', 500, 'GD_REQUIRED');
    }

    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
        somood_json_error('يرجى اختيار صورة للرفع.', 400, 'NO_FILE');
    }

    $file = $_FILES['image'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        somood_json_error('حدث خطأ أثناء رفع الصورة. تأكد من الحجم والمحاولة مجددًا.', 400, 'UPLOAD_ERROR');
    }

    $cfg = somood_config();
    $maxBytes = (int)($cfg['uploads']['max_bytes'] ?? (3 * 1024 * 1024));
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

    // Real MIME inspection via fileinfo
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

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        somood_json_error('تعذر قراءة أبعاد الصورة.', 422, 'INVALID_IMAGE');
    }
    $width = (int)$imgInfo[0];
    $height = (int)$imgInfo[1];
    if ($width > 4500 || $height > 4500 || $width < 50 || $height < 50) {
        somood_json_error('أبعاد الصورة يجب أن تكون بين 50×50 و 4500×4500 بكسل.', 422, 'INVALID_DIMENSIONS');
    }

    $uploadDir = somood_uploads_dir();
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0750, true)) {
        somood_json_error('تعذر إنشاء مجلد حفظ الصور على الخادم. راجع صلاحيات المسار.', 500, 'UPLOAD_DIR_ERROR');
    }
    if (!is_writable($uploadDir)) {
        somood_json_error('مجلد حفظ الصور غير قابل للكتابة. راجع صلاحيات المجلد (750/755) على Hostinger.', 500, 'UPLOAD_DIR_NOT_WRITABLE');
    }

    $safeExt = $mimeMap[$mime];
    $newName = 'job_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $newName;

    // FAIL CLOSED: NEVER fall back to move_uploaded_file on re-encode failure!
    if (!somood_reencode_image_to_file($tmpPath, $mime, $targetPath)) {
        somood_json_error('فشلت إعادة ترميز الصورة والتحقق من سلامتها. تم رفض الملف لأسباب أمنية.', 422, 'REENCODE_FAILED');
    }

    $publicUrl = somood_uploads_prefix() . $newName;
    somood_audit('upload_image', null, 'Uploaded ' . $newName);

    somood_json([
        'ok' => true,
        'url' => $publicUrl,
        'filename' => $newName,
        'message' => 'تم رفع الصورة وفحصها وإعادة ترميزها بنجاح.',
    ], 201);
}

/**
 * Safely serve uploaded job images from an external uploads directory outside public_html.
 */
function somood_handle_media(string $filename): never
{
    if (!preg_match('/^job_[a-f0-9]{16,40}\.(jpg|jpeg|png|webp)$/i', $filename)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Not Found');
    }

    $dir = somood_uploads_dir();
    $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($fullPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Not Found');
    }

    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $ctMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $ct = $ctMap[$ext] ?? 'application/octet-stream';

    header('Content-Type: ' . $ct);
    header('Content-Length: ' . (string)filesize($fullPath));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self';");
    header('Cache-Control: public, max-age=604800, immutable');
    readfile($fullPath);
    exit;
}
