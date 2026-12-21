<?php
namespace ITOMS;
/**
 * Training Centre rules. Internal lessons that teach staff how to use ITOMS and follow IT procedures.
 * No certificates, no exams, no external course listings. A lesson may carry one external video link,
 * which is only ever opened by the visitor's own browser. ITOMS never fetches it.
 */
class LearningService {
    const URL_MAX = 500, MAX_STEPS = 40, MAX_FAQS = 30, MAX_FILES = 12;

    /** @return string|null normalised URL, or null when it is not an acceptable web link */
    public static function cleanUrl(?string $u): ?string {
        $u = trim((string)$u); if ($u === '' || strlen($u) > self::URL_MAX || preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $u)) { return null; }
        $p = parse_url($u); if (!$p || !isset($p['scheme'], $p['host'])) { return null; }
        if (!in_array(strtolower($p['scheme']), ['http', 'https'], true) || isset($p['user']) || isset($p['pass'])) { return null; }
        if (!preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/i', $p['host'])) { return null; }
        return $u;
    }
    public static function isEditor(): bool { return Auth::can('learning.manage') || Auth::can('learning.edit') || Auth::can('learning.approve'); }
    /** SQL for lessons the signed-in person may open (alias l). Staff who maintain lessons see drafts too; authors see their own drafts. */
    public static function visibleWhere(): string {
        if (self::isEditor()) { return '1=1'; }
        $uid = (int)Auth::id(); $dept = (int)Database::val('SELECT department_id FROM users WHERE id=?', [$uid]);
        $dep = $dept ? "(l.department_id IS NULL OR l.department_id=$dept)" : 'l.department_id IS NULL';
        $own = Auth::can('learning.create') ? " OR l.author_id=$uid" : '';
        return "((l.status='published' AND $dep)$own)";
    }
    public static function find(int $id): ?array { return Database::one('SELECT l.* FROM training_lessons l WHERE l.id=? AND ' . self::visibleWhere(), [$id]) ?: null; }
    public static function canEdit(array $l): bool {
        if (Auth::can('learning.manage') || Auth::can('learning.edit')) { return true; }
        return Auth::can('learning.create') && (int)$l['author_id'] === Auth::id() && $l['status'] === 'draft';
    }
    public static function steps(int $id): array { return Database::all('SELECT title, body FROM training_steps WHERE lesson_id=? ORDER BY position', [$id]); }
    public static function faqs(int $id): array { return Database::all('SELECT question, answer FROM training_faqs WHERE lesson_id=? ORDER BY position', [$id]); }
    public static function files(int $id): array { return Database::all('SELECT id, kind, original_name, mime_type, size_bytes FROM training_files WHERE lesson_id=? ORDER BY id', [$id]); }

