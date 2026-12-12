<?php
/** @var ?string $error @var string $identifier @var string $csrfField */
?>
<section class="card narrow">
  <h1>Sign in</h1>
<?php if ($error !== null): ?>
  <p class="alert" role="alert"><?= e($error) ?></p>
<?php endif; ?>
  <form method="post" action="/login" class="form">
    <?= $csrfField ?>
    <label for="identifier">Email or username</label>
    <input id="identifier" name="identifier" type="text" value="<?= e($identifier) ?>" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit" class="primary">Sign in</button>
  </form>
</section>
