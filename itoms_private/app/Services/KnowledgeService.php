<?php
namespace ITOMS;
class KnowledgeService {
    const FIELDS = ['problem', 'symptoms', 'causes', 'requirements', 'troubleshooting', 'solution', 'verification', 'resources'];
    public static function slug(string $title): string {
        $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $title) ?: $title)), '-') ?: 'article';
        $base = substr($s, 0, 150); $i = 1; $c = $base;
        while (Database::val('SELECT 1 FROM kb_articles WHERE slug=?', [$c])) { $c = $base . '-' . (++$i); }
        return $c;
    }
    public static function visibleWhere(): string {
        $w = Auth::can('knowledge.view_internal') ? '1=1' : 'a.visibility="everyone"';
        return Auth::can('knowledge.create') ? $w . ' AND (a.status<>"archived" OR 1=1)' : $w . ' AND a.status="published"';
    }
    public static function canView(array $a): bool {
        if ($a['visibility'] === 'it_staff' && !Auth::can('knowledge.view_internal')) { return false; }
        return $a['status'] === 'published' || (Auth::can('knowledge.create') && ((int)$a['author_id'] === Auth::id() || Auth::can('knowledge.publish')));
    }
    public static function save(?int $id, array $d, array $tags): int|string {
        return Database::transaction(function () use ($id, $d, $tags) {
            $fields = ['title' => $d['title'], 'category_id' => $d['category_id'] ?: null, 'visibility' => $d['visibility']];
            foreach (self::FIELDS as $f) { $fields[$f] = $d[$f] ?? null; }
            if ($id === null) {
                $fields += ['slug' => self::slug($d['title']), 'author_id' => Auth::id(), 'status' => 'draft'];
                $id = Database::insert('kb_articles', $fields);
                AuditService::log('kb.create', 'article', (string)$id, $d['title']);
            } else {
                $a = Database::one('SELECT * FROM kb_articles WHERE id=? FOR UPDATE', [$id]); if (!$a) { return 'Article not found.'; }
                if ((int)$a['author_id'] !== Auth::id() && !Auth::can('knowledge.publish')) { return 'You can only edit your own articles.'; }
                if ((int)($d['version'] ?? 0) !== (int)$a['version']) { return 'Someone else edited this article. Reload to see the latest version.'; }
                $fields['version'] = $a['version'] + 1;
                if ($a['status'] === 'published' && !Auth::can('knowledge.publish')) { $fields['status'] = 'in_review'; } // edits to live articles need re-approval
                Database::update('kb_articles', $fields, 'id=?', [$id]); AuditService::log('kb.update', 'article', (string)$id);
            }
            $cur = Database::one('SELECT * FROM kb_articles WHERE id=?', [$id]);
            Database::insert('kb_versions', ['article_id' => $id, 'version' => $cur['version'], 'snapshot' => json_encode(array_intersect_key($cur, array_flip(array_merge(['title', 'category_id', 'visibility', 'status'], self::FIELDS)))), 'edited_by' => Auth::id()]);
            Database::exec('DELETE FROM kb_article_tags WHERE article_id=?', [$id]);
            foreach (array_slice(array_unique($tags), 0, 8) as $t) {
                Database::exec('INSERT IGNORE INTO kb_tags (name) VALUES (?)', [$t]);
                Database::exec('INSERT IGNORE INTO kb_article_tags (article_id, tag_id) SELECT ?, id FROM kb_tags WHERE name=?', [$id, $t]);
            }
            return $id;
        });
    }
    public static function setStatus(int $id, string $to): ?string {
        $a = Database::one('SELECT * FROM kb_articles WHERE id=?', [$id]); if (!$a) { return 'Article not found.'; }
        $publisher = Auth::can('knowledge.publish');
        if (in_array($to, ['published', 'archived'], true) && !$publisher) { return 'Only publishers can do that.'; }
        if ($to === 'in_review' && (int)$a['author_id'] !== Auth::id() && !$publisher) { return 'Not your article.'; }
        if (!in_array($to, ['draft', 'in_review', 'published', 'archived'], true)) { return 'Invalid status.'; }
        $u = ['status' => $to];
        if ($to === 'published') { $u += ['published_at' => now_utc(), 'approved_by' => Auth::id()]; if (!$a['review_due_at']) { $u['review_due_at'] = self::nextReview(); } }
        Database::update('kb_articles', $u, 'id=?', [$id]); AuditService::log('kb.' . $to, 'article', (string)$id);
        if ($to === 'in_review') { NotificationService::notifyPermission('knowledge.publish', 'Article awaiting review', $a['title'], "/knowledge/$id", Auth::id()); }
        if ($to === 'published' && (int)$a['author_id'] !== Auth::id()) { NotificationService::notify((int)$a['author_id'], 'Your article was published', $a['title'], "/knowledge/$id"); }
        return null;
    }
    public static function related(array $a, int $limit = 4): array {
        return Database::all('SELECT DISTINCT a2.id, a2.title FROM kb_articles a2 LEFT JOIN kb_article_tags t2 ON t2.article_id=a2.id WHERE a2.id<>? AND a2.status="published" AND (a2.visibility="everyone" OR ?) AND (a2.category_id<=>? OR t2.tag_id IN (SELECT tag_id FROM kb_article_tags WHERE article_id=?)) LIMIT ' . (int)$limit, [$a['id'], Auth::can('knowledge.view_internal') ? 1 : 0, $a['category_id'], $a['id']]);
    }

    public static function nextReview(): string { $m = max(1, min(60, (int)Database::setting('kb_review_months', 6))); return gmdate('Y-m-d', strtotime("+$m months")); }
    public static function markReviewed(int $id): ?string {
        $a = Database::one('SELECT * FROM kb_articles WHERE id=?', [$id]); if (!$a) { return 'Article not found.'; } if ($a['status'] !== 'published') { return 'Only published articles are reviewed.'; }
        Database::update('kb_articles', ['reviewed_at' => now_utc(), 'reviewed_by' => Auth::id(), 'review_due_at' => self::nextReview()], 'id=?', [$id]);
        AuditService::log('kb.reviewed', 'article', (string)$id); return null;
    }
    public static function setFeatured(int $id, bool $on): ?string {
        $a = Database::one('SELECT status FROM kb_articles WHERE id=?', [$id]); if (!$a) { return 'Article not found.'; } if ($on && $a['status'] !== 'published') { return 'Only published articles can be featured.'; }
        if ($on && (int)Database::val('SELECT COUNT(*) FROM kb_articles WHERE featured=1 AND id<>?', [$id]) >= 6) { return 'Six articles are already featured. Un-feature one first.'; }
        Database::update('kb_articles', ['featured' => $on ? 1 : 0], 'id=?', [$id]); AuditService::log($on ? 'kb.feature' : 'kb.unfeature', 'article', (string)$id); return null;
    }
    public static function attach(int $id, array $file): ?string {
        $r = Uploads::store($file); if (is_string($r)) { return $r; }
        Database::insert('kb_attachments', ['article_id' => $id, 'original_name' => $r['original'], 'stored_name' => $r['stored'], 'mime_type' => $r['mime'], 'size_bytes' => $r['size'], 'uploaded_by' => Auth::id()]); return null;
    }
    public static function logSearch(string $q, int $n): void {
        $q = mb_strtolower(trim($q)); if (mb_strlen($q) < 3) { return; }
        Database::insert('kb_search_log', ['term' => mb_substr($q, 0, 120), 'result_count' => $n]);
        if (random_int(1, 50) === 1) { Database::exec('DELETE FROM kb_search_log WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 180 DAY)'); } // keep the log small on shared hosting
    }
    /** Once a day, tell publishers which articles are due for review or have passed their expiry date. */
    public static function reviewAlerts(): void {
        $today = gmdate('Y-m-d'); if (Database::setting('last_kb_alerts', '') === $today) { return; }
        if (Database::exec('INSERT INTO settings (`key`,`value`) VALUES ("last_kb_alerts", ?) ON DUPLICATE KEY UPDATE `value`=IF(`value`=VALUES(`value`), `value`, VALUES(`value`))', [$today]) === 0) { return; }
        $due = (int)Database::val('SELECT COUNT(*) FROM kb_articles WHERE status="published" AND (review_due_at<=DATE_ADD(UTC_DATE(), INTERVAL 14 DAY) OR (expires_at IS NOT NULL AND expires_at<=UTC_DATE()))');
        if ($due) { NotificationService::notifyPermission('knowledge.publish', "$due knowledge article" . ($due === 1 ? '' : 's') . ' need review', 'Open the knowledge base and filter by "Needs review".', '/knowledge?review=due'); }
    }
}
