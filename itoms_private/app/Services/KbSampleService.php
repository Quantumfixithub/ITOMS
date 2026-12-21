<?php
namespace ITOMS;
/**
 * Optional starter articles. They are generic IT how-tos, clearly flagged "Sample" in the app, and contain no organisation-specific policy.
 * Loading is idempotent (matched on sample_key). Removal only deletes samples nobody has edited.
 */
class KbSampleService {
    public const CATEGORIES = ['Computers & hardware', 'Network & Wi-Fi', 'Email & accounts', 'Software & applications', 'Cybersecurity', 'Printers & scanners', 'Servers & infrastructure', 'Employee procedures', 'Technician procedures'];
    public static function all(): array {
        $out = [];
        foreach (glob(ITOMS_ROOT . '/database/seeds/kb/*.php') ?: [] as $f) { foreach (require $f as $a) { $out[] = $a; } }
        return $out;
    }
    public static function counts(): array {
        return ['available' => count(self::all()), 'loaded' => (int)Database::val('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1'), 'untouched' => (int)Database::val('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1 AND version=1')];
    }
    public static function load(int $by): array {
        $added = 0; $skipped = 0;
        Database::transaction(function () use ($by, &$added, &$skipped) {
            $cat = [];
            foreach (self::CATEGORIES as $c) {
                $id = Database::val('SELECT id FROM kb_categories WHERE name=? AND parent_id IS NULL', [$c]);
                $cat[$c] = $id ? (int)$id : Database::insert('kb_categories', ['name' => $c]);
            }
            foreach (self::all() as $a) {
                if (Database::val('SELECT 1 FROM kb_articles WHERE sample_key=?', [$a['key']])) { $skipped++; continue; }
                $row = ['slug' => KnowledgeService::slug($a['title']), 'title' => $a['title'], 'category_id' => $cat[$a['cat']] ?? null, 'status' => 'published', 'visibility' => $a['visibility'] ?? 'everyone', 'author_id' => $by, 'approved_by' => $by,
                    'published_at' => now_utc(), 'review_due_at' => KnowledgeService::nextReview(), 'is_sample' => 1, 'sample_key' => $a['key'], 'featured' => 0];
                foreach (KnowledgeService::FIELDS as $f) { $row[$f] = $a[$f] ?? null; }
                $id = Database::insert('kb_articles', $row);
                Database::insert('kb_versions', ['article_id' => $id, 'version' => 1, 'snapshot' => json_encode(array_intersect_key($row, array_flip(array_merge(['title', 'category_id', 'visibility', 'status'], KnowledgeService::FIELDS)))), 'edited_by' => $by]);
                foreach (array_slice($a['tags'] ?? [], 0, 8) as $t) {
                    Database::exec('INSERT IGNORE INTO kb_tags (name) VALUES (?)', [$t]); Database::exec('INSERT IGNORE INTO kb_article_tags (article_id, tag_id) SELECT ?, id FROM kb_tags WHERE name=?', [$id, $t]);
                }
                $added++;
            }
            AuditService::log('kb.samples_load', 'article', null, "$added added, $skipped already present", $by);
        });
        return [$added, $skipped];
    }
    public static function removeUntouched(int $by): array {
        $n = Database::exec('DELETE FROM kb_articles WHERE is_sample=1 AND version=1 AND helpful_count=0 AND unhelpful_count=0 AND featured=0');
        $kept = (int)Database::val('SELECT COUNT(*) FROM kb_articles WHERE is_sample=1');
        AuditService::log('kb.samples_remove', 'article', null, "$n removed, $kept kept", $by); return [$n, $kept];
    }
}
