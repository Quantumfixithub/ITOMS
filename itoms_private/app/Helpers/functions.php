<?php
// Small global helpers used by controllers and views.
function config(string $key, $default = null) {
    $v = $GLOBALS['itoms_config'] ?? [];
    foreach (explode('.', $key) as $p) { if (!is_array($v) || !array_key_exists($p, $v)) { return $default; } $v = $v[$p]; }
    return $v;
}
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base_path(): string {
    $sn = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    if (basename($sn) !== 'index.php') { return ''; } // e.g. PHP built-in server quirks; real hosts always report .../index.php
    $b = rtrim(str_replace('\\', '/', dirname($sn)), '/');
    return $b === '.' ? '' : $b;
}
function url(string $path = '/'): string { return base_path() . '/' . ltrim($path, '/'); }
function asset(string $path): string { return base_path() . '/static/' . ltrim($path, '/'); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(\ITOMS\CSRF::token()) . '">'; }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
function fmt_dt(?string $dt): string { return $dt ? gmdate('d M Y, H:i', strtotime($dt . ' UTC')) . ' UTC' : '—'; }
function fmt_date(?string $d): string { return $d ? gmdate('d M Y', strtotime($d)) : '—'; }
function money($v): string { return $v === null || $v === '' ? '—' : number_format((float)$v, 2); }
function time_ago(?string $dt): string {
    if (!$dt) { return '—'; }
    $s = time() - strtotime($dt . ' UTC');
    if ($s < 60) { return 'just now'; } if ($s < 3600) { return floor($s / 60) . ' min ago'; }
    if ($s < 86400) { return floor($s / 3600) . ' h ago'; } if ($s < 2592000) { return floor($s / 86400) . ' d ago'; }
    return fmt_date($dt);
}
function label(string $map, ?string $key): string { $m = constant($map); return $m[$key] ?? (string)$key; }
function badge(string $text, string $tone = 'neutral'): string { return '<span class="badge b-' . e($tone) . '">' . e($text) . '</span>'; }
function status_tone(string $s): string {
    return match ($s) {
        'resolved','closed','available','operational','approved','returned','published' => 'ok',
        'critical','down','broken','damaged','rejected','overdue','disposed','lost' => 'bad',
        'high','degraded','pending','pending_user','pending_vendor','pending_approval','poor','under_maintenance','in_review','checked_out' => 'warn',
        'in_progress','assigned','on_loan','open','new','reopened','medium','investigating','identified','monitoring' => 'info',
        default => 'neutral',
    };
}
function can(string $perm): bool { return \ITOMS\Auth::can($perm); }
function user(): ?array { return \ITOMS\Auth::user(); }
function flash(string $type, string $msg): void { \ITOMS\Session::flash($type, $msg); }
function old(string $k, $d = '') { return $_SESSION['_old'][$k] ?? $d; }
function selected($a, $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function uuid4(): string {
    $d = random_bytes(16); $d[6] = chr(ord($d[6]) & 0x0f | 0x40); $d[8] = chr(ord($d[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}
function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

/** Safe Markdown subset. Input is HTML-escaped FIRST, so stored XSS is impossible. */
function md(?string $text): string {
    $text = trim((string)$text);
    if ($text === '') { return ''; }
    $text = e($text);
    $codeBlocks = [];
    $text = preg_replace_callback('/```(.*?)```/s', function ($m) use (&$codeBlocks) {
        $codeBlocks[] = '<pre><code>' . trim($m[1], "\r\n") . '</code></pre>'; return "\x01" . (count($codeBlocks) - 1) . "\x01";
    }, $text);
    $lines = preg_split('/\r\n|\r|\n/', $text); $out = ''; $list = null;
    $inline = static function (string $s): string {
        $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $s);
        $s = preg_replace('/!\[([^\]]*)\]\((https?:\/\/[^\s)"\']+)\)/', '<img src="$2" alt="$1" loading="lazy" referrerpolicy="no-referrer">', $s);
        return preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s)"\']+)\)/', '<a href="$2" rel="noopener noreferrer nofollow" target="_blank">$1</a>', $s);
    };
    $close = function () use (&$out, &$list) { if ($list) { $out .= "</$list>"; $list = null; } };
    foreach ($lines as $ln) {
        if (preg_match('/^(#{1,3})\s+(.*)$/', $ln, $m)) { $close(); $n = strlen($m[1]) + 2; $out .= "<h$n>" . $inline($m[2]) . "</h$n>"; }
        elseif (preg_match('/^\s*[-*]\s+(.*)$/', $ln, $m)) { if ($list !== 'ul') { $close(); $out .= '<ul>'; $list = 'ul'; } $out .= '<li>' . $inline($m[1]) . '</li>'; }
        elseif (preg_match('/^\s*\d+[.)]\s+(.*)$/', $ln, $m)) { if ($list !== 'ol') { $close(); $out .= '<ol>'; $list = 'ol'; } $out .= '<li>' . $inline($m[1]) . '</li>'; }
        elseif (trim($ln) === '') { $close(); }
        elseif (preg_match("/^\x01(\d+)\x01$/", trim($ln))) { $close(); $out .= trim($ln); }
        else { $close(); $out .= '<p>' . $inline($ln) . '</p>'; }
    }
    $close();
    return preg_replace_callback("/\x01(\d+)\x01/", fn($m) => $codeBlocks[(int)$m[1]] ?? '', $out);
}
function paginate(int $total, int $page, int $per = 20): array {
    $pages = max(1, (int)ceil($total / $per)); $page = min(max(1, $page), $pages);
    return ['total' => $total, 'page' => $page, 'per' => $per, 'pages' => $pages, 'offset' => ($page - 1) * $per];
}
function pager(array $p): string {
    if ($p['pages'] <= 1) { return ''; }
    $q = $_GET; $h = '<nav class="pager" aria-label="Pagination">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        if ($i !== 1 && $i !== $p['pages'] && abs($i - $p['page']) > 2) { if (abs($i - $p['page']) === 3) { $h .= '<span>…</span>'; } continue; }
        $q['page'] = $i; $h .= '<a class="' . ($i === $p['page'] ? 'cur' : '') . '" href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}
function qs_without(string ...$keys): array { $q = $_GET; foreach ($keys as $k) { unset($q[$k]); } return $q; }
