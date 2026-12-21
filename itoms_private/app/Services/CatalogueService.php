<?php
namespace ITOMS;
/** Service catalogue: a standard request is a ticket with the right questions asked up front. */
class CatalogueService {
    public static function find(int $id): ?array { return Database::one('SELECT i.*, c.name AS category_name FROM catalogue_items i JOIN ticket_categories c ON c.id=i.ticket_category_id WHERE i.id=?', [$id]); }
    public static function prompts(array $item): array { return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$item['prompts'])), fn($l) => $l !== '')); }
    public static function save(?int $id, array $d): int|string {
        $name = trim((string)($d['name'] ?? '')); if ($name === '' || mb_strlen($name) > 120) { return 'Give the item a name of up to 120 characters.'; }
        $grp = trim((string)($d['grp'] ?? '')) ?: 'General'; if (mb_strlen($grp) > 80) { return 'The group name is too long.'; }
        $desc = trim((string)($d['description'] ?? '')); if (mb_strlen($desc) > 2000) { return 'The description is too long.'; }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($d['prompts'] ?? ''))), fn($l) => $l !== ''));
        if (count($lines) > 8) { return 'Ask 8 questions at most.'; } foreach ($lines as $l) { if (mb_strlen($l) > 150) { return 'Keep each question under 150 characters.'; } }
        $days = (string)($d['expected_days'] ?? ''); if ($days !== '' && (!ctype_digit($days) || (int)$days < 1 || (int)$days > 90)) { return 'Expected days must be 1 to 90, or empty.'; }
        $cat = (int)($d['ticket_category_id'] ?? 0); if (!Database::val('SELECT 1 FROM ticket_categories WHERE id=?', [$cat])) { return 'Choose the ticket category these requests go to.'; }
        $pri = (string)($d['priority'] ?? 'medium'); if (!isset(TICKET_PRIORITIES[$pri])) { return 'Choose a priority from the list.'; }
        $row = ['name' => $name, 'grp' => $grp, 'description' => $desc === '' ? null : $desc, 'prompts' => implode("\n", $lines) ?: null, 'expected_days' => $days === '' ? null : (int)$days, 'ticket_category_id' => $cat, 'priority' => $pri, 'sort_order' => max(0, min(9999, (int)($d['sort_order'] ?? 100)))];
        if ($id === null) { $id = Database::insert('catalogue_items', $row); AuditService::log('catalogue.create', 'catalogue', (string)$id, $name); }
        else { if (!self::find($id)) { return 'Item not found.'; } Database::update('catalogue_items', $row, 'id=?', [$id]); AuditService::log('catalogue.update', 'catalogue', (string)$id, $name); }
        return $id;
    }
    public static function toggle(int $id): ?string { $i = self::find($id); if (!$i) { return 'Item not found.'; } Database::update('catalogue_items', ['active' => $i['active'] ? 0 : 1], 'id=?', [$id]); AuditService::log('catalogue.toggle', 'catalogue', (string)$id, $i['name']); return null; }
    public static function delete(int $id): ?string { $i = self::find($id); if (!$i) { return 'Item not found.'; } Database::exec('DELETE FROM catalogue_items WHERE id=?', [$id]); AuditService::log('catalogue.delete', 'catalogue', (string)$id, $i['name']); return null; }
    /** @return array|string the created ticket or an error */
    public static function request(int $itemId, array $answers, string $extra, int $uid): array|string {
        $i = self::find($itemId); if (!$i || !$i['active']) { return 'That item is not available.'; }
        $body = "Service request: {$i['name']}\n"; $qs = self::prompts($i);
        foreach ($qs as $n => $q) { $a = trim((string)($answers[$n] ?? '')); if ($a === '') { return 'Please answer: ' . $q; } if (mb_strlen($a) > 1000) { return 'Your answer to "' . mb_substr($q, 0, 60) . '" is too long (1000 characters at most).'; } $body .= "\n$q\n$a\n"; }
        $extra = trim($extra); if (mb_strlen($extra) > 2000) { return 'The extra details are too long (2000 characters at most).'; } if ($extra !== '') { $body .= "\nAnything else\n$extra\n"; }
        if ($i['expected_days']) { $body .= "\nTarget: " . (int)$i['expected_days'] . ' working day(s).'; }
        $t = TicketService::create(['subject' => 'Request: ' . $i['name'], 'description' => $body, 'category_id' => $i['ticket_category_id'], 'priority' => $i['priority'], 'asset_id' => '', 'service_id' => '', 'kb_article_id' => ''], $uid);
        Database::exec('INSERT IGNORE INTO catalogue_requests (ticket_id, item_id, item_name) VALUES (?,?,?)', [$t['id'], $i['id'], $i['name']]); return $t;
    }
}
