<?php
namespace ITOMS;
/** Upload validation. Files are stored OUTSIDE the web root (storage/private_uploads) under random names, served only through an authorised route. */
class Uploads {
    /** @return array|string array on success, error string on failure */
    public static function store(array $f, ?array $allowed = null): array|string {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return 'No file selected.'; }
        if ($f['error'] !== UPLOAD_ERR_OK) { return 'Upload failed (error ' . (int)$f['error'] . ').'; }
        if ($f['size'] > UPLOAD_MAX_BYTES || $f['size'] < 1) { return 'File must be smaller than ' . (UPLOAD_MAX_BYTES / 1048576) . ' MB.'; }
        if (!is_uploaded_file($f['tmp_name'])) { return 'Invalid upload.'; }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $allowed ??= UPLOAD_ALLOWED; if (!isset($allowed[$ext])) { return 'File type not allowed. Allowed: ' . implode(', ', array_keys($allowed)) . '.'; }
        $mime = self::detectMime($f['tmp_name']);
        if ($mime !== $allowed[$ext]) { return 'File content does not match its extension.'; }
        if (str_starts_with($mime, 'image/') && @getimagesize($f['tmp_name']) === false) { return 'Image is corrupt.'; }
        $dir = ITOMS_ROOT . '/storage/private_uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) { return 'Upload folder is not writable.'; }
        $stored = bin2hex(random_bytes(16)) . '.dat';
        if (!move_uploaded_file($f['tmp_name'], "$dir/$stored")) { return 'Could not save file.'; }
        $orig = preg_replace('/[^\w. \-()]/u', '_', basename($f['name']));
        return ['original' => mb_substr($orig, 0, 180), 'stored' => $stored, 'mime' => $mime, 'size' => (int)$f['size']];
    }
    public static function detectMime(string $path): string {
        if (function_exists('finfo_open')) { $fi = finfo_open(FILEINFO_MIME_TYPE); $m = finfo_file($fi, $path); finfo_close($fi); return (string)$m; }
        $info = @getimagesize($path); if ($info) { return $info['mime']; }
        $h = file_get_contents($path, false, null, 0, 5); return $h === '%PDF-' ? 'application/pdf' : 'text/plain';
    }
    public static function send(string $stored, string $mime, string $name): never {
        $path = ITOMS_ROOT . '/storage/private_uploads/' . basename($stored);
        if (!is_file($path)) { Response::abort(404, 'File missing.'); }
        $inline = in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'video/mp4', 'video/webm'], true);
        header('Content-Type: ' . ($inline || $mime === 'application/pdf' ? $mime : 'text/plain; charset=utf-8'));
        header('X-Content-Type-Options: nosniff'); header('Content-Security-Policy: sandbox; default-src \'none\'');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w. -]/', '_', $name) . '"');
        header('Content-Length: ' . filesize($path)); readfile($path); exit;
    }
}
