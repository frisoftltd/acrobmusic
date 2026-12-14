<?php
/** @var array<string,mixed> $k Skill page model from LibraryService @var callable $partial */
$skill = $k['skill'];
$d = $k['detail'];
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/dashboard">Dashboard</a></li>
    <li><a href="<?= e($k['pillar']['href']) ?>"><?= e($k['pillar']['name']) ?></a></li>
    <li aria-current="page"><?= e($skill['name']) ?></li>
  </ol>
</nav>

<section class="card skill-head">
  <p class="eyebrow"><?= e($skill['kindLabel']) ?></p>
  <h1><?= e($skill['name']) ?></h1>
  <p>Your level: <?= $partial('pill', ['level' => $skill['level'], 'label' => $skill['levelLabel']]) ?></p>
</section>

<?php if ($d['type'] === 'chord'): ?>
<section class="card" aria-labelledby="h-formula">
  <h2 id="h-formula">Formula</h2>
  <p class="muted">
    <?= e($d['chordName']) ?> · <?= e($d['family']) ?> chord ·
    symbol: <?= $d['symbol'] === '' ? 'none (a plain major chord is written as its root alone)' : e($d['symbol']) ?>
  </p>
  <ul class="tones">
<?php foreach ($d['chips'] as $c): ?>
    <li class="tone role-<?= e($c['role']) ?>">
      <span class="tone-token"><?= e($c['token']) ?></span>
      <span class="tone-name"><?= e($c['name']) ?></span>
      <span class="tone-meta"><?= e($c['semitones']) ?> semitones · <?= e($c['roleLabel']) ?></span>
<?php if ($c['essential']): ?>
      <span class="badge">essential</span>
<?php endif; ?>
    </li>
<?php endforeach; ?>
  </ul>
<?php if ($d['notes'] !== null): ?>
  <p><?= e($d['notes']) ?></p>
<?php endif; ?>
  <p><a class="button" href="<?= e($d['fretboardHref']) ?>">See it on the fretboard</a></p>
</section>

<section class="card" aria-labelledby="h-scales">
  <h2 id="h-scales">Scales that fit</h2>
<?php if ($d['scales'] === []): ?>
  <p class="empty">No scale options are stored for this chord yet.</p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($d['scales'] as $s): ?>
    <li>
      <span><a href="<?= e($s['href']) ?>"><?= e($s['name']) ?></a><?php if ($s['firstChoice']): ?> <span class="badge">First choice</span><?php endif; ?></span>
      <span class="muted"><?= e($s['context']) ?></span>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<?php elseif ($d['type'] === 'scale'): ?>
<section class="card" aria-labelledby="h-formula">
  <h2 id="h-formula">Formula</h2>
  <p class="muted"><?= e($d['scaleName']) ?> · <?= e($d['family']) ?> family</p>
<?php if ($d['mode'] !== null): ?>
  <p>Mode <?= e($d['mode']['degree']) ?> of <a href="<?= e($d['mode']['parentHref']) ?>"><?= e($d['mode']['parentName']) ?></a></p>
<?php endif; ?>
  <ul class="tones">
<?php foreach ($d['chips'] as $c): ?>
    <li class="tone role-<?= e($c['role']) ?>">
      <span class="tone-token"><?= e($c['token']) ?></span>
      <span class="tone-name"><?= e($c['name']) ?></span>
      <span class="tone-meta"><?= e($c['semitones']) ?> semitones · <?= e($c['roleLabel']) ?></span>
    </li>
<?php endforeach; ?>
  </ul>
  <h3>Step pattern</h3>
  <ol class="steps" aria-label="Step pattern: <?= e(implode(' ', $d['steps'])) ?>">
<?php foreach ($d['steps'] as $step): ?>
    <li><?= e($step) ?></li>
<?php endforeach; ?>
  </ol>
  <p class="muted small">W = whole step (2 semitones), H = half step (1), W+H = 3 semitones.</p>
<?php if ($d['notes'] !== null): ?>
  <p><?= e($d['notes']) ?></p>
<?php endif; ?>
  <p><a class="button" href="<?= e($d['fretboardHref']) ?>">See it on the fretboard</a></p>
