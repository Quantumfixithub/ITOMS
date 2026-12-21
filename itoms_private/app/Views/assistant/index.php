<?php $title = 'Assistant'; ?>
<div class="pagehead"><div><h1>ITOMS Assistant</h1><p class="muted">Finds pages, help articles and courses, and can route less-obvious requests through your configured AI provider. It never changes anything unless you confirm.</p></div></div>
<section id="chat" class="card chat" hidden aria-label="Assistant chat">
<aside class="chatside"><button type="button" class="btn sm newchat">New conversation</button><h2 class="small">Earlier conversations</h2><ul class="convlist list"></ul><p class="chatstatus muted small"></p></aside>
<div class="chatmain"><div class="chatlog" role="log" aria-live="polite"></div>
<form class="chatform"><label for="chatq" class="sr">Your message</label><textarea id="chatq" rows="2" maxlength="600" placeholder="Ask a question. Enter sends, Shift+Enter adds a line."></textarea><button class="btn primary send">Send</button></form>
<p class="muted small">Answers can be wrong. Check anything important in the linked source. The assistant cannot change records.</p></div></section>
<script src="<?= e(asset('js/assistant.js')) ?>" defer></script>
<h2 class="small muted" style="margin-top:18px">Quick search</h2>
<div class="card"><form method="get" action="<?= e(url('/assistant')) ?>" class="inline"><input type="search" name="q" value="<?= e($q) ?>" maxlength="300" placeholder="For example: printer is offline, my tickets, courses on networking" aria-label="Ask the assistant" style="min-width:min(520px,80vw)"> <button class="btn primary">Ask</button></form></div>
<?php if ($res && isset($res['error'])) { ?><div class="card" style="border-left:4px solid var(--warn)"><?= e($res['error']) ?></div>
<?php } elseif ($res) { ?><section class="card"><p><b><?= e($res['message']) ?></b></p><ul class="list"><?php foreach ($res['items'] as $i) { ?>
<li><?php if ($i['type'] === 'confirm') { ?><?= form_open('/assistant/confirm-form', 'class="inline"') ?><input type="hidden" name="token" value="<?= e($i['token']) ?>"><button class="btn sm"><?= e($i['title']) ?></button></form><?php } elseif ($i['type'] === 'note') { ?><?= e($i['title']) ?><?php } else { ?><a href="<?= e($i['url']) ?>"><?= e($i['title']) ?></a> <small class="muted"><?= e(['article' => 'Article', 'learning' => 'Learning', 'link' => 'Page'][$i['type']] ?? '') ?></small><?php } ?></li><?php } ?></ul>
<p class="muted small"><?= $res['source'] === 'ai' ? 'The AI provider chose how to read your question. ' : '' ?><?= $res['ai'] === 'unavailable' ? 'The AI provider was not available, so the built-in rules answered. ' : '' ?>Results only include things you are allowed to open.</p></section><?php } ?>
<section class="card"><h2>What I can do</h2><ul class="list"><?php foreach ($caps as $d) { ?><li><?= e($d) ?></li><?php } ?></ul><p class="muted small">Press Ctrl+K (or Cmd+K) on any page to open the quick finder.</p></section>
