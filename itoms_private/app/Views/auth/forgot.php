<h1>Reset your password</h1><p class="muted">Enter your work email. If an account exists we'll email a link that works for one hour.</p>
<form method="post" action="<?= e(url('/forgot')) ?>" class="stack"><?= csrf_field() ?><?= f_input('Email', 'email', '', ['type' => 'email', 'required' => 1]) ?><button class="btn primary block">Send reset link</button></form>
<p class="muted"><a href="<?= e(url('/login')) ?>">Back to sign in</a></p>
