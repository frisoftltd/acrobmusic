<?php
/** @var array<string,mixed> $x Overview model from PracticeService::overview @var ?array $flash @var string $csrfField */
$st = $x['stats'];
?>
<section class="hero practice-hero" aria-labelledby="h-practice">
  <div class="fretmotif" aria-hidden="true"></div>
  <div class="hero-inner">
    <p class="eyebrow"><?= e($x['todayLabel']) ?></p>
    <h1 id="h-practice">Practice</h1>
    <dl class="tiles">
      <div class="tile">
        <dt>Streak (practice days in a row)</dt>
        <dd><span class="num"><?= e($st['streak']) ?></span> <?= $st['streak'] === 1 ? 'day' : 'days' ?></dd>
      </div>
      <div class="tile">
        <dt>Sessions this week</dt>
        <dd><span class="num"><?= e($st['sessionsWeek']) ?></span> of <?= e($st['sessionsPlanned']) ?></dd>
      </div>
      <div class="tile">
        <dt>Minutes this week</dt>
        <dd><span class="num"><?= e($st['minutesWeek']) ?></span> of <?= e($st['minutesPlanned']) ?></dd>
      </div>
    </dl>
    <p class="hero-note">Rest days never break the streak: it counts your chosen practice days.</p>
  </div>
</section>

<?php if ($flash !== null): ?>
<p class="flash <?= $flash['ok'] ? 'flash-done' : 'flash-error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php if (!$x['hasPlan']): ?>
<section class="card next" aria-labelledby="h-start">
  <h2 id="h-start">Choose your practice days to start</h2>
  <p>Three 30-minute sessions on each practice day, on 3 to 5 days a week. Pick your days below and today's sessions appear here.</p>
  <p><a class="button" href="#plan">Choose days</a></p>
</section>
<?php else: ?>
<section class="card" aria-labelledby="h-today" id="today">
  <h2 id="h-today">Today</h2>
<?php if ($x['todaySessions'] !== []): ?>
  <ol class="today-list">
<?php foreach ($x['todaySessions'] as $s): ?>
    <li class="today-session status-<?= e($s['status']) ?>">
      <div class="ts-head">
        <span class="ts-slot"><?= $s['slot'] !== null ? 'Session ' . e($s['slot']) : 'Session' ?></span>
        <span class="ts-focus"><?= e($s['focusName']) ?></span>
        <span class="ts-state"><?= e($s['statusLabel']) ?><?= $s['key'] !== null ? ' · key of ' . e($s['key']) : '' ?></span>
      </div>
      <ul class="ts-items">
<?php foreach ($s['items'] as $t): ?>
        <li><?= e($t) ?></li>
<?php endforeach; ?>
      </ul>
      <a class="button<?= $s['status'] === 'done' ? '' : ' primary-outline' ?>" href="<?= e($s['href']) ?>"><?= $s['status'] === 'done' ? 'See the log' : ($s['status'] === 'active' ? 'Carry on' : 'Start session ' . e($s['slot'] ?? '')) ?></a>
    </li>
<?php endforeach; ?>
  </ol>
<?php elseif (!$x['isPlanDay']): ?>
  <p>Today is a rest day in your plan. Rest helps what you practised settle in.</p>
  <form method="post" action="/practice/today">
    <?= $csrfField ?>
    <button type="submit" class="button">Practise anyway</button>
  </form>
<?php else: ?>
  <p class="empty">Nothing could be planned for today: no skill has a lesson or drill yet.</p>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="h-week">
  <h2 id="h-week">This week</h2>
  <ol class="week">
<?php foreach ($x['week'] as $d): ?>
    <li class="week-day<?= $d['isToday'] ? ' is-today' : '' ?><?= $d['isPlanDay'] ? '' : ' is-rest' ?>">
      <span class="wd-name"><abbr title="<?= e($d['dayName']) ?>"><?= e($d['dayShort']) ?></abbr> <span class="muted small"><?= e($d['label']) ?></span><?= $d['isToday'] ? ' <span class="here">Today</span>' : '' ?></span>
<?php if ($d['sessions'] === []): ?>
      <span class="muted small">Rest</span>
