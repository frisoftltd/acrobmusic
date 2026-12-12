<?php
/** @var array<string,mixed> $d Dashboard view model from DashboardService */
$practice = $d['practice'];
?>
<header class="page-head">
  <h1>Welcome back, <?= e($d['welcome']) ?></h1>
  <p class="muted"><?= e($d['today']) ?></p>
</header>

<section class="card" aria-labelledby="h-practice">
  <h2 id="h-practice">Practice</h2>
<?php if ($practice['emptyMessage'] !== null): ?>
  <p class="empty"><?= e($practice['emptyMessage']) ?></p>
<?php else: ?>
  <dl class="stats">
    <div><dt>Current streak</dt><dd><?= e($practice['streak']) ?> <?= $practice['streak'] === 1 ? 'day' : 'days' ?></dd></div>
    <div><dt>Last 7 days: sessions</dt><dd><?= e($practice['sessions7']) ?></dd></div>
    <div><dt>Last 7 days: minutes</dt><dd><?= e($practice['minutes7']) ?></dd></div>
  </dl>
<?php endif; ?>
</section>

<section class="card" aria-labelledby="h-skills">
  <h2 id="h-skills">Skills by pillar</h2>
<?php foreach ($d['pillars'] as $p): ?>
  <article class="pillar">
    <h3><?= e($p['name']) ?></h3>
<?php if ($p['skillsMessage'] !== null): ?>
    <p class="empty"><?= e($p['skillsMessage']) ?></p>
<?php else: ?>
    <?php
    $summary = [];
    foreach ($p['levels'] as $lv) {
        $summary[] = $lv['label'] . ' ' . $lv['count'];
    }
    ?>
    <svg class="levelbar" viewBox="0 0 100 3" preserveAspectRatio="none" role="img"
         aria-label="<?= e('Skill levels: ' . implode(', ', $summary)) ?>">
<?php foreach ($p['levels'] as $lv): ?>
<?php if ($lv['count'] > 0): ?>
      <rect class="lv<?= e($lv['level']) ?>" x="<?= e($lv['x']) ?>" y="0" width="<?= e($lv['width']) ?>" height="3"/>
<?php endif; ?>
<?php endforeach; ?>
    </svg>
    <ul class="legend">
<?php foreach ($p['levels'] as $lv): ?>
      <li><span class="swatch lv<?= e($lv['level']) ?>" aria-hidden="true"></span><?= e($lv['label']) ?> <strong><?= e($lv['count']) ?></strong></li>
<?php endforeach; ?>
    </ul>
    <p><?= e($p['proficientPlus']) ?> of <?= e($p['skillTotal']) ?> skills at Proficient or above</p>
<?php endif; ?>
<?php if ($p['lessonsMessage'] !== null): ?>
    <p class="empty"><?= e($p['lessonsMessage']) ?></p>
<?php else: ?>
    <p><?= e($p['lessonsCompleted']) ?> of <?= e($p['lessonsPublished']) ?> lessons completed</p>
<?php endif; ?>
  </article>
<?php endforeach; ?>
</section>

<section class="card" aria-labelledby="h-continue">
  <h2 id="h-continue">Continue learning</h2>
<?php if ($d['continue']['emptyMessage'] !== null): ?>
  <p class="empty"><?= e($d['continue']['emptyMessage']) ?></p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($d['continue']['items'] as $i): ?>
    <li><span><?= e($i['title']) ?></span><span class="muted"><?= e($i['sectionsDone']) ?> of 8 sections done</span></li>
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
</section>

<section class="card" aria-labelledby="h-ear">
  <h2 id="h-ear">Ear training <span class="muted">(last 30 days)</span></h2>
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

<section class="card" aria-labelledby="h-lib">
  <h2 id="h-lib">Reference library</h2>
  <p><?= e($d['library']['summary']) ?></p>
</section>
