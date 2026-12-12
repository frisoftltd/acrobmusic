<?php
/** @var array<string,mixed> $x Lesson list model from LessonsService::index @var callable $partial */
?>
<section class="card lessons-head">
  <p class="eyebrow">Lesson engine</p>
  <h1>Lessons</h1>
<?php if ($x['total'] > 0): ?>
  <p class="muted"><?= e($x['done']) ?> of <?= e($x['total']) ?> lessons completed. Finishing a lesson and its self-assessment moves each skill it teaches to Introduced.</p>
<?php endif; ?>
</section>

<?php if ($x['emptyMessage'] !== null): ?>
<section class="card"><p class="empty"><?= e($x['emptyMessage']) ?></p></section>
<?php endif; ?>

<?php foreach ($x['pillars'] as $p): ?>
<section class="group" aria-labelledby="h-<?= e($p['code']) ?>">
  <h2 id="h-<?= e($p['code']) ?>"><a href="<?= e($p['href']) ?>"><?= e($p['name']) ?></a></h2>
<?php foreach ($p['tracks'] as $t): ?>
  <h3 class="track-name"><?= e($t['name']) ?></h3>
<?php if ($t['description'] !== null): ?>
  <p class="muted small"><?= e($t['description']) ?></p>
<?php endif; ?>
  <ol class="lesson-list">
<?php foreach ($t['lessons'] as $i => $l): ?>
    <li>
      <a class="card lesson-row state-<?= e($l['state']) ?>" href="<?= e($l['href']) ?>">
        <span class="lr-num" aria-hidden="true"><?= $l['state'] === 'done' ? '✓' : e($i + 1) ?></span>
        <span class="lr-main">
          <span class="lr-title"><?= e($l['title']) ?></span>
<?php if ($l['summary'] !== null): ?>
          <span class="muted small"><?= e($l['summary']) ?></span>
<?php endif; ?>
          <span class="muted small">Level <?= e($l['level']) ?> · about <?= e($l['minutes']) ?> minutes</span>
        </span>
        <span class="lr-state"><?= e($l['stateLabel']) ?></span>
      </a>
    </li>
<?php endforeach; ?>
  </ol>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
