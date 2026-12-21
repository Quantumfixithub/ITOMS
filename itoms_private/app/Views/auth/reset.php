<h1>Choose a new password</h1>
<form method="post" action="<?= e(url('/reset')) ?>" class="stack"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
<?= f_input('New password', 'password', '', ['type' => 'password', 'required' => 1, 'hint' => 'At least 10 characters, letters and numbers.', 'attrs' => 'autocomplete="new-password"']) ?>
<?= f_input('Repeat password', 'password2', '', ['type' => 'password', 'required' => 1, 'attrs' => 'autocomplete="new-password"']) ?><button class="btn primary block">Update password</button></form>
