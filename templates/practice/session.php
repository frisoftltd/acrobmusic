<?php
/** @var array<string,mixed> $x Session model from PracticeService::sessionPage @var ?array $flash @var string $csrfField */
$done = $x['done'];
$ro = $done ? ' disabled' : '';
$jsBlocks = array_map(static fn (array $b): array => [
    'id' => $b['id'], 'name' => $b['blockName'], 'minutes' => $b['minutes'], 'backing' => $b['backing'], 'quiz' => $b['quiz'],
    'measure' => $b['measure'],
], $x['blocks']);
$fmt = static fn (?float $v): string => $v === null ? '' : rtrim(rtrim(sprintf('%.1F', $v), '0'), '.');
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/practice">Practice</a></li>
    <li aria-current="page"><?= e($x['title']) ?></li>
  </ol>
</nav>

<section class="card session-head">
  <p class="eyebrow"><?= e($x['dateLabel']) ?> · key of the day: <?= e($x['keyLabel']) ?></p>
  <h1><?= e($x['title']) ?></h1>
<?php if ($done): ?>
  <p><span class="badge done">Logged</span> <span class="muted"><?= e($x['actualMinutes']) ?> minutes practised.</span></p>
<?php else: ?>
  <p class="muted">Four timed blocks, <?= e($x['plannedMinutes']) ?> minutes.</p>
  <details class="small session-how">
    <summary>How a session works</summary>
    <ol>
      <li>Press Start on the timer. It counts down each block and chimes when its time is up. Next block moves on early.</li>
      <li>In each block, read "What is this", look at the tab and diagrams, and press Play to hear how it should sound. You can slow the tempo down.</li>
      <li>Play it yourself with the metronome (in the timer), following the steps.</li>
      <li>Fill in "Log this block", then at the bottom press Log this session. Your progress updates.</li>
    </ol>
    <p>Reading tab: the six lines are the strings, the high E string on top. A number is the fret to press, 0 is an open string. Letters above or between the numbers: h = hammer-on, p = pull-off, s = slide, ~ = vibrato. 9b11 means bend fret 9 up to the pitch of fret 11; an r after it means let the bend back down. The counts on top (1 &amp; 2 &amp;) are the beats; the line under the tab names each note and its degree.</p>
  </details>
<?php endif; ?>
  <p class="small"><a href="/tutor?session=<?= e($x['id']) ?>">Ask the tutor about this session</a></p>
<?php if ($flash !== null): ?>
  <div class="flash <?= $flash['ok'] ? 'flash-done' : 'flash-error' ?>" role="status" id="log-result">
    <p><?= e($flash['message']) ?></p>
<?php if ($flash['changes'] !== []): ?>
    <ul class="changes">
<?php foreach ($flash['changes'] as $c): ?>
      <li<?= $c['up'] ? ' class="up"' : '' ?>><strong><?= e($c['skill']) ?></strong>: <?= e($c['text']) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </div>
<?php endif; ?>
</section>

<?php if (!$done): ?>
<section class="card timer" id="timer" aria-labelledby="h-timer" hidden>
  <h2 id="h-timer" class="sr-only">Session timer</h2>
  <ol class="timer-blocks" aria-label="Blocks">
<?php foreach ($x['blocks'] as $i => $b): ?>
    <li data-i="<?= e($i) ?>"><span class="tb-name"><?= e($b['blockName']) ?></span> <span class="tb-min num"><?= e($b['minutes']) ?>′</span></li>
<?php endforeach; ?>
  </ol>
  <p class="timer-now"><span class="timer-block">Ready</span> <span class="timer-clock num" role="timer" aria-live="off">00:00</span></p>
  <p class="timer-total muted small num" aria-live="polite"></p>
  <div class="timer-buttons">
    <button type="button" class="button primary-outline t-start">Start</button>
    <button type="button" class="button t-pause" hidden>Pause</button>
    <button type="button" class="button t-next">Next block</button>
    <button type="button" class="linkish t-reset">Reset timer</button>
  </div>
  <div class="metro">
    <label>Metronome <select class="m-bpm" aria-label="Metronome tempo">
<?php foreach ([50, 60, 70, 80, 90, 100, 110, 120, 140, 160] as $t): ?>
      <option value="<?= $t ?>"<?= $t === 70 ? ' selected' : '' ?>><?= $t ?> BPM</option>
