<?php
/** @var array<string,mixed> $x Lesson page model from LessonsService::page @var ?array $flash @var string $csrfField @var callable $partial */
$l = $x['lesson'];
$checksDone = count(array_filter($x['checks'], static fn (array $c): bool => $c['checked']));
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/lessons">Lessons</a></li>
    <li><a href="<?= e($l['pillar']['href']) ?>"><?= e($l['pillar']['name']) ?></a></li>
    <li aria-current="page"><?= e($l['title']) ?></li>
  </ol>
</nav>

<section class="card lesson-head">
  <p class="eyebrow"><?= e($l['track']) ?> · Level <?= e($l['level']) ?> · about <?= e($l['minutes']) ?> minutes</p>
  <h1><?= e($l['title']) ?></h1>
<?php if ($l['summary'] !== null): ?>
  <p><?= e($l['summary']) ?></p>
<?php endif; ?>
  <p class="lesson-progress">
<?php if ($l['state'] === 'done'): ?>
    <span class="badge done">Completed</span>
<?php else: ?>
    <span class="muted"><?= e($l['doneCount']) ?> of 8 sections done</span>
<?php endif; ?>
    · <a class="small coach-link" href="/tutor?lesson=<?= e(rawurlencode($l['slug'])) ?>">Ask the coach about this lesson</a>
  </p>
  <ol class="section-dots" aria-label="Sections">
<?php foreach ($x['sections'] as $s): ?>
    <li class="<?= $s['done'] || $l['state'] === 'done' ? 'done' : '' ?>"><a href="#<?= e($s['anchor']) ?>"><span class="sd-n"><?= e($s['number']) ?></span> <?= e($s['heading']) ?></a></li>
<?php endforeach; ?>
  </ol>
  <div class="lesson-skills">
    <h2 class="small-h">Teaches</h2>
    <ul class="skill-chips">
<?php foreach ($x['teaches'] as $s): ?>
      <li><a href="<?= e($s['href']) ?>"><?= e($s['name']) ?></a> <?= $partial('pill', ['level' => $s['level'], 'label' => $s['levelLabel']]) ?></li>
<?php endforeach; ?>
    </ul>
<?php if ($x['practises'] !== []): ?>
    <h2 class="small-h">Also practises</h2>
    <ul class="skill-chips">
<?php foreach ($x['practises'] as $s): ?>
      <li><a href="<?= e($s['href']) ?>"><?= e($s['name']) ?></a> <?= $partial('pill', ['level' => $s['level'], 'label' => $s['levelLabel']]) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($x['prerequisites'] !== []): ?>
    <p class="small muted">Best after:
<?php foreach ($x['prerequisites'] as $i => $p): ?>
      <?= $i > 0 ? ', ' : '' ?><a href="<?= e($p['href']) ?>"><?= e($p['title']) ?></a><?= $p['status'] === 'completed' ? ' (completed)' : '' ?>
<?php endforeach; ?>
    </p>
<?php endif; ?>
  </div>
</section>

<?php foreach ($x['sections'] as $s): ?>
<section class="card lesson-section<?= $s['done'] ? ' is-done' : '' ?>" id="<?= e($s['anchor']) ?>" aria-labelledby="h-<?= e($s['anchor']) ?>">
  <p class="eyebrow">Section <?= e($s['number']) ?> of 8</p>
  <h2 id="h-<?= e($s['anchor']) ?>"><?= e($s['heading']) ?></h2>
  <div class="prose">
<?= $s['html'] ?>
  </div>
<?php if ($s['kind'] === 'self_assessment'): ?>
<?php if ($flash !== null): ?>
  <p class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['text']) ?></p>
<?php endif; ?>
<?php if ($l['state'] === 'done'): ?>
  <p class="flash flash-done">You completed this lesson<?= $l['rating'] !== null ? ' and rated your confidence ' . e($l['rating']) . ' of 5' : '' ?>. You can submit the self-assessment again at any time; it never lowers a skill.</p>
<?php elseif ($x['missing'] !== []): ?>
  <p class="muted small">Still to mark done: <?= e(implode(', ', $x['missing'])) ?>.</p>
<?php endif; ?>
  <form class="self-check" method="post" action="<?= e($l['href']) ?>/complete">
    <?= $csrfField ?>
    <fieldset>
      <legend>Tick only what is true today</legend>
<?php foreach ($x['checks'] as $c): ?>
      <label class="check-row"><input type="checkbox" name="checks[]" value="<?= e($c['index']) ?>"<?= $c['checked'] ? ' checked' : '' ?>> <span><?= $c['html'] ?></span></label>
<?php endforeach; ?>
      <p class="muted small"><?= e($checksDone) ?> of <?= e(count($x['checks'])) ?> ticked last time.</p>
    </fieldset>
    <fieldset class="rating">
      <legend>How confident do you feel with this lesson's material?</legend>
<?php for ($r = 1; $r <= 5; $r++): ?>
      <label><input type="radio" name="rating" value="<?= $r ?>"<?= $l['rating'] === $r ? ' checked' : '' ?> required> <?= $r ?></label>
<?php endfor; ?>
      <p class="muted small">1 = still shaky, 5 = I can do it without thinking. The rating is saved with your skills; it never raises a level by itself.</p>
    </fieldset>
    <button type="submit" class="button primary"><?= $l['state'] === 'done' ? 'Submit again' : 'Complete lesson' ?></button>
  </form>
<?php else: ?>
  <form class="section-done" method="post" action="<?= e($l['href']) ?>/sections">
    <?= $csrfField ?>
    <input type="hidden" name="section" value="<?= e($s['kind']) ?>">
<?php if ($s['done'] || $l['state'] === 'done'): ?>
    <span class="badge done">Done</span>
<?php if ($l['state'] !== 'done'): ?>
    <input type="hidden" name="done" value="0">
    <button type="submit" class="linkish">Mark as not done</button>
<?php endif; ?>
<?php else: ?>
    <input type="hidden" name="done" value="1">
    <button type="submit" class="button">Mark section done</button>
<?php endif; ?>
  </form>
<?php endif; ?>
</section>
<?php endforeach; ?>

<script type="application/json" id="lesson-data"><?= json_encode(['widgets' => $x['widgets'], 'tuning' => $x['tuning']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>

<?= $partial('coach_panel', [
    'type' => 'lesson', 'ref' => $l['slug'], 'label' => 'About this lesson',
    'starters' => ['What is this lesson about?', 'What should I work on next?'], 'csrfField' => $csrfField,
]) ?>
