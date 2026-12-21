<?php $title = 'Sign in'; ?>
<h1>Sign in</h1>
<?php if (!empty($expired)) { ?><p class="note">Your session timed out. Sign in again to continue.</p><?php } ?>
<form method="post" action="<?= e(url('/login')) ?>" class="stack"><?= csrf_field() ?>
<?= f_input('Email', 'email', old('email'), ['type' => 'email', 'required' => 1, 'attrs' => 'autocomplete="username" autofocus']) ?>
<?= f_input('Password', 'password', '', ['type' => 'password', 'required' => 1, 'attrs' => 'autocomplete="current-password"']) ?>
<button class="btn primary block">Sign in</button></form>
<p class="muted"><a href="<?= e(url('/forgot')) ?>">Forgot your password?</a></p>
