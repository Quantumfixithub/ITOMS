<?php
namespace ITOMS;
/** Training Centre. Employees read lessons and track their own progress. Editors and administrators maintain the lessons. */
class LearningController extends Controller {
    private function load(string $id): array { $l = LearningService::find((int)$id); if (!$l) { Response::abort(404, 'Lesson not found.'); } return $l; }
    private function editable(string $id): array { $l = $this->load($id); if (!LearningService::canEdit($l)) { Response::abort(403, 'You cannot change this lesson.'); } return $l; }
    private function lookups(): array {
        return ['cats' => Database::all('SELECT id,name FROM learning_categories ORDER BY sort_order, name'), 'depts' => Database::all('SELECT id,name FROM departments ORDER BY name')];
    }
    private function data(): array { $d = []; foreach (['title', 'summary', 'body', 'category_id', 'department_id', 'video_url', 'duration_minutes', 'tags', 'steps', 'faqs'] as $k) { $d[$k] = $_POST[$k] ?? ''; } return $d; }

    public function index(): void {
        $uid = (int)Auth::id(); $w = [LearningService::visibleWhere(), 'l.status="published"']; $p = [];
        $q = trim((string)$this->in('q'));
        if ($q !== '') { $like = '%' . addcslashes($q, '%_') . '%'; $w[] = '(l.title LIKE ? OR l.summary LIKE ? OR l.tags LIKE ? OR l.body LIKE ?)'; array_push($p, $like, $like, $like, $like); }
        $cat = (int)$this->in('category'); if ($cat) { $w[] = 'l.category_id=?'; $p[] = $cat; }
        $where = implode(' AND ', $w);
        $pg = paginate((int)Database::val("SELECT COUNT(*) FROM training_lessons l WHERE $where", $p), $this->page(), 18);
        $rows = Database::all("SELECT l.id,l.title,l.summary,l.featured,l.duration_minutes,c.name category,tp.status pstatus FROM training_lessons l LEFT JOIN learning_categories c ON c.id=l.category_id LEFT JOIN training_progress tp ON tp.lesson_id=l.id AND tp.user_id=$uid WHERE $where ORDER BY l.featured DESC, l.sort_order, l.id LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
        $filtered = $q !== '' || $cat;
        $resume = $filtered ? [] : Database::all('SELECT l.id,l.title FROM training_progress tp JOIN training_lessons l ON l.id=tp.lesson_id WHERE tp.user_id=? AND tp.status="in_progress" AND ' . LearningService::visibleWhere() . ' AND l.status="published" ORDER BY tp.last_accessed_at DESC LIMIT 5', [$uid]);
        $done = (int)Database::val('SELECT COUNT(*) FROM training_progress tp JOIN training_lessons l ON l.id=tp.lesson_id WHERE tp.user_id=? AND tp.status="completed" AND l.status="published"', [$uid]);
        $total = (int)Database::val('SELECT COUNT(*) FROM training_lessons l WHERE l.status="published" AND ' . LearningService::visibleWhere());
        $this->view('learning/index', ['rows' => $rows, 'pg' => $pg, 'q' => $q, 'cat' => $cat, 'resume' => $resume, 'done' => $done, 'total' => $total] + $this->lookups());
    }
    public function mine(): void {
        $uid = (int)Auth::id(); $vis = LearningService::visibleWhere();
        $rows = Database::all("SELECT l.id,l.title,l.status lstatus,tp.status,tp.started_at,tp.completed_at,tp.last_accessed_at FROM training_progress tp JOIN training_lessons l ON l.id=tp.lesson_id WHERE tp.user_id=? AND $vis ORDER BY tp.last_accessed_at DESC", [$uid]);
        $todo = Database::all("SELECT l.id,l.title FROM training_lessons l WHERE l.status='published' AND $vis AND l.id NOT IN (SELECT lesson_id FROM training_progress WHERE user_id=?) ORDER BY l.featured DESC, l.sort_order, l.id LIMIT 12", [$uid]);
        $this->view('learning/mine', ['rows' => $rows, 'todo' => $todo]);
    }
    public function show(string $id): void {
        $l = $this->load($id); $uid = (int)Auth::id();
        if ($l['status'] === 'published') { LearningService::touch($uid, (int)$l['id']); }
        $this->view('learning/show', ['l' => $l, 'steps' => LearningService::steps((int)$l['id']), 'faqs' => LearningService::faqs((int)$l['id']), 'files' => LearningService::files((int)$l['id']),
            'prog' => LearningService::progressOf($uid, (int)$l['id']), 'cat' => $l['category_id'] ? Database::val('SELECT name FROM learning_categories WHERE id=?', [$l['category_id']]) : null,
            'dept' => $l['department_id'] ? Database::val('SELECT name FROM departments WHERE id=?', [$l['department_id']]) : null, 'canEdit' => LearningService::canEdit($l)]);
    }
    public function file(string $id): void {
        $f = Database::one('SELECT * FROM training_files WHERE id=?', [(int)$id]); if (!$f) { Response::abort(404); }
        $this->load((string)$f['lesson_id']); // same visibility as the lesson
        Uploads::send($f['stored_name'], $f['mime_type'], $f['original_name']);
    }
    public function create(): void { $this->view('learning/form', ['l' => null, 'steps' => '', 'faqs' => '', 'files' => []] + $this->lookups()); }
    public function store(): void {
        $r = LearningService::save(null, $this->data(), (int)Auth::id());
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/learning/new'); }
        unset($_SESSION['_old']); flash('success', 'Draft saved. You can attach files below, then ask an approver to publish it.'); Response::redirect('/learning/' . $r . '/edit');
    }
    public function edit(string $id): void {
        $l = $this->editable($id);
        $this->view('learning/form', ['l' => $l, 'steps' => LearningService::pairsToText(LearningService::steps((int)$l['id']), 'title', 'body'), 'faqs' => LearningService::pairsToText(LearningService::faqs((int)$l['id']), 'question', 'answer'), 'files' => LearningService::files((int)$l['id'])] + $this->lookups());
    }
    public function update(string $id): void {
        $l = $this->editable($id); $r = LearningService::save((int)$l['id'], $this->data(), (int)Auth::id());
        if (is_string($r)) { $_SESSION['_old'] = $_POST; flash('error', $r); Response::redirect('/learning/' . $l['id'] . '/edit'); }
        unset($_SESSION['_old']); flash('success', 'Lesson saved.'); Response::redirect('/learning/' . $l['id']);
    }
    public function addFile(string $id): void {
        $l = $this->editable($id); $this->result(LearningService::addFile((int)$l['id'], $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE], (int)Auth::id()), 'File added.', '/learning/' . $l['id'] . '/edit');
    }
    public function deleteFile(string $id, string $fid): void {
        $l = $this->editable($id); $f = Database::one('SELECT lesson_id FROM training_files WHERE id=?', [(int)$fid]);
        if (!$f || (int)$f['lesson_id'] !== (int)$l['id']) { Response::abort(404); }
        LearningService::deleteFile((int)$fid); flash('success', 'File removed.'); Response::redirect('/learning/' . $l['id'] . '/edit');
    }
    public function publish(string $id): void { $l = $this->load($id); $this->result(LearningService::setStatus((int)$l['id'], 'published', (int)Auth::id()), 'Lesson published.', '/learning/' . $l['id']); }
    public function unpublish(string $id): void { $l = $this->load($id); $this->result(LearningService::setStatus((int)$l['id'], 'draft', (int)Auth::id()), 'Lesson unpublished. It is a draft again.', '/learning/' . $l['id']); }
    public function feature(string $id): void { $l = $this->load($id); $this->result(LearningService::feature((int)$l['id']), 'Featured list updated.', '/learning/' . $l['id']); }
    public function move(string $id): void { $l = $this->load($id); $dir = $this->in('dir') === 'up' ? 'up' : 'down'; $this->result(LearningService::move((int)$l['id'], $dir), 'Order updated.', '/learning/manage'); }
    public function delete(string $id): void { $l = $this->load($id); $this->result(LearningService::delete((int)$l['id']), 'Lesson deleted.', '/learning/manage'); }
    public function complete(string $id): void { $l = $this->load($id); if ($l['status'] !== 'published') { Response::abort(404); } LearningService::setDone((int)Auth::id(), (int)$l['id'], true); flash('success', 'Marked as complete.'); Response::redirect('/learning/' . $l['id']); }
    public function reopen(string $id): void { $l = $this->load($id); if ($l['status'] !== 'published') { Response::abort(404); } LearningService::setDone((int)Auth::id(), (int)$l['id'], false); flash('success', 'Marked as not finished.'); Response::redirect('/learning/' . $l['id']); }