<?php endforeach; ?>
    </select></label>
    <button type="button" class="button m-toggle" aria-pressed="false">Click on</button>
    <label class="lw-check"><input type="checkbox" class="t-chime" checked> Chime at block end</label>
  </div>
</section>
<?php endif; ?>

<form method="post" action="/practice/session/<?= e($x['id']) ?>/finish" id="log" class="session-form">
  <?= $csrfField ?>
<?php foreach ($x['blocks'] as $i => $b): ?>
  <section class="card block block-<?= e($b['block']) ?>" id="b-<?= e($i) ?>" aria-labelledby="h-b<?= e($i) ?>">
    <p class="eyebrow"><?= e($i + 1) ?>. <?= e($b['blockName']) ?> · <?= e($b['minutes']) ?> minutes</p>
    <h2 id="h-b<?= e($i) ?>"><?= e($b['title']) ?></h2>
    <p class="why small"><span class="muted">Why this:</span> <?= e($b['reason']) ?> <a href="<?= e($b['skillHref']) ?>"><?= e($b['skillName']) ?></a></p>
    <details class="guide"<?= $done ? '' : ' open' ?>>
      <summary>What is this and how do I do it?</summary>
<?php if ($b['guide']['what'] !== null): ?>
      <p><?= e($b['guide']['what']) ?></p>
<?php endif; ?>
      <p class="muted small"><?= e($b['guide']['how']) ?></p>
<?php if ($b['guide']['lesson'] !== null): ?>
      <p class="small"><?= e($b['guide']['lesson']) ?></p>
<?php endif; ?>
<?php if ($b['guide']['listen'] !== null): ?>
      <p class="small"><strong>It should sound like this:</strong> <?= e($b['guide']['listen']) ?></p>
<?php endif; ?>
<?php if ($b['guide']['mistakes'] !== []): ?>
      <p class="small"><strong>Watch out for:</strong></p>
      <ul class="small guide-mistakes">
<?php foreach ($b['guide']['mistakes'] as $m): ?>
        <li><?= e($m) ?></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </details>
    <h3 class="small-h">Steps</h3>
    <ol class="steps-list">
<?php foreach ($b['steps'] as $step): ?>
      <li><?= e($step) ?></li>
<?php endforeach; ?>
    </ol>
<?php if ($b['visuals'] !== []): ?>
    <h3 class="small-h">See it and hear it</h3>
    <div class="block-visuals">
<?php foreach ($b['visuals'] as $n): ?>
      <?= \App\Modules\Lessons\WidgetHtml::render($n, $x['widgets'][$n]) ?>
<?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($b['links'] !== []): ?>
    <p class="block-links">
<?php foreach ($b['links'] as $l): ?>
      <a class="button" href="<?= e($l['href']) ?>" target="_blank" rel="noopener"><?= e($l['label']) ?></a>
<?php endforeach; ?>
    </p>
<?php endif; ?>
<?php if ($b['backing'] !== null): ?>
    <figure class="lw lw-backing" data-b="<?= e($i) ?>">
      <figcaption><span class="lw-title"><?= e($b['backing']['title']) ?></span> <span class="muted small">looped</span></figcaption>
      <ol class="lw-chart" aria-label="Chords in order">
<?php foreach ($b['backing']['chords'] as $c): ?>
        <li class="beats-<?= e($c['beats']) ?>"><span class="roman"><?= e($c['roman']) ?></span><span class="sym"><?= e($c['symbol']) ?></span><span class="muted small"><?= e($c['beats']) ?> beats</span></li>
<?php endforeach; ?>
      </ol>
      <div class="lw-controls" hidden>
        <button type="button" class="button lw-play">Play backing track</button>
        <button type="button" class="button secondary lw-stop" hidden>Stop</button>
        <label class="lw-tempo">Tempo <select class="lw-bpm">
<?php foreach ([50, 60, 70, 80, 90, 100, 110, 120, 140] as $t): ?>
          <option value="<?= $t ?>"<?= $t === $b['backing']['tempo'] ? ' selected' : '' ?>><?= $t ?> BPM</option>
<?php endforeach; ?>
        </select></label>
        <label class="lw-check"><input type="checkbox" class="lw-click" checked> Click</label>
        <span class="lw-status muted small" role="status"></span>
      </div>
<?php if ($b['backing']['href'] !== null): ?>
      <p class="small"><a href="<?= e($b['backing']['href']) ?>" target="_blank" rel="noopener">Chord shapes for this progression</a></p>
<?php endif; ?>
    </figure>
