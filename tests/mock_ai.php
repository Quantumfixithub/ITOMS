<?php
// Mock OpenAI-compatible provider for assistant tests. Run: php -S 127.0.0.1:8090 tests/mock_ai.php
$body = file_get_contents('php://input'); $j = json_decode($body, true) ?: [];
file_put_contents(sys_get_temp_dir() . '/mock_ai_last.json', json_encode(['auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'body' => $j]));
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer sk-test-123') { http_response_code(401); echo '{"error":"bad key"}'; return; }
$user = ''; foreach ($j['messages'] ?? [] as $m) { if (($m['role'] ?? '') === 'user') { $user = (string)$m['content']; } }
header('Content-Type: application/json');
$say = fn(string $c) => print json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => $c]]]]);
$sys = ''; foreach ($j['messages'] ?? [] as $m) { if (($m['role'] ?? '') === 'system') { $sys = (string)$m['content']; } }
if (str_contains($sys, '<<<CONTEXT') && !str_contains($user, 'ZZ500')) { echo json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => "Try restarting the spooler [1].\n- General advice: check cables\n<script>alert(1)</script>"]]], 'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30]]); return; }
if (str_contains($user, 'ZZSLOW')) { sleep(9); }
if (str_contains($user, 'ZZ500')) { http_response_code(500); echo '{}'; return; }
if (str_contains($user, 'ZZGARBAGE')) { $say('I think you want help, friend!'); return; }
if (str_contains($user, 'ZZUNKNOWN')) { $say('{"intent":"drop_all_tables"}'); return; }
if (str_contains($user, 'ZZNEWTICKET')) { $say('{"intent":"new_ticket"}'); return; }
if (str_contains($user, 'ZZMYTICKETS')) { $say('Sure: {"intent":"my_tickets"}'); return; }
if (str_contains($user, 'open my tickets')) { $say('{"intent":"my_tickets"}'); return; }
$say('{"intent":"none"}');
