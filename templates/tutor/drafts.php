<?php
/** @var array<int,array<string,mixed>> $drafts @var ?array $flash */
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/tutor">Tutor</a></li>
    <li aria-current="page">Draft lessons</li>
  </ol>
</nav>
<section class="card">
  <p class="eyebrow">AI tutor</p>
  <h1>Draft lessons</h1>
  <p class="muted">Lessons the tutor wrote for you. They passed the same checks as the curriculum lessons (format and every diagram against the theory engine), but nobody has reviewed them yet, so they stay drafts and never appear in the lesson list.</p>
<?php if ($flash !== null): ?>
  <p class="flash <?= $flash['ok'] ? 'flash-done' : 'flash-error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>
<?php if ($drafts === []): ?>
  <p class="empty">No drafts yet. Ask the tutor to write a lesson on something you want to study.</p>
<?php else: ?>
  <ul class="draft-list">
<?php foreach ($drafts as $d): ?>
    <li><a href="/tutor/drafts/<?= e($d['id']) ?>"><?= e($d['title']) ?></a> <span class="muted small"><?= e($d['track']) ?> · <?= e(substr($d['created_at'], 0, 10)) ?></span></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