<?php endif; ?>
<?php if ($b['quiz'] !== null && !$done): ?>
    <div class="quiz" data-b="<?= e($i) ?>" hidden>
      <div class="quiz-bar">
        <button type="button" class="button primary-outline q-start">Start quiz</button>
        <button type="button" class="button q-replay" hidden>Play again</button>
        <span class="q-score muted small num" role="status"></span>
      </div>
      <p class="q-feedback" role="status"></p>
      <div class="q-choices" role="group" aria-label="Your answer"></div>
    </div>
<?php endif; ?>

    <fieldset class="log-fields">
      <legend>Log this block</legend>
      <details class="small log-help">
        <summary>What do these mean?</summary>
        <ul>
<?php foreach ($b['logHelp'] as $h): ?>
          <li><?= e($h) ?></li>
<?php endforeach; ?>
        </ul>
      </details>
      <label class="check-row"><input type="checkbox" name="item[<?= e($b['id']) ?>][done]" value="1" class="f-done"<?= $b['completed'] ? ' checked' : '' ?><?= $ro ?>> <span>I practised this</span></label>
      <div class="log-row">
        <label>Minutes <input type="number" inputmode="numeric" min="0" max="90" name="item[<?= e($b['id']) ?>][minutes]" class="f-min" value="<?= e($b['actualMinutes'] ?? '') ?>" placeholder="<?= e($b['minutes']) ?>"<?= $ro ?>></label>
<?php if (in_array($b['measure'], ['bpm', 'accuracy'], true)): ?>
        <label><?= e($b['measureLabel']) ?> <input type="number" inputmode="decimal" step="0.1" min="0" max="<?= $b['measure'] === 'accuracy' ? 100 : 400 ?>" name="item[<?= e($b['id']) ?>][result]" class="f-result" value="<?= e($fmt($b['result'])) ?>"<?= $ro ?>></label>
<?php endif; ?>
      </div>
<?php if ($b['target'] !== null || $b['lastResult'] !== null): ?>
      <p class="muted small"><?= $b['target'] !== null ? 'Target: ' . e($fmt($b['target'])) . ($b['measure'] === 'bpm' ? ' BPM' : '%') . '. ' : '' ?><?= $b['lastResult'] !== null ? 'Last time: ' . e($fmt($b['lastResult'])) . ($b['measure'] === 'bpm' ? ' BPM' : '%') . '.' : '' ?></p>
<?php endif; ?>
<?php if (!$done): ?>
      <div class="rating">
        <span class="small">How did it feel? (optional)</span>
<?php for ($r = 1; $r <= 5; $r++): ?>
        <label><input type="radio" name="item[<?= e($b['id']) ?>][rating]" value="<?= $r ?>"> <?= $r ?></label>
<?php endfor; ?>
      </div>
      <label class="notes-label">Notes <input type="text" maxlength="1000" name="item[<?= e($b['id']) ?>][notes]" value="<?= e($b['notes'] ?? '') ?>" placeholder="What to fix next time"></label>
      <p class="small known"><button type="submit" class="linkish" formaction="/practice/session/<?= e($x['id']) ?>/known" name="known_item" value="<?= e($b['id']) ?>" formnovalidate>I already play <?= e($b['skillName']) ?> well: move it to Practising</button></p>
<?php elseif ($b['notes'] !== null): ?>
      <p class="small">Notes: <?= e($b['notes']) ?></p>
<?php endif; ?>
    </fieldset>
  </section>
<?php endforeach; ?>

<?php if (!$done): ?>
  <section class="card finish">
    <label class="notes-label" for="reflection">How did the session go? (optional)</label>
    <textarea id="reflection" name="reflection" rows="3" maxlength="2000" placeholder="One thing that worked, one thing to fix"></textarea>
    <button type="submit" class="button primary-outline log-submit">Log this session</button>
    <p class="muted small">Self-ratings and "already play it well" never lift a skill above Practising; higher levels need a passed assessment. A skill reaches Practising after 3 practice items on 2 different days.</p>
  </section>
<?php elseif ($x['reflection'] !== null): ?>
  <section class="card"><h2 class="small-h">Reflection</h2><p><?= e($x['reflection']) ?></p></section>
<?php endif; ?>
</form>

<script type="application/json" id="lesson-data"><?= json_encode(['widgets' => $x['widgets'], 'tuning' => $x['tuning']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
<script type="application/json" id="practice-data"><?= json_encode(['session' => $x['id'], 'done' => $done, 'blocks' => $jsBlocks], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
