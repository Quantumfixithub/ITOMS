<?php
namespace ITOMS;
class KnowledgeController extends Controller {
    private function load(int $id): array { $a = Article::find($id); if (!$a || !KnowledgeService::canView($a)) { Response::abort(404, 'Article not found.'); } return $a; }
    private function cats(): array { return Database::all('SELECT c.id, IF(p.name IS NULL, c.name, CONCAT(p.name," › ",c.name)) name FROM kb_categories c LEFT JOIN kb_categories p ON p.id=c.parent_id ORDER BY name'); }
    public function index(): void {
        if (Auth::can('knowledge.publish')) { KnowledgeService::reviewAlerts(); }
        $w = [KnowledgeService::visibleWhere()]; $p = []; $q = $this->in('q');
        if ($q !== '') { $w[] = '(a.title LIKE ? OR a.problem LIKE ? OR a.symptoms LIKE ? OR a.solution LIKE ? OR EXISTS (SELECT 1 FROM kb_article_tags x JOIN kb_tags t ON t.id=x.tag_id WHERE x.article_id=a.id AND t.name LIKE ?))'; $l = '%' . addcslashes($q, '%_') . '%'; array_push($p, $l, $l, $l, $l, $l); }
        if ($this->in('category') !== '') { $w[] = '(a.category_id=? OR a.category_id IN (SELECT id FROM kb_categories WHERE parent_id=?))'; array_push($p, (int)$this->in('category'), (int)$this->in('category')); }
        if ($this->in('tag') !== '') { $w[] = 'EXISTS (SELECT 1 FROM kb_article_tags x JOIN kb_tags t ON t.id=x.tag_id WHERE x.article_id=a.id AND t.name=?)'; $p[] = $this->in('tag'); }
        if (Auth::can('knowledge.create')) { $s = $this->in('status'); if (isset(KB_STATUSES[$s])) { $w[] = 'a.status=?'; $p[] = $s; } elseif (!Auth::can('knowledge.publish')) { $w[] = '(a.status="published" OR a.author_id=' . (int)Auth::id() . ')'; } }
        if ($this->in('review') === 'due' && Auth::can('knowledge.publish')) { $w[] = 'a.status="published" AND (a.review_due_at<=DATE_ADD(UTC_DATE(), INTERVAL 14 DAY) OR (a.expires_at IS NOT NULL AND a.expires_at<=UTC_DATE()))'; }
        if ($this->in('sample') === '1') { $w[] = 'a.is_sample=1'; }
        $where = implode(' AND ', $w); $pg = paginate((int)Database::val("SELECT COUNT(*) FROM kb_articles a WHERE $where", $p), $this->page(), 12);
        $rows = Database::all("SELECT a.id,a.title,a.status,a.visibility,a.updated_at,a.helpful_count,a.problem,a.featured,a.is_sample,a.view_count,c.name category, u.full_name author FROM kb_articles a LEFT JOIN kb_categories c ON c.id=a.category_id JOIN users u ON u.id=a.author_id WHERE $where ORDER BY a.updated_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $filtered = $q !== '' || $this->in('category') !== '' || $this->in('tag') !== '' || $this->in('status') !== '' || $this->in('review') !== '' || $this->in('sample') !== '';
        if ($q !== '') { KnowledgeService::logSearch($q, (int)$pg['total']); }
        $vis = KnowledgeService::visibleWhere(); $pub = ' AND a.status="published"'; $sel = 'SELECT a.id,a.title,a.problem,a.view_count,a.helpful_count,a.is_sample,c.name category FROM kb_articles a LEFT JOIN kb_categories c ON c.id=a.category_id WHERE ';
        $home = $filtered ? ['featured' => [], 'popular' => [], 'recent' => []] : ['featured' => Database::all($sel . $vis . $pub . ' AND a.featured=1 ORDER BY a.title LIMIT 6'), 'popular' => Database::all($sel . $vis . $pub . ' AND (a.view_count>0 OR a.helpful_count>0) ORDER BY a.view_count DESC, a.helpful_count DESC LIMIT 5'), 'recent' => Database::all($sel . $vis . $pub . ' ORDER BY COALESCE(a.published_at,a.updated_at) DESC LIMIT 5')];
        $this->view('knowledge/index', ['home' => $home, 'filtered' => $filtered, 'rows' => $rows, 'pg' => $pg, 'cats' => $this->cats(), 'tags' => Database::all('SELECT t.name, COUNT(*) n FROM kb_tags t JOIN kb_article_tags x ON x.tag_id=t.id JOIN kb_articles a ON a.id=x.article_id AND a.status="published" GROUP BY t.id ORDER BY n DESC LIMIT 14')]);
    }
    public function create(): void { $this->view('knowledge/form', ['a' => null, 'cats' => $this->cats(), 'tags' => '']); }
    private function rules(): array { return ['title' => 'required|max:190', 'category_id' => 'int', 'visibility' => 'required|in:everyone,it_staff', 'problem' => 'max:8000', 'symptoms' => 'max:8000', 'causes' => 'max:8000', 'requirements' => 'max:8000', 'troubleshooting' => 'max:8000', 'solution' => 'required|max:12000', 'verification' => 'max:8000', 'resources' => 'max:8000']; }
    private function tags(): array { return array_values(array_filter(array_map(fn($t) => mb_substr(strtolower(trim(preg_replace('/[^\w\- ]/u', '', $t))), 0, 40), explode(',', (string)($_POST['tags'] ?? ''))))); }
    public function store(): void {
        $d = $this->validate($this->rules(), '/knowledge/new'); $r = KnowledgeService::save(null, $d + array_fill_keys(KnowledgeService::FIELDS, ''), $this->tags());
        if (is_string($r)) { flash('error', $r); Response::redirect('/knowledge/new'); }
        flash('success', 'Draft saved. Submit it for review when it is ready.'); Response::redirect("/knowledge/$r");
    }
    public function show(string $id): void {
        $a = $this->load((int)$id);
        if ($a['status'] === 'published') { Database::exec('UPDATE kb_articles SET view_count=view_count+1 WHERE id=?', [$a['id']]); }
        $this->view('knowledge/show', ['a' => $a, 'author' => Database::val('SELECT full_name FROM users WHERE id=?', [$a['author_id']]), 'category' => $a['category_id'] ? Database::val('SELECT name FROM kb_categories WHERE id=?', [$a['category_id']]) : null,
            'tags' => array_column(Database::all('SELECT t.name FROM kb_tags t JOIN kb_article_tags x ON x.tag_id=t.id WHERE x.article_id=?', [$a['id']]), 'name'), 'related' => KnowledgeService::related($a),
            'versions' => Auth::can('knowledge.create') ? Database::all('SELECT v.version, v.created_at, u.full_name FROM kb_versions v LEFT JOIN users u ON u.id=v.edited_by WHERE v.article_id=? ORDER BY v.version DESC', [$a['id']]) : [],
            'linked' => Auth::can('tickets.view_all') ? Database::all('SELECT id, reference FROM tickets WHERE kb_article_id=? LIMIT 8', [$a['id']]) : [],
            'atts' => Database::all('SELECT id, original_name, size_bytes FROM kb_attachments WHERE article_id=?', [$a['id']]), 'myfb' => Database::one('SELECT helpful FROM kb_feedback WHERE article_id=? AND user_id=?', [$a['id'], Auth::id()])]);
    }
    public function edit(string $id): void {
        $a = $this->load((int)$id); if ((int)$a['author_id'] !== Auth::id() && !Auth::can('knowledge.publish')) { Response::abort(403, 'You can only edit your own articles.'); }
        $this->view('knowledge/form', ['a' => $a, 'cats' => $this->cats(), 'tags' => implode(', ', array_column(Database::all('SELECT t.name FROM kb_tags t JOIN kb_article_tags x ON x.tag_id=t.id WHERE x.article_id=?', [$a['id']]), 'name'))]);
    }
    public function update(string $id): void {
        $this->load((int)$id); $d = $this->validate($this->rules(), "/knowledge/$id/edit"); $d['version'] = (int)($_POST['version'] ?? 0);
        $r = KnowledgeService::save((int)$id, $d + array_fill_keys(KnowledgeService::FIELDS, ''), $this->tags());
        $this->result(is_string($r) ? $r : null, 'Article saved.', "/knowledge/$id");
    }
    public function status(string $id): void { $this->load((int)$id); $this->result(KnowledgeService::setStatus((int)$id, (string)($_POST['to'] ?? '')), 'Status updated.', "/knowledge/$id"); }
    public function feedback(string $id): void {
        $a = $this->load((int)$id); if ($a['status'] !== 'published') { Response::abort(404); }
        $h = ($_POST['helpful'] ?? '') === '1' ? 1 : 0;
        Database::transaction(function () use ($a, $h) {
            $old = Database::one('SELECT helpful FROM kb_feedback WHERE article_id=? AND user_id=?', [$a['id'], Auth::id()]);
            if ($old) { Database::exec('UPDATE kb_articles SET helpful_count=helpful_count-?, unhelpful_count=unhelpful_count-? WHERE id=?', [$old['helpful'], 1 - $old['helpful'], $a['id']]); }
            Database::exec('REPLACE INTO kb_feedback (article_id,user_id,helpful,comment) VALUES (?,?,?,?)', [$a['id'], Auth::id(), $h, mb_substr((string)($_POST['comment'] ?? ''), 0, 500) ?: null]);
            Database::exec('UPDATE kb_articles SET helpful_count=helpful_count+?, unhelpful_count=unhelpful_count+? WHERE id=?', [$h, 1 - $h, $a['id']]);
        });
        flash('success', 'Thanks for the feedback.'); Response::redirect("/knowledge/$id");
    }

    public function suggest(): void {
        $q = trim((string)($_GET['q'] ?? '')); if (mb_strlen($q) < 2) { $this->json(['items' => []]); }
        $l = addcslashes($q, '%_') . '%'; $l2 = '%' . addcslashes($q, '%_') . '%';
        $rows = Database::all('SELECT a.id, a.title FROM kb_articles a WHERE ' . KnowledgeService::visibleWhere() . ' AND a.status="published" AND (a.title LIKE ? OR a.title LIKE ?) ORDER BY a.title LIKE ? DESC, a.view_count DESC LIMIT 6', [$l, $l2, $l]);
        $this->json(['items' => $rows]);
    }
    public function feature(string $id): void { $this->load((int)$id); $on = ($_POST['on'] ?? '1') === '1'; $this->result(KnowledgeService::setFeatured((int)$id, $on), $on ? 'Article featured.' : 'Article un-featured.', "/knowledge/$id"); }
    public function review(string $id): void { $this->load((int)$id); $this->result(KnowledgeService::markReviewed((int)$id), 'Marked as reviewed. Next review date set.', "/knowledge/$id"); }
    public function attach(string $id): void {
        $a = $this->load((int)$id); if ((int)$a['author_id'] !== Auth::id() && !Auth::can('knowledge.publish')) { Response::abort(403); }
        $this->result(KnowledgeService::attach((int)$a['id'], $_FILES['file'] ?? []), 'File attached.', "/knowledge/$id");
    }
    public function attachment(string $id): void {
        $f = Database::one('SELECT * FROM kb_attachments WHERE id=?', [(int)$id]); if (!$f) { Response::abort(404); }
        $this->load((int)$f['article_id']); // same visibility rules as the article itself
        Uploads::send($f['stored_name'], $f['mime_type'], $f['original_name']);
    }
    public function samples(): void { $this->view('knowledge/samples', ['c' => KbSampleService::counts()]); }
    public function loadSamples(): void { [$a, $s] = KbSampleService::load((int)Auth::id()); flash('success', "$a sample article" . ($a === 1 ? '' : 's') . " added" . ($s ? ", $s already there." : '.')); Response::redirect('/admin/knowledge-samples'); }
    public function removeSamples(): void { [$n, $k] = KbSampleService::removeUntouched((int)Auth::id()); flash('success', "$n untouched sample article" . ($n === 1 ? '' : 's') . ' removed.' . ($k ? " $k kept because they were edited, rated or featured." : '')); Response::redirect('/admin/knowledge-samples'); }
}
