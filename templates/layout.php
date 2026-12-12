<?php
/** @var string $title @var string $content @var ?array $user @var array $nav @var string $currentPath @var string $csrfField */
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light dark">
  <title><?= e($title) ?> · Guitar Mastery</title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
  <a class="brand" href="/">Guitar Mastery</a>
<?php if ($user !== null): ?>
  <nav aria-label="Main">
    <ul>
<?php foreach ($nav as $item): ?>
      <li><a href="<?= e($item['path']) ?>"<?= $item['path'] === $currentPath ? ' aria-current="page"' : '' ?>><?= e($item['label']) ?></a></li>
<?php endforeach; ?>
    </ul>
  </nav>
  <form class="signout" method="post" action="/logout">
    <?= $csrfField ?>
    <button type="submit">Sign out</button>
  </form>
<?php endif; ?>
</header>
<main id="main">
<?= $content ?>
</main>
</body>
</html>