    /** Text boxes use one line per item: "Title | details". A line with no bar is a title with no details. */
    public static function parsePairs(string $text, int $max, string $what): array|string {
        $out = [];
        foreach (preg_split('/\R/', trim($text)) as $line) {
            $line = trim($line); if ($line === '') { continue; }
            [$a, $b] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($a === '') { return "Each $what needs a title before the | sign."; }
            $out[] = [mb_substr($a, 0, 300), mb_substr($b, 0, 4000)];
        }
        return count($out) > $max ? "At most $max $what lines are allowed." : $out;
    }
    public static function pairsToText(array $rows, string $k1, string $k2): string {
        return implode("\n", array_map(fn($r) => $r[$k1] . ($r[$k2] !== null && $r[$k2] !== '' ? ' | ' . str_replace(["\r", "\n"], ' ', $r[$k2]) : ''), $rows));
    }
    private static function check(array $d): array|string {
        $title = trim((string)($d['title'] ?? '')); if ($title === '' || mb_strlen($title) > 190) { return 'Title is required (190 characters at most).'; }
        $cat = (int)($d['category_id'] ?? 0); if ($cat && !Database::val('SELECT 1 FROM learning_categories WHERE id=?', [$cat])) { return 'That category does not exist.'; }
        $dep = (int)($d['department_id'] ?? 0); if ($dep && !Database::val('SELECT 1 FROM departments WHERE id=?', [$dep])) { return 'That department does not exist.'; }
        $vurl = trim((string)($d['video_url'] ?? '')); if ($vurl !== '') { $vurl = self::cleanUrl($vurl); if ($vurl === null) { return 'The video link must be a full http:// or https:// address.'; } }
        $dur = trim((string)($d['duration_minutes'] ?? '')); if ($dur !== '' && (!ctype_digit($dur) || (int)$dur > 1000)) { return 'Duration must be a whole number of minutes (up to 1000).'; }
        $steps = self::parsePairs((string)($d['steps'] ?? ''), self::MAX_STEPS, 'step'); if (is_string($steps)) { return $steps; }
        $faqs = self::parsePairs((string)($d['faqs'] ?? ''), self::MAX_FAQS, 'FAQ'); if (is_string($faqs)) { return $faqs; }
        foreach ($faqs as $f) { if ($f[1] === '') { return 'Each FAQ needs an answer after the | sign.'; } }
        $parts = array_map(fn($t) => mb_substr(strtolower(trim(preg_replace('/[^\w\- ]/u', '', $t))), 0, 30), explode(',', (string)($d['tags'] ?? '')));
        return ['title' => $title, 'summary' => mb_substr(trim((string)($d['summary'] ?? '')), 0, 500) ?: null, 'body' => mb_substr(trim((string)($d['body'] ?? '')), 0, 60000) ?: null,
            'category_id' => $cat ?: null, 'department_id' => $dep ?: null, 'video_url' => $vurl ?: null, 'duration_minutes' => $dur === '' ? null : (int)$dur,
            'tags' => implode(',', array_slice(array_values(array_unique(array_filter($parts))), 0, 8)) ?: null, 'steps' => $steps, 'faqs' => $faqs];
    }
    /** @return int|string lesson id, or an error message */
    public static function save(?int $id, array $d, int $uid): int|string {
        $c = self::check($d); if (is_string($c)) { return $c; }
        $steps = $c['steps']; $faqs = $c['faqs']; unset($c['steps'], $c['faqs']);
        return Database::transaction(function () use ($id, $c, $steps, $faqs, $uid) {
            if ($id === null) {
                $max = (int)Database::val('SELECT COALESCE(MAX(sort_order),0) FROM training_lessons');
                $id = Database::insert('training_lessons', $c + ['status' => 'draft', 'sort_order' => $max + 10, 'author_id' => $uid, 'updated_by' => $uid]);
                AuditService::log('training.create', 'lesson', (string)$id, $c['title']);
            } else {
                Database::update('training_lessons', $c + ['updated_by' => $uid, 'version' => (int)Database::val('SELECT version FROM training_lessons WHERE id=?', [$id]) + 1], 'id=?', [$id]);
                AuditService::log('training.edit', 'lesson', (string)$id, $c['title']);
            }
            Database::exec('DELETE FROM training_steps WHERE lesson_id=?', [$id]); Database::exec('DELETE FROM training_faqs WHERE lesson_id=?', [$id]);
            foreach ($steps as $i => [$t, $b]) { Database::exec('INSERT INTO training_steps (lesson_id, position, title, body) VALUES (?,?,?,?)', [$id, $i + 1, $t, $b ?: null]); }
            foreach ($faqs as $i => [$q, $a]) { Database::exec('INSERT INTO training_faqs (lesson_id, position, question, answer) VALUES (?,?,?,?)', [$id, $i + 1, $q, $a]); }
            return (int)$id;
        });
    }
    public static function setStatus(int $id, string $status, int $uid): ?string {
        if (!in_array($status, ['draft', 'published'], true)) { return 'Unknown status.'; }
        $l = Database::one('SELECT status, title FROM training_lessons WHERE id=?', [$id]); if (!$l) { return 'Lesson not found.'; }
        if ($status === 'published') { $has = (int)Database::val('SELECT COUNT(*) FROM training_steps WHERE lesson_id=?', [$id]) + (int)Database::val('SELECT COUNT(*) FROM training_lessons WHERE id=? AND body IS NOT NULL', [$id]);
            if (!$has) { return 'Add a written tutorial or at least one step before publishing.'; } }
        Database::update('training_lessons', ['status' => $status, 'published_at' => $status === 'published' ? now_utc() : null, 'featured' => $status === 'published' ? (int)Database::val('SELECT featured FROM training_lessons WHERE id=?', [$id]) : 0, 'updated_by' => $uid], 'id=?', [$id]);
        AuditService::log('training.' . ($status === 'published' ? 'publish' : 'unpublish'), 'lesson', (string)$id, $l['title']); return null;
    }
    public static function feature(int $id): ?string {
        $l = Database::one('SELECT status, featured FROM training_lessons WHERE id=?', [$id]); if (!$l) { return 'Lesson not found.'; }
        if ($l['status'] !== 'published') { return 'Only published lessons can be featured.'; }
        if (!$l['featured'] && (int)Database::val('SELECT COUNT(*) FROM training_lessons WHERE featured=1') >= 6) { return 'Six lessons are already featured. Remove one first.'; }
        Database::update('training_lessons', ['featured' => $l['featured'] ? 0 : 1], 'id=?', [$id]); AuditService::log('training.feature', 'lesson', (string)$id, $l['featured'] ? 'removed' : 'added'); return null;
    }
    /** Move a lesson one place up or down the whole list by swapping sort positions with its neighbour. */
    public static function move(int $id, string $dir): ?string {
        return Database::transaction(function () use ($id, $dir) {
            $rows = Database::all('SELECT id FROM training_lessons ORDER BY sort_order, id FOR UPDATE'); $ids = array_map('intval', array_column($rows, 'id'));
            $i = array_search($id, $ids, true); if ($i === false) { return 'Lesson not found.'; }
            $j = $dir === 'up' ? $i - 1 : $i + 1; if ($j < 0 || $j >= count($ids)) { return null; }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $lid) { Database::exec('UPDATE training_lessons SET sort_order=? WHERE id=?', [($n + 1) * 10, $lid]); }
            return null;
        });
    }
    public static function delete(int $id): ?string {
        $l = Database::one('SELECT title FROM training_lessons WHERE id=?', [$id]); if (!$l) { return 'Lesson not found.'; }
        $stored = array_column(Database::all('SELECT stored_name FROM training_files WHERE lesson_id=?', [$id]), 'stored_name');
        Database::exec('DELETE FROM training_lessons WHERE id=?', [$id]);
        foreach ($stored as $s) { @unlink(ITOMS_ROOT . '/storage/private_uploads/' . basename($s)); }
        AuditService::log('training.delete', 'lesson', (string)$id, $l['title']); return null;
    }
    // ---------- files
    private static function uploadMap(): array { return array_map(fn($v) => $v[0], TRAIN_UPLOAD_ALLOWED); }
    public static function addFile(int $lessonId, array $f, int $uid): ?string {
        if ((int)Database::val('SELECT COUNT(*) FROM training_files WHERE lesson_id=?', [$lessonId]) >= self::MAX_FILES) { return 'A lesson can hold up to ' . self::MAX_FILES . ' files.'; }
        $r = Uploads::store($f, self::uploadMap()); if (is_string($r)) { return $r; }
        $ext = strtolower(pathinfo($r['original'], PATHINFO_EXTENSION)); $kind = TRAIN_UPLOAD_ALLOWED[$ext][1] ?? 'pdf';
        Database::insert('training_files', ['lesson_id' => $lessonId, 'kind' => $kind, 'original_name' => $r['original'], 'stored_name' => $r['stored'], 'mime_type' => $r['mime'], 'size_bytes' => $r['size'], 'uploaded_by' => $uid]);
        AuditService::log('training.file_add', 'lesson', (string)$lessonId, $r['original']); return null;
    }
    public static function deleteFile(int $fileId): ?int {
        $f = Database::one('SELECT * FROM training_files WHERE id=?', [$fileId]); if (!$f) { return null; }
        Database::exec('DELETE FROM training_files WHERE id=?', [$fileId]); @unlink(ITOMS_ROOT . '/storage/private_uploads/' . basename($f['stored_name']));
        AuditService::log('training.file_delete', 'lesson', (string)$f['lesson_id'], $f['original_name']); return (int)$f['lesson_id'];
    }
    // ---------- progress
    public static function touch(int $uid, int $lessonId): void {
        Database::exec('INSERT INTO training_progress (user_id, lesson_id, status) VALUES (?,?,"in_progress") ON DUPLICATE KEY UPDATE last_accessed_at=UTC_TIMESTAMP()', [$uid, $lessonId]);
    }
    public static function setDone(int $uid, int $lessonId, bool $done): void {
        Database::exec('INSERT INTO training_progress (user_id, lesson_id, status, completed_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status), completed_at=VALUES(completed_at), last_accessed_at=UTC_TIMESTAMP()',
            [$uid, $lessonId, $done ? 'completed' : 'in_progress', $done ? now_utc() : null]);
    }
    public static function progressOf(int $uid, int $lessonId): ?array { return Database::one('SELECT * FROM training_progress WHERE user_id=? AND lesson_id=?', [$uid, $lessonId]) ?: null; }
    // ---------- management views
    public static function stats(): array {
        return ['lessons' => (int)Database::val('SELECT COUNT(*) FROM training_lessons'), 'published' => (int)Database::val('SELECT COUNT(*) FROM training_lessons WHERE status="published"'),
            'learners' => (int)Database::val('SELECT COUNT(DISTINCT user_id) FROM training_progress'), 'completions' => (int)Database::val('SELECT COUNT(*) FROM training_progress WHERE status="completed"'),
            'active_users' => (int)Database::val('SELECT COUNT(*) FROM users WHERE status="active"')];
    }
    /** @return array{0:string,1:array} where-clause and params for the progress report filters */
    public static function progressFilter(array $in): array {
        $w = ['1=1']; $p = [];
        if ((int)($in['user'] ?? 0)) { $w[] = 'u.id=?'; $p[] = (int)$in['user']; }
        if ((int)($in['department'] ?? 0)) { $w[] = 'u.department_id=?'; $p[] = (int)$in['department']; }
        if ((int)($in['lesson'] ?? 0)) { $w[] = 'l.id=?'; $p[] = (int)$in['lesson']; }
        if (in_array($in['status'] ?? '', ['in_progress', 'completed'], true)) { $w[] = 'p.status=?'; $p[] = $in['status']; }
        return [implode(' AND ', $w), $p];
    }
    public static function progressRows(array $in, int $limit = 0, int $offset = 0): array {
        [$w, $p] = self::progressFilter($in);
        return Database::all('SELECT u.full_name, u.email, d.name department, l.title lesson, p.status, p.started_at, p.completed_at, p.last_accessed_at FROM training_progress p JOIN users u ON u.id=p.user_id JOIN training_lessons l ON l.id=p.lesson_id LEFT JOIN departments d ON d.id=u.department_id WHERE ' . $w . ' ORDER BY p.last_accessed_at DESC, u.full_name' . ($limit ? " LIMIT $limit OFFSET $offset" : ''), $p);
    }
    public static function progressCount(array $in): int { [$w, $p] = self::progressFilter($in); return (int)Database::val('SELECT COUNT(*) FROM training_progress p JOIN users u ON u.id=p.user_id JOIN training_lessons l ON l.id=p.lesson_id WHERE ' . $w, $p); }
    // ---------- cleanup of the old external-link hub
    const OLD_TABLES = ['learning_certificates', 'learning_requests', 'learning_reports', 'learning_feedback', 'learning_favorites', 'learning_progress', 'learning_resources', 'learning_platforms'];
    public static function oldCounts(): array { $o = []; foreach (self::OLD_TABLES as $t) { $o[$t] = (int)Database::val("SELECT COUNT(*) FROM $t"); } return $o; }
    /**
     * Archives every old row (a JSON backup file in storage/backups plus rows in learning_cleanup_archive), then deletes them.
     * Users, tickets, assets and the shared category list are not touched, except categories that were only sample content and are not used by a lesson.
     * @return array|string summary, or an error message (nothing is deleted when the backup cannot be written)
     */
    public static function cleanupOld(int $uid): array|string {
        $batch = gmdate('Ymd-His'); $dir = ITOMS_ROOT . '/storage/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) { return 'The backups folder is not writable, so nothing was removed.'; }
        $dump = []; foreach (self::OLD_TABLES as $t) { $dump[$t] = Database::all("SELECT * FROM $t"); }
        $dump['learning_categories_sample'] = Database::all('SELECT * FROM learning_categories WHERE is_sample=1');
        $file = "$dir/learning-cleanup-$batch.json.gz";
        $json = json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || @file_put_contents($file, gzencode($json, 6)) === false) { return 'The backup file could not be written, so nothing was removed.'; }
        $before = self::oldCounts();
        Database::transaction(function () use ($dump, $batch, $uid) {
            foreach ($dump as $t => $rows) { Database::insert('learning_cleanup_archive', ['batch' => $batch, 'table_name' => $t, 'row_count' => count($rows), 'rows_json' => json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'archived_by' => $uid]); }
            foreach (self::OLD_TABLES as $t) { Database::exec("DELETE FROM $t"); }
            Database::exec('DELETE FROM learning_categories WHERE is_sample=1 AND id NOT IN (SELECT category_id FROM training_lessons WHERE category_id IS NOT NULL)');
        });
        AuditService::log('training.cleanup_old', 'learning', $batch, json_encode($before));
        return ['batch' => $batch, 'file' => basename($file), 'removed' => $before];
    }
}
