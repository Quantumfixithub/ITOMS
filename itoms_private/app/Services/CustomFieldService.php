<?php
namespace ITOMS;
/** Admin-defined extra fields for tickets and assets. Values are stored and shown as plain text. Nothing here runs code. */
class CustomFieldService {
    const MAX_PER_ENTITY = 15;
    private static array $cache = [];
    public static function fields(string $entity, bool $activeOnly = true): array {
        $k = $entity . ($activeOnly ? 'a' : 'x'); return self::$cache[$k] ??= Database::all('SELECT * FROM custom_fields WHERE entity=?' . ($activeOnly ? ' AND active=1' : '') . ' ORDER BY sort_order, id', [$entity]);
    }
    public static function options(array $f): array { return array_values(array_filter(array_map('trim', explode("\n", (string)$f['options'])), fn($x) => $x !== '')); }
    public static function values(string $entity, int $id): array { $o = []; foreach (Database::all('SELECT v.field_id, v.value FROM custom_field_values v JOIN custom_fields f ON f.id=v.field_id WHERE f.entity=? AND v.entity_id=?', [$entity, $id]) as $r) { $o[(int)$r['field_id']] = $r['value']; } return $o; }
    /** Reads the posted values. @return array{0:array<int,?string>,1:?string} values by field id, and an error message if anything is invalid */
    public static function collect(string $entity, ?array $post = null): array {
        $post ??= $_POST['cf'] ?? []; $out = [];
        foreach (self::fields($entity) as $f) {
            $id = (int)$f['id']; $raw = $post[$id] ?? ''; $raw = is_array($raw) ? '' : trim((string)$raw); $label = $f['label'];
            switch ($f['field_type']) {
                case 'checkbox': $raw = $raw === '1' ? '1' : '0'; if ($f['required'] && $raw !== '1') { return [[], "$label must be ticked."]; } break;
                case 'yesno': if ($raw !== '' && !in_array($raw, ['yes', 'no'], true)) { return [[], "$label must be Yes or No."]; } break;
                case 'number': if ($raw !== '' && !preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $raw)) { return [[], "$label must be a number."]; } break;
                case 'date': if ($raw !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) || !strtotime($raw))) { return [[], "$label must be a valid date."]; } break;
                case 'dropdown': if ($raw !== '' && !in_array($raw, self::options($f), true)) { return [[], "$label has an invalid choice."]; } break;
                case 'url': if ($raw !== '' && LearningService::cleanUrl($raw) === null) { return [[], "$label must be a full http:// or https:// address."]; } break;
                default: if (mb_strlen($raw) > ($f['field_type'] === 'textarea' ? 2000 : 255)) { return [[], "$label is too long."]; }
            }
            if ($f['required'] && $raw === '') { return [[], "$label is required."]; }
            $out[$id] = $raw === '' ? null : $raw;
        }
        return [$out, null];
    }
    public static function save(string $entity, int $entityId, array $values): void {
        foreach ($values as $fid => $v) {
            if ($v === null) { Database::exec('DELETE FROM custom_field_values WHERE field_id=? AND entity_id=?', [$fid, $entityId]); }
            else { Database::exec('INSERT INTO custom_field_values (field_id,entity_id,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$fid, $entityId, $v]); }
        }
    }
    /** Form inputs for the entity form. */
    public static function inputs(string $entity, ?int $entityId = null): string {
        $fs = self::fields($entity); if (!$fs) { return ''; } $cur = $entityId ? self::values($entity, $entityId) : []; $old = $_SESSION['_old']['cf'] ?? []; $h = '';
        foreach ($fs as $f) {
            $id = (int)$f['id']; $v = (string)($old[$id] ?? $cur[$id] ?? ''); $name = "cf[$id]"; $req = $f['required'] ? ' required' : ''; $lab = e($f['label']) . ($f['required'] ? ' *' : ''); $help = $f['help'] ? '<small>' . e($f['help']) . '</small>' : '';
            switch ($f['field_type']) {
                case 'textarea': $in = '<textarea name="' . $name . '" rows="3" maxlength="2000"' . $req . '>' . e($v) . '</textarea>'; break;
                case 'number': $in = '<input type="number" step="any" name="' . $name . '" value="' . e($v) . '"' . $req . '>'; break;
                case 'date': $in = '<input type="date" name="' . $name . '" value="' . e($v) . '"' . $req . '>'; break;
                case 'url': $in = '<input type="url" name="' . $name . '" value="' . e($v) . '" maxlength="255"' . $req . '>'; break;
                case 'checkbox': $in = '<input type="hidden" name="' . $name . '" value="0"><input type="checkbox" name="' . $name . '" value="1"' . ($v === '1' ? ' checked' : '') . '>'; break;
                case 'yesno': $in = '<select name="' . $name . '"' . $req . '><option value="">Choose</option><option value="yes"' . ($v === 'yes' ? ' selected' : '') . '>Yes</option><option value="no"' . ($v === 'no' ? ' selected' : '') . '>No</option></select>'; break;
                case 'dropdown': $in = '<select name="' . $name . '"' . $req . '><option value="">Choose</option>'; foreach (self::options($f) as $o) { $in .= '<option value="' . e($o) . '"' . ($v === $o ? ' selected' : '') . '>' . e($o) . '</option>'; } $in .= '</select>'; break;
                default: $in = '<input type="text" name="' . $name . '" value="' . e($v) . '" maxlength="255"' . $req . '>';
            }
            $h .= '<label class="fld"><span>' . $lab . '</span>' . $in . $help . '</label>';
        }
        return $h;
    }
    /** Read-only list for show pages. */
    public static function display(string $entity, int $entityId): string {
        $fs = self::fields($entity, false); if (!$fs) { return ''; } $vals = self::values($entity, $entityId); $rows = '';
        foreach ($fs as $f) {
            $v = $vals[(int)$f['id']] ?? null; if ($v === null && !$f['active']) { continue; }
            $t = match ($f['field_type']) { 'checkbox' => $v === '1' ? 'Yes' : 'No', 'yesno' => $v === null ? '' : ucfirst($v), default => (string)$v };
            $cell = $f['field_type'] === 'url' && $v !== null && LearningService::cleanUrl($v) ? '<a href="' . e($v) . '" target="_blank" rel="noopener noreferrer">' . e($v) . '</a>' : nl2br(e($t));
            $rows .= '<tr><th>' . e($f['label']) . ($f['active'] ? '' : ' <small>(retired)</small>') . '</th><td>' . ($cell !== '' ? $cell : '<span class="muted">Not set</span>') . '</td></tr>';
        }
        return $rows === '' ? '' : '<section class="card"><h2>Extra details</h2><table><tbody>' . $rows . '</tbody></table></section>';
    }
    public static function create(string $entity, array $d): ?string {
        if (!in_array($entity, ['ticket', 'asset'], true)) { return 'Choose tickets or assets.'; }
        $label = trim((string)($d['label'] ?? '')); if ($label === '' || mb_strlen($label) > 80) { return 'Label is required (80 characters at most).'; }
        $type = (string)($d['field_type'] ?? ''); if (!isset(CF_TYPES[$type])) { return 'Choose a field type.'; }
        $key = strtolower(trim((string)($d['field_key'] ?? ''))) ?: strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $label), '_')); if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) { return 'The key must start with a letter and use only letters, numbers and underscores.'; }
        if (Database::val('SELECT 1 FROM custom_fields WHERE entity=? AND field_key=?', [$entity, $key])) { return 'A field with that key already exists.'; }
        if ((int)Database::val('SELECT COUNT(*) FROM custom_fields WHERE entity=?', [$entity]) >= self::MAX_PER_ENTITY) { return 'The limit is ' . self::MAX_PER_ENTITY . ' fields per form. Retire one first.'; }
        $opts = null; if ($type === 'dropdown') { $l = array_values(array_unique(array_filter(array_map(fn($x) => mb_substr(trim($x), 0, 80), explode("\n", str_replace("\r", '', (string)($d['options'] ?? '')))), fn($x) => $x !== ''))); if (count($l) < 2 || count($l) > 25) { return 'A dropdown needs 2 to 25 choices, one per line.'; } $opts = implode("\n", $l); if (strlen($opts) > 1000) { return 'The choices are too long.'; } }
        $id = Database::insert('custom_fields', ['entity' => $entity, 'field_key' => $key, 'label' => $label, 'field_type' => $type, 'options' => $opts, 'help' => mb_substr(trim((string)($d['help'] ?? '')), 0, 190) ?: null, 'required' => empty($d['required']) ? 0 : 1, 'sort_order' => (int)Database::val('SELECT COALESCE(MAX(sort_order),0)+10 FROM custom_fields WHERE entity=?', [$entity])]);
        self::$cache = []; AuditService::log('customfield.create', 'custom_field', (string)$id, "$entity:$key"); return null;
    }
    public static function toggle(int $id): ?string { if (!Database::exec('UPDATE custom_fields SET active=1-active WHERE id=?', [$id])) { return 'Field not found.'; } self::$cache = []; AuditService::log('customfield.toggle', 'custom_field', (string)$id); return null; }
    public static function delete(int $id): ?string {
        if (!Database::val('SELECT 1 FROM custom_fields WHERE id=?', [$id])) { return 'Field not found.'; }
        if ((int)Database::val('SELECT COUNT(*) FROM custom_field_values WHERE field_id=?', [$id]) > 0) { return 'This field holds saved answers, so it cannot be deleted. Retire it instead; the answers stay visible on each record.'; }
        Database::exec('DELETE FROM custom_fields WHERE id=?', [$id]); self::$cache = []; AuditService::log('customfield.delete', 'custom_field', (string)$id); return null;
    }
}
