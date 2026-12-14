<?php
/** @var array<string,mixed> $x Test page model from AssessmentsService::testPage @var callable $partial @var string $csrfField */
$k = $x['skill'];
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/tests">Tests</a></li>
    <li><a href="<?= e($k['href']) ?>"><?= e($k['name']) ?></a></li>
    <li aria-current="page"><?= e($x['kindLabel']) ?></li>
  </ol>
</nav>

<section class="card test-head">
  <p class="eyebrow"><?= e($x['kindLabel']) ?><?= $x['applied'] ? ' · counts as the applied pass' : '' ?></p>
  <h1><?= e($k['name']) ?></h1>
  <p>Your level: <?= $partial('pill', ['level' => $k['level'], 'label' => $k['levelLabel']]) ?></p>
  <p class="next-step"><?= e($x['next']) ?></p>
</section>

<section class="card" aria-labelledby="h-what">
  <h2 id="h-what">What it checks</h2>
  <p><?= e($x['covers']) ?></p>
<?php if ($x['kind'] !== 'performance'): ?>
  <p class="muted"><?= e($x['questions']) ?> multiple-choice questions, made fresh from the theory engine for every attempt. Pass mark <?= e($x['passScore']) ?>%.<?= $x['kind'] === 'ear' ? ' Use headphones or speakers; each question has a Play button.' : '' ?></p>
<?php else: ?>
  <h3>The task</h3>
<?php foreach ($x['check']['task'] as $line): ?>
  <p><?= e($line) ?></p>
<?php endforeach; ?>
  <h3>Targets</h3>
  <ul class="targets">
<?php foreach ($x['check']['measures'] as $m): ?>
    <li><?= e($m['label']) ?>: <strong><?= e($m['target']) ?><?= $m['unit'] !== '' ? ' ' . e($m['unit']) : '' ?></strong> or more</li>
<?php endforeach; ?>
<?php foreach ($x['check']['checks'] as $s): ?>
    <li><?= e($s) ?></li>
<?php endforeach; ?>
  </ul>
  <p class="muted">The app cannot hear you, so be strict with yourself: report only what you played cleanly.</p>
<?php endif; ?>
  <form method="post" action="<?= e($x['startAction']) ?>" class="start-form">
    <?= $csrfField ?>
    <button type="submit" class="primary"><?= $x['open'] !== null ? 'Carry on with this test' : ($x['kind'] === 'performance' ? 'Report a playing check' : 'Start the test') ?></button>
  </form>
<?php if ($x['siblings'] !== []): ?>
  <p class="small">Other tests for this skill:
<?php foreach ($x['siblings'] as $i => $s): ?>
    <?= $i > 0 ? ' · ' : '' ?><a href="<?= e($s['href']) ?>"><?= e($s['label']) ?></a>
<?php endforeach; ?>
  </p>
<?php endif; ?>
</section>

<section class="card" aria-labelledby="h-history">
  <h2 id="h-history">Your attempts</h2>
<?php if ($x['history'] === []): ?>
  <p class="empty">No attempts yet.</p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($x['history'] as $h): ?>
    <li><a href="<?= e($h['href']) ?>"><?= e($h['date']) ?></a><span><?= e($h['score']) ?>% · <span class="result <?= $h['passed'] ? 'pass' : 'fail' ?>"><?= $h['passed'] ? 'Passed' : 'Not passed' ?></span></span></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
