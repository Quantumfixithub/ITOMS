<?php $title = $l ? 'Edit lesson' : 'New lesson'; $v = fn($k) => old($k, $l[$k] ?? ''); ?>
<div class="pagehead"><div><h1><?= e($title) ?></h1></div></div>
<div class="card formcard"><?= form_open($l ? '/learning/' . $l['id'] . '/edit' : '/learning', 'class="stack"') ?><div class="formgrid">
<?= f_input('Title', 'title', $v('title'), ['required' => 1, 'class' => 'span2', 'attrs' => 'maxlength="190"']) ?>
<?= f_text('Short summary', 'summary', $v('summary'), ['rows' => 2, 'class' => 'span2', 'attrs' => '']) ?>
<?= f_select('Category', 'category_id', opts($cats), $v('category_id')) ?>
<?= f_select('Only for department', 'department_id', opts($depts), $v('department_id'), ['blank' => 'Everyone']) ?>
<?= f_input('Minutes to complete', 'duration_minutes', $v('duration_minutes'), ['type' => 'number', 'attrs' => 'min="1" max="1000"']) ?>
<?= f_input('Tags (comma separated)', 'tags', $v('tags'), ['attrs' => 'maxlength="255"']) ?>
<?= f_text('Written tutorial', 'body', $v('body'), ['rows' => 8, 'class' => 'span2', 'hint' => 'Plain text. Blank lines are kept.']) ?>
<?= f_text('Steps', 'steps', old('steps', $steps), ['rows' => 8, 'class' => 'span2', 'hint' => 'One step per line as: Title | what to do. The part after the bar is optional.']) ?>
<?= f_text('FAQs', 'faqs', old('faqs', $faqs), ['rows' => 5, 'class' => 'span2', 'hint' => 'One per line as: Question | answer.']) ?>
<?= f_input('External video link', 'video_url', $v('video_url'), ['class' => 'span2', 'attrs' => 'maxlength="500" placeholder="https://"', 'hint' => 'Optional. Opens on the video site in a new tab.']) ?>
</div><div class="actions"><button class="btn primary">Save lesson</button> <a class="btn ghost" href="<?= e(url($l ? '/learning/' . $l['id'] : '/learning')) ?>">Cancel</a></div></form></div>
<?php if ($l) { ?><section class="card"><h2>Files</h2><p class="muted small">PDF, PNG, JPG, GIF, MP4 or WebM, up to 4 MB each. Files are stored privately and shown only to people who may open this lesson.</p>
<?php if ($files) { ?><table><thead><tr><th>File</th><th>Type</th><th></th></tr></thead><tbody><?php foreach ($files as $f) { ?><tr><td><a href="<?= e(url('/learning/files/' . $f['id'])) ?>"><?= e($f['original_name']) ?></a></td><td><?= e($f['kind']) ?></td><td><?= form_open('/learning/' . $l['id'] . '/files/' . $f['id'] . '/delete', 'class="inline"') ?><button class="btn sm danger">Remove</button></form></td></tr><?php } ?></tbody></table><?php } ?>
<?= form_open('/learning/' . $l['id'] . '/files', 'enctype="multipart/form-data" class="stack"') ?><label class="fld"><span>Add a file</span><input type="file" name="file" required></label><button class="btn">Upload</button></form></section><?php } ?>
