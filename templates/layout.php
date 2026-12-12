<?php
/** @var string $title @var string $content @var ?array $user @var array $nav @var string $currentPath @var string $csrfField @var string[] $scripts (optional) module scripts under public/ @var string[] $styles (optional) extra stylesheets under public/ */
$scripts ??= [];
$styles ??= [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="dark">
  <meta name="theme-color" content="#17120f">
  <title><?= e($title) ?> · Guitar Mastery</title>
  <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
<?php foreach ($styles as $href): ?>
  <link rel="stylesheet" href="<?= e(asset($href)) ?>">
<?php endforeach; ?>
<?php foreach ($scripts as $src): ?>
  <script type="module" src="<?= e(asset($src)) ?>"></script>
<?php endforeach; ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
  <a class="brand" href="/">
    <svg class="brand-mark" viewBox="0 0 32 32" width="28" height="28" aria-hidden="true" focusable="false">
      <path class="pick" d="M16 2.5c-5.6 0-10.2 2.3-10.2 8.4 0 6.6 5.6 16.6 10.2 18.6 4.6-2 10.2-12 10.2-18.6C26.2 4.8 21.6 2.5 16 2.5z"/>
      <path class="pick-shine" d="M11 8.6c1.2-1.4 3.2-2.2 5-2.2"/>
    </svg>
    <span>Guitar Mastery</span>
  </a>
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
