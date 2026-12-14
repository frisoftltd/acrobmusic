<?php
/** @var array<string,mixed> $d Dashboard view model from DashboardService @var callable $partial */
$stats = $d['stats'];
$practice = $d['practice'];
$next = $d['nextUp'];
$lib = $d['library'];
?>
<section class="hero" aria-labelledby="h-welcome">
  <div class="fretmotif" aria-hidden="true"></div>
  <div class="hero-inner">
    <p class="eyebrow"><?= e($d['today']) ?></p>
    <h1 id="h-welcome">Welcome back, <?= e($d['welcome']) ?></h1>
    <dl class="tiles">
      <div class="tile">
        <dt>Practice streak</dt>
        <dd><span class="num"><?= e($stats['streak']) ?></span> <?= $stats['streak'] === 1 ? 'day' : 'days' ?></dd>
      </div>
      <div class="tile">
        <dt>Minutes, last 7 days</dt>
        <dd><span class="num"><?= e($stats['minutes7']) ?></span> min</dd>
      </div>
      <div class="tile">
        <dt>Skills at Proficient or above</dt>
        <dd><span class="num"><?= e($stats['proficient']) ?></span> of <?= e($stats['skillsTotal']) ?></dd>
      </div>
    </dl>
<?php if ($practice['emptyMessage'] !== null): ?>
    <p class="hero-note"><?= e($practice['emptyMessage']) ?></p>
<?php endif; ?>
    <p class="hero-cta"><a class="button" href="/practice"><?= $practice['hasPlan'] ? 'Today\'s practice' : 'Plan my practice' ?></a><?= $practice['streakByPlan'] ? ' <span class="muted small">The streak counts your planned practice days.</span>' : '' ?></p>
  </div>
</section>

<section class="card next" aria-labelledby="h-next">
  <h2 id="h-next"><?= e($next['heading']) ?></h2>
<?php if ($next['skill'] !== null): ?>
  <p class="next-skill"><a href="<?= e($next['skill']['href']) ?>"><?= e($next['skill']['name']) ?></a></p>
  <p class="muted">In <?= e($next['pillarName']) ?>. Now: <strong><?= e($next['skill']['levelLabel']) ?></strong>.
<?php if ($next['skill']['nextRule'] !== null): ?>
    To reach <strong><?= e($next['skill']['nextLabel']) ?></strong>: <?= e($next['skill']['nextRule']) ?>
<?php endif; ?>
  </p>
<?php else: ?>
  <p class="muted"><?= e($next['message']) ?></p>
<?php endif; ?>
</section>

<h2 class="section-title" id="h-pillars">Pillars</h2>
<div class="grid pillars" aria-labelledby="h-pillars">
<?php foreach ($d['pillars'] as $p): ?>
  <a class="card pillar-card" href="<?= e($p['href']) ?>">
    <span class="pc-head">
      <span class="pc-name"><?= e($p['name']) ?></span>
      <span class="muted small">Priority <?= e($p['priority']) ?></span>
    </span>
    <span class="pc-body">
      <?= $partial('ring', ['pct' => $p['ringPercent']]) ?>
      <span class="pc-facts">
        <span><strong class="num"><?= e($p['skillTotal']) ?></strong> <?= $p['skillTotal'] === 1 ? 'skill' : 'skills' ?></span>
<?php if ($p['skillsMessage'] !== null): ?>
        <span class="muted small"><?= e($p['skillsMessage']) ?></span>
<?php else: ?>
        <span class="muted small"><?= e($p['proficientPlus']) ?> at Proficient or above</span>
<?php endif; ?>
<?php if ($p['lessonsMessage'] !== null): ?>
        <span class="muted small">No lessons published for this pillar yet.</span>
<?php else: ?>
        <span class="muted small"><?= e($p['lessonsCompleted']) ?> of <?= e($p['lessonsPublished']) ?> lessons completed</span>
<?php endif; ?>
      </span>
    </span>
    <?= $partial('levelbar', ['levels' => $p['levels']]) ?>
  </a>
<?php endforeach; ?>
</div>

<div class="grid panels">
  <section class="card" aria-labelledby="h-continue">
    <h2 id="h-continue">Continue learning</h2>
<?php if ($d['continue']['emptyMessage'] !== null): ?>
    <p class="empty"><?= e($d['continue']['emptyMessage']) ?></p>
<?php else: ?>
    <ul class="rows">
<?php foreach ($d['continue']['items'] as $i): ?>
      <li><span><?php if ($i['href'] !== null): ?><a href="<?= e($i['href']) ?>"><?= e($i['title']) ?></a><?php else: ?><?= e($i['title']) ?><?php endif; ?></span><span class="muted"><?= e($i['sectionsDone']) ?> of 8 sections done</span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>

  <section class="card" aria-labelledby="h-reviews">
    <h2 id="h-reviews">Reviews due</h2>
<?php if ($d['reviews']['emptyMessage'] !== null): ?>
    <p class="empty"><?= e($d['reviews']['emptyMessage']) ?></p>
<?php else: ?>
    <ul class="rows">
<?php foreach ($d['reviews']['items'] as $i): ?>
      <li><span><?= e($i['name']) ?></span><span class="muted">due <?= e($i['due']) ?></span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>

  <section class="card" aria-labelledby="h-assess">
    <h2 id="h-assess">Recent assessments</h2>
<?php if ($d['assessments']['emptyMessage'] !== null): ?>
    <p class="empty"><?= e($d['assessments']['emptyMessage']) ?></p>
<?php else: ?>
    <ul class="rows">
<?php foreach ($d['assessments']['items'] as $i): ?>
      <li>
        <span><?= e($i['title']) ?></span>
        <span class="muted"><?= $i['score'] === null ? '' : e($i['score']) . '%, ' ?><?= $i['passed'] ? 'Passed' : 'Not passed' ?>, <?= e($i['date']) ?></span>
      </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <p class="small"><a href="/tests">Open the tests</a></p>
  </section>

  <section class="card" aria-labelledby="h-ear">
    <h2 id="h-ear">Ear training <span class="muted small">(last 30 days)</span></h2>
<?php if ($d['ear']['emptyMessage'] !== null): ?>
    <p class="empty"><?= e($d['ear']['emptyMessage']) ?></p>
<?php else: ?>
    <ul class="rows">
<?php foreach ($d['ear']['rows'] as $r): ?>
      <li><span><?= e($r['label']) ?></span><span class="muted"><?= e($r['correct']) ?> of <?= e($r['answered']) ?> (<?= e($r['percent']) ?>%)</span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>
</div>

<section class="card library-strip" aria-labelledby="h-lib">
  <h2 id="h-lib">Reference library</h2>
  <ul class="strip">
    <li><a href="<?= e($lib['chordHref']) ?>"><strong class="num"><?= e($lib['chordTypes']) ?></strong> <?= $lib['chordTypes'] === 1 ? 'chord type' : 'chord types' ?></a></li>
    <li><a href="<?= e($lib['scaleHref']) ?>"><strong class="num"><?= e($lib['scaleTypes']) ?></strong> <?= $lib['scaleTypes'] === 1 ? 'scale or mode' : 'scales and modes' ?></a></li>
    <li><a href="<?= e($lib['progressionHref']) ?>"><strong class="num"><?= e($lib['progressions']) ?></strong> <?= $lib['progressions'] === 1 ? 'progression' : 'progressions' ?></a></li>
    <li><a href="/fretboard"><strong class="num"><?= e($lib['tunings']) ?></strong> <?= $lib['tunings'] === 1 ? 'built-in tuning' : 'built-in tunings' ?></a></li>
  </ul>
</section>
