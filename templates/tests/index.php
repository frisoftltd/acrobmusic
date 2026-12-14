<?php
/** @var array<string,mixed> $x Overview model from AssessmentsService::hub @var callable $partial */
$c = $x['counts'];
?>
<section class="hero tests-hero" aria-labelledby="h-tests">
  <div class="fretmotif" aria-hidden="true"></div>
  <div class="hero-inner">
    <p class="eyebrow">Theory tests, ear tests and playing checks</p>
    <h1 id="h-tests">Tests</h1>
    <dl class="tiles">
      <div class="tile">
        <dt>Tests passed</dt>
        <dd><span class="num"><?= e($c['passedTests']) ?></span></dd>
      </div>
      <div class="tile">
        <dt>Skills Proficient or better</dt>
        <dd><span class="num"><?= e($c['proficient']) ?></span></dd>
      </div>
      <div class="tile">
        <dt>Skills Mastered</dt>
        <dd><span class="num"><?= e($c['mastered']) ?></span></dd>
      </div>
    </dl>
    <p class="hero-note">One pass makes a skill Proficient. A second pass 7 or more days later, one of the two a playing check, makes it Mastered.</p>
  </div>
</section>

<?php if ($x['empty']): ?>
<section class="card">
  <p class="empty">No tests are set up yet. Run <code>php bin/sync-assessments.php</code> on the server.</p>
</section>
<?php else: ?>
<section class="card" aria-labelledby="h-suggest">
  <h2 id="h-suggest">Ready for a test</h2>
<?php if ($x['suggest'] === []): ?>
  <p class="empty">Nothing is waiting. Skills you are practising and mastered skills due for review show up here. You can take any test below at any time.</p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($x['suggest'] as $s): ?>
    <li><a href="<?= e($s['href']) ?>"><?= e($s['name']) ?></a><span class="muted"><?= e($s['why']) ?></span></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<?php if ($x['recent'] !== []): ?>
<section class="card" aria-labelledby="h-recent">
  <h2 id="h-recent">Recent results</h2>
  <ul class="rows">
<?php foreach ($x['recent'] as $r): ?>
    <li><a href="<?= e($r['href']) ?>"><?= e($r['title']) ?></a>
      <span class="muted"><?= e($r['date']) ?> · <?= e($r['score']) ?>% · <span class="result <?= $r['passed'] ? 'pass' : 'fail' ?>"><?= $r['passed'] ? 'Passed' : 'Not passed' ?></span></span></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php foreach ($x['pillars'] as $p): ?>
<section class="card test-pillar" aria-labelledby="h-p-<?= e($p['code']) ?>">
  <details>
    <summary>
      <h2 id="h-p-<?= e($p['code']) ?>"><?= e($p['name']) ?></h2>
      <span class="muted"><?= e($p['proficient']) ?> of <?= e($p['withTests']) ?> skills Proficient or better</span>
    </summary>
    <ul class="test-skills">
<?php foreach ($p['skills'] as $s): ?>
      <li>
        <span class="ts-name"><a href="<?= e($s['href']) ?>"><?= e($s['name']) ?></a> <?= $partial('pill', ['level' => $s['level'], 'label' => $s['levelLabel']]) ?></span>
        <span class="ts-tests">
<?php foreach ($s['tests'] as $t): ?>
          <a class="test-link state-<?= e($t['state']) ?>" href="<?= e($t['href']) ?>"><?= e($t['label']) ?><?php if ($t['state'] === 'passed'): ?> <span class="tl-state">passed</span><?php elseif ($t['state'] === 'tried'): ?> <span class="tl-state">best <?= e($t['best']) ?>%</span><?php endif; ?></a>
<?php endforeach; ?>
        </span>
      </li>
<?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endforeach; ?>
<?php endif; ?>
