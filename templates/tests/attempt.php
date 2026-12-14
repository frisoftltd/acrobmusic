<?php
/** @var array<string,mixed> $x Attempt model from AssessmentsService::attemptPage @var ?array $flash @var callable $partial @var string $csrfField */
$k = $x['skill'];
$audioJson = static fn (?array $a): string => $a === null ? '' : (string) json_encode($a);
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/tests">Tests</a></li>
    <li><a href="<?= e($x['testHref']) ?>"><?= e($k['name']) ?></a></li>
    <li aria-current="page"><?= $x['finished'] ? 'Result' : e($x['kindLabel']) ?></li>
  </ol>
</nav>

<section class="card test-head">
  <p class="eyebrow"><?= e($x['kindLabel']) ?></p>
  <h1><?= e($k['name']) ?></h1>
<?php if ($x['finished']): ?>
  <p class="score"><span class="num"><?= e($x['score']) ?>%</span> <span class="result <?= $x['passed'] ? 'pass' : 'fail' ?>"><?= $x['passed'] ? 'Passed' : 'Not passed' ?></span> <span class="muted"><?= e($x['date']) ?></span></p>
<?php if ($flash !== null): ?>
  <p class="flash <?= $flash['ok'] ? 'flash-done' : 'flash-error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>
  <p>Your level: <?= $partial('pill', ['level' => $k['level'], 'label' => $k['levelLabel']]) ?></p>
  <p class="next-step"><?= e($x['next']) ?></p>
  <p><a class="button" href="<?= e($x['testHref']) ?>">Back to this test</a> <a class="button" href="/tests">All tests</a></p>
<?php elseif ($x['kind'] === 'performance'): ?>
  <p class="muted">Play the task, then report honestly what you reached. Every target must be met to pass.</p>
<?php else: ?>
  <p class="muted">Answer all <?= e(count($x['questions'])) ?> questions, then mark the test. Pass mark <?= e($x['passScore']) ?>%.</p>
<?php endif; ?>
</section>

<?php if (!$x['finished'] && $x['kind'] !== 'performance'): ?>
<form method="post" action="<?= e($x['action']) ?>" class="quiz">
  <?= $csrfField ?>
<?php foreach ($x['questions'] as $i => $q): ?>
  <fieldset class="card question">
    <legend><span class="qn"><?= e($q['n']) ?>.</span> <?= e($q['prompt']) ?></legend>
<?php if ($q['audio'] !== null): ?>
    <p><button type="button" class="button play js-only" data-audio="<?= e($audioJson($q['audio'])) ?>">Play</button><span class="no-js muted">Sound needs JavaScript.</span></p>
<?php endif; ?>
    <div class="options">
<?php foreach ($q['options'] as $o): ?>
      <label class="option"><input type="radio" name="q[<?= e($i) ?>]" value="<?= e($o['key']) ?>" required> <span><?= e($o['label']) ?></span></label>
<?php endforeach; ?>
    </div>
  </fieldset>
<?php endforeach; ?>
  <section class="card submit-card">
    <button type="submit" class="primary">Mark the test</button>
  </section>
</form>
<?php elseif (!$x['finished']): ?>
<form method="post" action="<?= e($x['action']) ?>" class="card playing-check">
  <?= $csrfField ?>
  <h2>The task</h2>
<?php foreach ($x['check']['task'] as $line): ?>
  <p><?= e($line) ?></p>
<?php endforeach; ?>
  <h2>What you reached</h2>
  <div class="measures">
<?php foreach ($x['check']['measures'] as $m): ?>
    <label class="measure">
      <span><?= e($m['label']) ?> <span class="muted">(target <?= e($m['target']) ?><?= $m['unit'] !== '' ? ' ' . e($m['unit']) : '' ?>)</span></span>
      <input type="number" name="m[<?= e($m['id']) ?>]" min="0" max="999" step="1" inputmode="numeric" required>
    </label>
<?php endforeach; ?>
  </div>
  <h2>Tick what is true</h2>
  <div class="options">
<?php foreach ($x['check']['checks'] as $i => $s): ?>
    <label class="option"><input type="checkbox" name="c[]" value="<?= e($i) ?>"> <span><?= e($s) ?></span></label>
<?php endforeach; ?>
  </div>
  <button type="submit" class="primary">Mark the playing check</button>
</form>
<?php elseif ($x['kind'] === 'performance'): ?>
<section class="card" aria-labelledby="h-report">
  <h2 id="h-report">What you reported</h2>
  <ul class="review-list">
<?php foreach ($x['check']['measures'] as $m): $v = (int) ($x['values'][$m['id']] ?? 0); ?>
    <li class="<?= $v >= $m['target'] ? 'right' : 'wrong' ?>"><span class="mark" aria-hidden="true"><?= $v >= $m['target'] ? '✓' : '✗' ?></span>
      <span><?= e($m['label']) ?>: <strong><?= e($v) ?></strong> (target <?= e($m['target']) ?><?= $m['unit'] !== '' ? ' ' . e($m['unit']) : '' ?>)<span class="sr-only"><?= $v >= $m['target'] ? ', met' : ', not met' ?></span></span></li>
<?php endforeach; ?>
<?php foreach ($x['check']['checks'] as $i => $s): $on = in_array($i, $x['ticked'], true); ?>
    <li class="<?= $on ? 'right' : 'wrong' ?>"><span class="mark" aria-hidden="true"><?= $on ? '✓' : '✗' ?></span><span><?= e($s) ?><span class="sr-only"><?= $on ? ', ticked' : ', not ticked' ?></span></span></li>
<?php endforeach; ?>
  </ul>
</section>
<?php else: ?>
<section class="card" aria-labelledby="h-review">
  <h2 id="h-review">Answers</h2>
  <ol class="review-list">
<?php foreach ($x['review'] as $r): ?>
    <li class="<?= $r['correct'] ? 'right' : 'wrong' ?>">
      <span class="mark" aria-hidden="true"><?= $r['correct'] ? '✓' : '✗' ?></span>
      <div>
        <p class="rq"><?= e($r['n']) ?>. <?= e($r['prompt']) ?><span class="sr-only"><?= $r['correct'] ? ' Right.' : ' Wrong.' ?></span></p>
<?php if ($r['audio'] !== null): ?>
        <p><button type="button" class="button play js-only" data-audio="<?= e($audioJson($r['audio'])) ?>">Play again</button></p>
<?php endif; ?>
<?php if (!$r['correct']): ?>
        <p>Your answer: <?= $r['mine'] === null ? '<span class="muted">none</span>' : e($r['mine']) ?></p>
<?php endif; ?>
        <p>Answer: <strong><?= e($r['answer']) ?></strong></p>
        <p class="muted"><?= e($r['explain']) ?></p>
      </div>
    </li>
<?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>