</section>

<?php if ($d['modesHeading'] !== null): ?>
<section class="card" aria-labelledby="h-modes">
  <h2 id="h-modes"><?= e($d['modesHeading']) ?></h2>
  <ul class="rows">
<?php foreach ($d['modes'] as $m): ?>
    <li><span><a href="<?= e($m['href']) ?>"><?= e($m['name']) ?></a></span><span class="muted">Mode <?= e($m['degree']) ?></span></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="h-chords">
  <h2 id="h-chords">Chords it fits</h2>
<?php if ($d['chords'] === []): ?>
  <p class="empty">No chord options are stored for this scale yet.</p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($d['chords'] as $c): ?>
    <li>
      <span><a href="<?= e($c['href']) ?>"><?= e($c['name']) ?></a> <span class="muted">(<?= e($c['symbol']) ?>)</span><?php if ($c['firstChoice']): ?> <span class="badge">First choice</span><?php endif; ?></span>
      <span class="muted"><?= e($c['context']) ?></span>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<?php elseif ($d['type'] === 'progression'): ?>
<section class="card" aria-labelledby="h-prog">
  <h2 id="h-prog">Progression</h2>
  <p class="muted"><?= e($d['tonality']) ?> · <?= e($d['style']) ?> · <?= e($d['meter']) ?> · <?= e($d['length']) ?></p>
  <ol class="timeline" aria-label="Chords in order">
<?php foreach ($d['timeline'] as $t): ?>
    <li class="<?= e($t['class']) ?>">
      <a href="<?= e($t['href']) ?>">
        <span class="roman"><?= e($t['roman']) ?></span>
        <span class="sym"><?= e($t['symbol']) ?></span>
      </a>
    </li>
<?php endforeach; ?>
  </ol>
  <p class="muted small">Numerals are relative to the key's tonic; each block is as wide as its beats.</p>
<?php if ($d['notes'] !== null): ?>
  <p><?= e($d['notes']) ?></p>
<?php endif; ?>
  <p><a class="button" href="<?= e($d['playHref']) ?>">Play it in any key</a></p>
</section>

<?php else: ?>
<section class="card">
<?php if ($d['tool'] !== null): ?>
  <p><a class="button" href="<?= e($d['tool']['href']) ?>"><?= e($d['tool']['label']) ?></a></p>
<?php endif; ?>
  <p class="empty"><?= e($d['note']) ?> <a href="/practice">Open my practice plan</a></p>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="h-ladder">
  <h2 id="h-ladder">Mastery ladder</h2>
  <?= $partial('ladder', ['ladder' => $k['ladder'], 'note' => $k['ladderNote']]) ?>
</section>

<section class="card" aria-labelledby="h-tests">
  <h2 id="h-tests">Tests</h2>
<?php if ($k['tests'] === []): ?>
  <p class="empty">No tests are set up for this skill yet.</p>
<?php else: ?>
  <p class="muted">Passing a test makes the skill Proficient; a second pass 7 or more days later, one of them the playing check, makes it Mastered.</p>
  <ul class="rows">
<?php foreach ($k['tests'] as $t): ?>
    <li><a href="<?= e($t['href']) ?>"><?= e($t['label']) ?></a><span class="<?= $t['passed'] ? 'badge done' : 'muted' ?>"><?= e($t['result']) ?></span></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>

<section class="card" aria-labelledby="h-lessons">
  <h2 id="h-lessons">Lessons</h2>
<?php if ($k['lessonsMessage'] !== null): ?>
  <p class="empty"><?= e($k['lessonsMessage']) ?></p>
<?php else: ?>
  <ul class="rows">
<?php foreach ($k['lessons'] as $l): ?>
    <li>
      <span><?php if ($l['href'] !== null): ?><a href="<?= e($l['href']) ?>"><?= e($l['title']) ?></a><?php else: ?><?= e($l['title']) ?><?php endif; ?><?php if ($l['summary'] !== null): ?><br><span class="muted small"><?= e($l['summary']) ?></span><?php endif; ?></span>
      <span class="muted"><?= e($l['role']) ?></span>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
