<?php $title = 'Assistant settings'; ?>
<div class="pagehead"><div><h1>Assistant settings</h1></div></div>
<div class="card formcard"><?= form_open('/admin/assistant') ?>
<p><label><input type="checkbox" name="assistant_enabled" value="1"<?= $on ? ' checked' : '' ?>> Turn the assistant on (works without any AI)</label></p>
<h2>Optional AI provider</h2><p class="muted small">For live AI routing, enable the provider, enter its exact HTTPS Chat Completions endpoint, model ID and API key, save, then use “Test the provider”.
<p class="muted">Without this, the assistant uses built-in rules and works fully. With it, the provider helps interpret requests and select the right permitted ITOMS action when the built-in rules are not confident. <b>What is sent:</b> the text the person typed (300 characters at most) and a fixed list of request types. <b>Never sent:</b> tickets, articles, names, emails or any data from ITOMS. The reply is checked against the person's permissions like any other request.</p>
<p><label><input type="checkbox" name="assistant_ai_enabled" value="1"<?= $ai ? ' checked' : '' ?>> Use an AI provider</label></p>
<div class="formgrid"><?= f_input('Chat completions address', 'assistant_ai_url', $url, ['class' => 'span2', 'attrs' => 'maxlength="190" placeholder="https://api.example.com/v1/chat/completions"', 'hint' => 'Any OpenAI-compatible endpoint over https.']) ?><?= f_input('Model', 'assistant_ai_model', $model, ['attrs' => 'maxlength="100"']) ?>
<?= f_input('API key', 'assistant_ai_key', '', ['type' => 'password', 'attrs' => 'autocomplete="new-password" maxlength="400"', 'hint' => $hasKey ? 'A key is stored (encrypted, never shown). Leave blank to keep it.' : 'Stored encrypted on the server. Never shown again.']) ?></div>
<fieldset class="card" style="margin:12px 0"><legend><b>How the provider is used</b></legend>
<p><label><input type="radio" name="assistant_ai_mode" value="router"<?= $mode !== 'answer' ? ' checked' : '' ?>> <b>Routing only.</b> The provider only picks the kind of request. No ITOMS records are sent.</label></p>
<p><label><input type="radio" name="assistant_ai_mode" value="answer"<?= $mode === 'answer' ? ' checked' : '' ?>> <b>Written answers.</b> The provider writes a reply from material ITOMS finds for that person.</label></p>
<p class="muted small"><b>Written answers send to the provider:</b> the question, the last few messages of that conversation, matching knowledge articles and training lessons the person may open, and short facts such as their own open-ticket count and recent ticket subjects (IT staff also get team counts). <b>Never sent:</b> other people's tickets, names, emails, passwords or API keys. Turn this on only if your organisation accepts that. If the provider fails, the built-in search answers instead.</p>
<label for="aip">Extra instructions for the assistant (optional, 600 characters)</label><textarea id="aip" name="assistant_ai_prompt" rows="3" maxlength="600" style="width:100%"><?= e($prompt) ?></textarea>
<p class="muted small">Last 30 days: <?= (int)$chat30 ?> written answers, <?= number_format((int)$tok30) ?> tokens reported by the provider.</p></fieldset>
<?php if ($hasKey) { ?><p><label><input type="checkbox" name="clear_key" value="1"> Remove the stored key</label></p><?php } ?>
<p><button class="btn primary">Save</button></p></form>
<?= form_open('/admin/assistant/test', 'class="inline"') ?><button class="btn">Test the provider</button></form></div>
<section class="card"><h2>Use in the last 30 days</h2><p><?= (int)$use30 ?> questions, <?= (int)$ai30 ?> of them read by the AI provider. ITOMS stores which kind of request ran, not what was typed.</p></section>
