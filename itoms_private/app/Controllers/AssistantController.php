<?php
namespace ITOMS;
class AssistantController extends Controller {
    private function gate(bool $json): void {
        if (!AssistantService::enabled()) { if ($json) { $this->json(['error' => 'The assistant is turned off.'], 403); } flash('error', 'The assistant is turned off.'); Response::redirect('/'); }
    }
    public function index(): void {
        $this->gate(false); $q = trim((string)$this->in('q')); $res = $q !== '' ? AssistantService::ask($q) : null;
        $this->view('assistant/index', ['q' => $q, 'res' => $res, 'caps' => AssistantService::allowedIntents()]);
    }
    public function ask(): void {
        $this->gate(true); $res = AssistantService::ask((string)($_POST['q'] ?? '')); if (isset($res['error'])) { $this->json($res, (int)($res['status'] ?? 400)); } $this->json($res);
    }
    public function confirm(): void {
        $this->gate(true); $r = AssistantService::confirm((string)($_POST['token'] ?? '')); $this->json($r, $r['ok'] ? 200 : 400);
    }
    public function confirmForm(): void { $this->gate(false); $r = AssistantService::confirm((string)($_POST['token'] ?? '')); flash($r['ok'] ? 'success' : 'error', $r['message']); Response::redirect('/assistant'); }
    public function settings(): void {
        $this->view('assistant/settings', ['on' => Database::setting('assistant_enabled', '1') === '1', 'ai' => Database::setting('assistant_ai_enabled', '0') === '1', 'url' => Database::setting('assistant_ai_url', ''), 'model' => Database::setting('assistant_ai_model', ''), 'hasKey' => AssistantService::hasKey(), 'mode' => Database::setting('assistant_ai_mode', 'router'), 'prompt' => Database::setting('assistant_ai_prompt', ''), 'tok30' => (int)Database::val('SELECT COALESCE(SUM(prompt_tokens+completion_tokens),0) FROM assistant_usage WHERE created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)'), 'chat30' => (int)Database::val('SELECT COUNT(*) FROM assistant_usage WHERE intent="chat" AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)'),
            'use30' => (int)Database::val('SELECT COUNT(*) FROM assistant_usage WHERE created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)'), 'ai30' => (int)Database::val('SELECT COUNT(*) FROM assistant_usage WHERE source="ai" AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)')]);
    }
    public function saveSettings(): void {
        $on = ($_POST['assistant_enabled'] ?? '') === '1'; $ai = ($_POST['assistant_ai_enabled'] ?? '') === '1'; $url = trim((string)($_POST['assistant_ai_url'] ?? '')); $model = trim((string)($_POST['assistant_ai_model'] ?? ''));
        if ($ai) {
            if ($e = AssistantService::checkEndpoint($url)) { flash('error', $e); Response::redirect('/admin/assistant'); }
            if ($model === '' || mb_strlen($model) > 100 || preg_match('/[^\w.\-:\/]/', $model)) { flash('error', 'Enter the model name exactly as the provider lists it.'); Response::redirect('/admin/assistant'); }
        }
        $key = (string)($_POST['assistant_ai_key'] ?? ''); if (($_POST['clear_key'] ?? '') === '1') { AssistantService::clearKey(); AuditService::log('assistant.key_cleared', 'settings'); }
        elseif (trim($key) !== '') { if ($e = AssistantService::saveKey($key)) { flash('error', $e); Response::redirect('/admin/assistant'); } AuditService::log('assistant.key_saved', 'settings'); }
        if ($ai && !AssistantService::hasKey()) { flash('error', 'Add an API key before turning the AI provider on.'); Response::redirect('/admin/assistant'); }
        $mode = ($_POST['assistant_ai_mode'] ?? '') === 'answer' ? 'answer' : 'router'; $prompt = trim(mb_substr((string)($_POST['assistant_ai_prompt'] ?? ''), 0, 600));
        foreach (['assistant_ai_mode' => $mode, 'assistant_ai_prompt' => $prompt, 'assistant_enabled' => $on ? '1' : '0', 'assistant_ai_enabled' => $ai ? '1' : '0', 'assistant_ai_url' => $url, 'assistant_ai_model' => $model] as $k => $v) { Database::exec('REPLACE INTO settings (`key`,`value`) VALUES (?,?)', [$k, $v]); }
        AuditService::log('assistant.settings', 'settings', null, ($on ? 'on' : 'off') . '/' . ($ai ? 'ai' : 'no-ai')); flash('success', 'Assistant settings saved.'); Response::redirect('/admin/assistant');
    }
    public function test(): void {
        if (!AssistantService::aiConfigured()) { flash('error', 'Turn the AI provider on and save the address, model and key first.'); Response::redirect('/admin/assistant'); }
        $r = AssistantService::aiClassify('open my tickets', AssistantService::allowedIntents());
        flash(is_array($r) ? 'success' : 'error', is_array($r) ? 'The provider answered correctly.' : (string)($r ?? 'The provider is not usable.')); Response::redirect('/admin/assistant');
    }

    // ---------- answer mode: conversations (Phase 14). Every call is scoped to the signed-in person.
    public function chat(): void {
        $this->gate(true); $r = AssistantChatService::chat((string)($_POST['q'] ?? ''), (int)($_POST['conversation_id'] ?? 0));
        if (isset($r['error'])) { $this->json($r, (int)($r['status'] ?? 400)); } $this->json($r);
    }
    public function history(): void { $this->gate(true); $this->json(['conversations' => AssistantChatService::conversations(), 'ai' => AssistantChatService::answerMode()]); }
    public function conversation(string $id): void {
        $this->gate(true); $id = (int)$id; $c = AssistantChatService::ownConversation($id);
        if (!$c) { $this->json(['error' => 'That conversation was not found.'], 404); } $this->json(['conversation' => ['id' => (int)$c['id'], 'title' => $c['title']], 'messages' => AssistantChatService::messages($id)]);
    }
    public function deleteConversation(string $id): void {
        $this->gate(true); $ok = AssistantChatService::deleteConversation((int)$id); $this->json(['ok' => $ok], $ok ? 200 : 404);
    }
    public function feedback(): void {
        $this->gate(true); $ok = AssistantChatService::feedback((int)($_POST['message_id'] ?? 0), (int)($_POST['value'] ?? 0)); $this->json(['ok' => $ok], $ok ? 200 : 400);
    }
}