    // ---------- management
    public function manage(): void {
        $lessons = Database::all('SELECT l.id,l.title,l.status,l.featured,l.sort_order,c.name category,d.name department,(SELECT COUNT(*) FROM training_progress p WHERE p.lesson_id=l.id) learners,(SELECT COUNT(*) FROM training_progress p WHERE p.lesson_id=l.id AND p.status="completed") completed FROM training_lessons l LEFT JOIN learning_categories c ON c.id=l.category_id LEFT JOIN departments d ON d.id=l.department_id ORDER BY l.sort_order, l.id');
        $cats = Database::all('SELECT c.id,c.name,c.description,(SELECT COUNT(*) FROM training_lessons l WHERE l.category_id=c.id) n FROM learning_categories c ORDER BY c.sort_order, c.name');
        $this->view('learning/manage', ['lessons' => $lessons, 'cats' => $cats, 'stats' => LearningService::stats(), 'old' => LearningService::oldCounts(), 'depts' => Database::all('SELECT id,name FROM departments ORDER BY name')]);
    }
    public function progress(): void {
        $in = ['user' => $this->in('user'), 'department' => $this->in('department'), 'lesson' => $this->in('lesson'), 'status' => $this->in('status')];
        if ($this->in('format') === 'csv') {
            $rows = array_map(fn($r) => [$r['full_name'], $r['email'], (string)$r['department'], $r['lesson'], $r['status'] === 'completed' ? 'Completed' : 'In progress', $r['started_at'], (string)$r['completed_at'], $r['last_accessed_at']], LearningService::progressRows($in));
            AuditService::log('export.report', 'report', 'training_progress', count($rows) . ' rows');
            Response::csv('itoms-training-progress-' . gmdate('Ymd') . '.csv', ['Employee', 'Email', 'Department', 'Lesson', 'Status', 'Started (UTC)', 'Completed (UTC)', 'Last opened (UTC)'], $rows);
        }
        $pg = paginate(LearningService::progressCount($in), $this->page(), 30);
        $this->view('learning/progress', ['rows' => LearningService::progressRows($in, $pg['per'], $pg['offset']), 'pg' => $pg, 'in' => $in, 'depts' => Database::all('SELECT id,name FROM departments ORDER BY name'),
            'lessonsList' => Database::all('SELECT id,title FROM training_lessons ORDER BY title'), 'users' => Database::all('SELECT id,full_name FROM users ORDER BY full_name')]);
    }
    public function addCategory(): void {
        $name = mb_substr(trim((string)$this->in('name')), 0, 120); if ($name === '') { $this->result('Category name is required.', '', '/learning/manage'); }
        if (Database::val('SELECT 1 FROM learning_categories WHERE name=?', [$name])) { $this->result('That category already exists.', '', '/learning/manage'); }
        Database::insert('learning_categories', ['name' => $name, 'description' => mb_substr(trim((string)$this->in('description')), 0, 255) ?: null, 'sort_order' => (int)Database::val('SELECT COALESCE(MAX(sort_order),0)+10 FROM learning_categories')]);
        AuditService::log('training.category_add', 'category', null, $name); $this->result(null, 'Category added.', '/learning/manage');
    }
    public function editCategory(string $id): void {
        $c = Database::one('SELECT * FROM learning_categories WHERE id=?', [(int)$id]); if (!$c) { Response::abort(404); }
        $name = mb_substr(trim((string)$this->in('name')), 0, 120); if ($name === '') { $this->result('Category name is required.', '', '/learning/manage'); }
        if (Database::val('SELECT 1 FROM learning_categories WHERE name=? AND id<>?', [$name, $c['id']])) { $this->result('Another category has that name.', '', '/learning/manage'); }
        Database::update('learning_categories', ['name' => $name, 'description' => mb_substr(trim((string)$this->in('description')), 0, 255) ?: null], 'id=?', [$c['id']]);
        AuditService::log('training.category_edit', 'category', (string)$c['id'], $name); $this->result(null, 'Category saved.', '/learning/manage');
    }
    /** Deleting a category never deletes lessons: they simply become uncategorised. */
    public function deleteCategory(string $id): void {
        $c = Database::one('SELECT name FROM learning_categories WHERE id=?', [(int)$id]); if (!$c) { Response::abort(404); }
        $n = (int)Database::val('SELECT COUNT(*) FROM training_lessons WHERE category_id=?', [(int)$id]);
        Database::exec('DELETE FROM learning_categories WHERE id=?', [(int)$id]); AuditService::log('training.category_delete', 'category', $id, $c['name'] . " ($n lessons uncategorised)");
        $this->result(null, 'Category deleted.' . ($n ? " $n lesson" . ($n === 1 ? ' is' : 's are') . ' now uncategorised.' : ''), '/learning/manage');
    }
    public function loadSamples(): void { [$a, $s] = LearningSampleService::load((int)Auth::id()); flash('success', "$a starter lesson" . ($a === 1 ? '' : 's') . " added as drafts" . ($s ? ", $s already there." : '.') . ' Review them, then publish.'); Response::redirect('/learning/manage'); }
    public function removeSamples(): void { $n = LearningSampleService::remove(); flash('success', "$n starter lesson" . ($n === 1 ? '' : 's') . ' removed.'); Response::redirect('/learning/manage'); }
    public function cleanup(): void {
        if ((string)$this->in('confirm') !== 'REMOVE') { $this->result('Type REMOVE in capitals to confirm.', '', '/learning/manage'); }
        $r = LearningService::cleanupOld((int)Auth::id()); if (is_string($r)) { $this->result($r, '', '/learning/manage'); }
        $n = array_sum($r['removed']); $this->result(null, "Old learning content archived ($n rows) and removed. Backup file: storage/backups/{$r['file']}.", '/learning/manage');
    }
}