<?php else: ?>
      <ul class="wd-sessions">
<?php foreach ($d['sessions'] as $s): ?>
        <li class="wd-s status-<?= e($s['status']) ?>">
<?php if ($s['href'] !== null): ?>
          <a href="<?= e($s['href']) ?>"><?= e($s['focusShort']) ?></a>
<?php else: ?>
          <span><?= e($s['focusShort']) ?></span>
<?php endif; ?>
          <span class="muted small"><?= e($s['statusLabel']) ?></span>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </li>
<?php endforeach; ?>
  </ol>
  <p class="muted small">The focus of each session is fixed by your plan. What you practise in it is chosen on the day, from your skill levels and lessons at that moment.</p>
</section>

<div class="grid panels">
  <section class="card" aria-labelledby="h-plan" id="plan">
    <h2 id="h-plan">Your plan</h2>
    <form method="post" action="/practice/plan" class="plan-form">
      <?= $csrfField ?>
      <fieldset>
        <legend>Practice days (choose 3 to 5)</legend>
        <div class="day-picks">
<?php foreach ($x['dayNames'] as $i => $name): ?>
          <label><input type="checkbox" name="days[]" value="<?= e($i) ?>"<?= in_array($i, $x['days'], true) ? ' checked' : '' ?>> <?= e($name) ?></label>
<?php endforeach; ?>
        </div>
      </fieldset>
      <button type="submit" class="button primary-outline"><?= $x['hasPlan'] ? 'Save days' : 'Start my plan' ?></button>
    </form>
    <h3 class="small-h">Every session: 30 minutes</h3>
    <ol class="block-list">
<?php foreach ($x['blocks'] as $b): ?>
      <li><span><?= e($b['name']) ?></span> <span class="muted num"><?= e($b['minutes']) ?> min</span></li>
<?php endforeach; ?>
    </ol>
    <h3 class="small-h">Main focus each week</h3>
    <ul class="rows">
<?php foreach ($x['focusCounts'] as $f): ?>
      <li><span><?= e($f['name']) ?></span> <span class="muted num"><?= e($f['sessions']) ?> <?= $f['sessions'] === 1 ? 'session' : 'sessions' ?></span></li>
<?php endforeach; ?>
    </ul>
  </section>

  <section class="card" aria-labelledby="h-minutes">
    <h2 id="h-minutes">Minutes by pillar, last 30 days</h2>
<?php if ($x['pillarMinutes']['empty']): ?>
    <p class="empty">No practice logged yet.</p>
<?php endif; ?>
    <ul class="bars">
<?php foreach ($x['pillarMinutes']['rows'] as $r): ?>
      <li>
        <span class="bar-label"><?= e($r['name']) ?> <span class="muted num"><?= e($r['minutes']) ?> min</span></span>
        <svg class="bar" viewBox="0 0 100 3" width="100%" height="8" preserveAspectRatio="none" aria-hidden="true"><rect class="bar-fill" x="0" y="0" width="<?= e($r['width']) ?>" height="3"/></svg>
      </li>
<?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="card" aria-labelledby="h-history">
  <h2 id="h-history">Recent sessions</h2>
<?php if ($x['recent'] === []): ?>
  <p class="empty">No sessions logged yet. Finished sessions show here with what you played.</p>
<?php else: ?>
  <ol class="history">
<?php foreach ($x['recent'] as $r): ?>
    <li>
      <a href="<?= e($r['href']) ?>"><strong><?= e($r['date']) ?></strong> · <?= e($r['title']) ?></a>
      <span class="muted small num"><?= e($r['minutes']) ?> min</span>
      <ul class="h-items">
<?php foreach ($r['items'] as $i): ?>
        <li class="<?= $i['done'] ? 'done' : 'skipped' ?>"><?= $i['done'] ? '✓' : '–' ?> <?= e($i['title']) ?><?= $i['result'] !== null ? ' · ' . e($i['result']) : '' ?></li>
<?php endforeach; ?>
      </ul>
    </li>
<?php endforeach; ?>
  </ol>
<?php endif; ?>
</section>
