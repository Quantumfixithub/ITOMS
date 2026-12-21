<?php
// Form rendering helpers (all output escaped).
function f_input(string $label, string $name, $value = '', array $o = []): string {
    $type = $o['type'] ?? 'text'; $req = !empty($o['required']) ? ' required' : '';
    $extra = $o['attrs'] ?? ''; $hint = isset($o['hint']) ? '<small>' . e($o['hint']) . '</small>' : '';
    $err = isset($GLOBALS['_errors'][$name]) ? '<small class="err">' . e($GLOBALS['_errors'][$name]) . '</small>' : '';
    return '<label class="fld' . (isset($o['class']) ? ' ' . e($o['class']) : '') . '"><span>' . e($label) . ($req ? ' <i>*</i>' : '') . '</span><input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"' . $req . ' ' . $extra . '>' . $hint . $err . '</label>';
}
function f_text(string $label, string $name, $value = '', array $o = []): string {
    $rows = $o['rows'] ?? 4; $req = !empty($o['required']) ? ' required' : '';
    $hint = isset($o['hint']) ? '<small>' . e($o['hint']) . '</small>' : '';
    $err = isset($GLOBALS['_errors'][$name]) ? '<small class="err">' . e($GLOBALS['_errors'][$name]) . '</small>' : '';
    return '<label class="fld' . (isset($o['class']) ? ' ' . e($o['class']) : '') . '"><span>' . e($label) . ($req ? ' <i>*</i>' : '') . '</span><textarea name="' . e($name) . '" rows="' . (int)$rows . '"' . $req . '>' . e($value) . '</textarea>' . $hint . $err . '</label>';
}
/** $options: [value => label] */
function f_select(string $label, string $name, array $options, $value = '', array $o = []): string {
    $req = !empty($o['required']) ? ' required' : ''; $h = '';
    if (!isset($o['no_blank'])) { $h .= '<option value="">' . e($o['blank'] ?? '— choose —') . '</option>'; }
    foreach ($options as $k => $v) { $h .= '<option value="' . e($k) . '"' . selected($k, $value) . '>' . e($v) . '</option>'; }
    $err = isset($GLOBALS['_errors'][$name]) ? '<small class="err">' . e($GLOBALS['_errors'][$name]) . '</small>' : '';
    return '<label class="fld' . (isset($o['class']) ? ' ' . e($o['class']) : '') . '"><span>' . e($label) . ($req ? ' <i>*</i>' : '') . '</span><select name="' . e($name) . '"' . $req . ' ' . ($o['attrs'] ?? '') . '>' . $h . '</select>' . $err . '</label>';
}
function opts(array $rows, string $k = 'id', string $v = 'name'): array { $o = []; foreach ($rows as $r) { $o[$r[$k]] = $r[$v]; } return $o; }
function form_open(string $action, string $extra = ''): string { return '<form method="post" action="' . e(url($action)) . '" ' . $extra . '>' . csrf_field(); }
function icon(string $n): string {
    static $i = [
        'home' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>', 'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>', 'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>', 'ticket' => '<path d="M3 8a2 2 0 0 0 0 8v3h18v-3a2 2 0 0 1 0-8V5H3zM9 5v14" />',
        'box' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8"/>', 'book' => '<path d="M4 4h12a3 3 0 0 1 3 3v13H7a3 3 0 0 1-3-3zM4 17a3 3 0 0 1 3-3h12"/>',
        'list' => '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>', 'bug' => '<path d="M9 7a3 3 0 0 1 6 0M7 10h10v5a5 5 0 0 1-10 0zM3 12h4M17 12h4M4 19l3-2M20 19l-3-2"/>', 'branch' => '<circle cx="6" cy="5" r="2"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="9" r="2"/><path d="M6 7v10M18 11c0 4-6 3-12 6"/>', 'cap' => '<path d="M2 9l10-5 10 5-10 5zM6 11v5c0 1.5 3 3 6 3s6-1.5 6-3v-5"/>', 'swap' => '<path d="M4 8h14l-3-3M20 16H6l3 3"/>', 'pulse' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>', 'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M17 5a3 3 0 0 1 0 6M19 14c2 .6 3 2.5 3 5"/>',
        'chart' => '<path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-3"/>', 'cog' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>', 'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>', 'db' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'sync' => '<path d="M4 12a8 8 0 0 1 14-5l2 2M20 12a8 8 0 0 1-14 5l-2-2M20 4v5h-5M4 20v-5h5"/>', 'out' => '<path d="M9 4H5v16h4M16 8l4 4-4 4M20 12H9"/>', 'plus' => '<path d="M12 5v14M5 12h14"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>', 'moon' => '<path d="M20 14A8 8 0 1 1 10 4a7 7 0 0 0 10 10z"/>', 'search' => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4-4"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($i[$n] ?? '') . '</svg>';
}

/** The page one step up from the current one, so every inner page can offer a back arrow. Null on top-level pages. */
function back_target(): ?array {
    static $get = null;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'; $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) { $path = substr($path, strlen($base)); }
    $path = '/' . trim($path, '/'); $depth = count(array_filter(explode('/', $path), 'strlen'));
    if ($path === '/' || ($depth < 2 && !in_array($path, ['/notifications', '/settings'], true))) { return null; }
    if ($get === null) { $get = []; foreach (require ITOMS_ROOT . '/routes/web.php' as [$m, $pat]) { if ($m === 'GET') { $get[] = '#^' . preg_replace('#\{(\w+)\}#', '[^/]+', $pat) . '$#'; } } }
    $target = '/'; $cur = $path;
    while (($cur = rtrim(dirname($cur), '/')) !== '') { foreach ($get as $re) { if (preg_match($re, $cur)) { $target = $cur; break 2; } } }
    if ($target === '/' && str_starts_with($path, '/admin/') && $path !== '/admin/control') { $target = '/admin/control'; }
    $names = ['tickets' => 'Helpdesk', 'assets' => 'Assets', 'knowledge' => 'Knowledge base', 'learning' => 'Training centre', 'loans' => 'Loans', 'licences' => 'Licences', 'problems' => 'Problems', 'changes' => 'Changes', 'catalogue' => 'Service catalogue',
        'onboarding' => 'Onboarding', 'monitoring' => 'Service status', 'reports' => 'Reports', 'users' => 'Users', 'settings' => 'Settings', 'notifications' => 'Notifications'];
    $segs = array_values(array_filter(explode('/', $target), 'strlen'));
    $label = $target === '/' ? 'Dashboard' : ($target === '/admin/control' ? 'Control Centre' : ($target === '/learning/manage' ? 'Manage training' : (count($segs) === 1 ? ($names[$segs[0]] ?? null) : null)));
    return ['url' => $target, 'label' => $label ?? 'previous page'];
}
function back_link(): string {
    $b = back_target(); if (!$b) { return ''; }
    return '<a class="backlink" href="' . e(url($b['url'])) . '" aria-label="Back to ' . e($b['label']) . '">' . icon('back') . '<span>Back' . ($b['label'] === 'previous page' ? '' : ' to ' . e($b['label'])) . '</span></a>';
}
