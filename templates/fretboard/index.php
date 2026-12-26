<?php
/** @var array<string,mixed> $f Page model from FretboardService */
$sel = $f['selected'];
?>
<section class="card fb-head">
  <p class="eyebrow">Fretboard</p>
  <h1>See any chord or scale on the neck</h1>
  <p class="muted">Pick a root, major or minor, and a chord, scale or mode. Every place it falls lights up, spelled for the key and coloured by the job each note does. Tap a note to hear it.</p>

  <form id="fb-form" class="fb-controls" method="get" action="/fretboard">
    <div class="field">
      <label for="fb-root">Root</label>
      <select id="fb-root" name="root">
<?php foreach ($f['roots'] as $r): ?>
        <option value="<?= e($r['value']) ?>"<?= $r['value'] === $sel['root'] ? ' selected' : '' ?>><?= e($r['label']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field js-only">
      <label for="fb-quality">Major or minor</label>
      <select id="fb-quality">
        <option value="major">Major</option>
        <option value="minor">Minor</option>
        <option value="other">Neither (dim, aug, sus)</option>
        <option value="any">Show all</option>
      </select>
    </div>
    <div class="field field-wide">
      <label for="fb-shape">Chord or scale</label>
      <select id="fb-shape" name="shape">
        <option value=""<?= $sel['shape'] === '' ? ' selected' : '' ?>>None: show every note</option>
<?php foreach ($f['shapeGroups'] as $group => $options): ?>
        <optgroup label="<?= e($group) ?>">
<?php foreach ($options as $o): ?>
          <option value="<?= e($o['id']) ?>"<?= $o['id'] === $sel['shape'] ? ' selected' : '' ?>><?= e($o['label']) ?></option>
<?php endforeach; ?>
        </optgroup>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field field-wide-phone">
      <label for="fb-tuning">Tuning</label>
      <select id="fb-tuning" name="tuning">
<?php foreach ($f['tunings'] as $t): ?>
        <option value="<?= e($t['code']) ?>"<?= $t['code'] === $sel['tuning'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field js-only">
      <label for="fb-labels">Labels</label>
      <select id="fb-labels">
        <option value="notes">Note names</option>
        <option value="intervals">Intervals</option>
        <option value="none">None</option>
      </select>
    </div>
    <div class="field js-only">
      <label for="fb-frets">Frets</label>
      <select id="fb-frets">
        <option value="12">0 to 12</option>
        <option value="15">0 to 15</option>
        <option value="24">0 to 24</option>
      </select>
    </div>
    <div class="field js-only" id="fb-flats-field">
      <label for="fb-flats">Black keys as</label>
      <select id="fb-flats">
        <option value="sharps">Sharps</option>
        <option value="flats">Flats</option>
      </select>
    </div>
    <div class="checks js-only">
      <label><input type="checkbox" id="fb-lefty"> Left-handed</label>
      <label><input type="checkbox" id="fb-sound" checked> Sound</label>
    </div>
    <p class="muted small js-only fb-save-note">Tuning, frets, labels and left-handed view are saved to your account.</p>
    <p class="alert js-only" id="fb-save-status" role="status" aria-live="polite"></p>
    <div class="no-js">
      <button type="submit" class="button">Show</button>
    </div>
  </form>
</section>

<section class="card fb-stage" aria-labelledby="fb-shape-title">
  <div id="fb-shape-panel">
    <h2 id="fb-shape-title"><?= e($f['title']) ?></h2>
    <p class="fb-quality" id="fb-quality-note"<?= $f['quality'] === null ? ' hidden' : '' ?>><strong class="fb-badge" id="fb-quality-badge"><?= e($f['quality']['badge'] ?? '') ?></strong> <span id="fb-quality-why"><?= e($f['quality']['why'] ?? '') ?></span></p>
    <ul class="chips fb-legend" id="fb-legend" aria-label="Notes in this chord or scale">
<?php foreach ($f['legend'] as $l): ?>
      <li class="chip role-<?= e($l['role']) ?>"><?= e($l['text']) ?></li>
<?php endforeach; ?>
    </ul>
    <div id="fb-suggest" class="fb-suggest"<?= $f['suggest'] === null ? ' hidden' : '' ?>>
<?php if ($f['suggest'] !== null): ?>
      <p>This spelling needs double sharps or flats. Most players write it from <?= e($f['suggest']) ?>.</p>
<?php endif; ?>
    </div>
    <p class="muted small" id="fb-key-help">Square: the root. Solid circle: 3rd, 5th, 6th or 7th. Ring: 2nd, 4th, 9th, 11th, 13th and other colour tones.</p>
    <div class="fb-position js-only" id="fb-position-field">
      <label for="fb-position">Position</label>
      <select id="fb-position"><option value="">Whole neck</option></select>
      <p class="muted small" id="fb-position-help" aria-live="polite"></p>
    </div>
    <p class="js-only fb-stage-buttons">
      <button type="button" class="button" id="fb-play">Play the scale</button>
      <button type="button" class="button" id="fb-voicing-clear" hidden>Show every chord tone again</button>
    </p>
  </div>

  <p class="fb-drill-banner js-only" id="fb-drill-banner" aria-hidden="true" hidden></p>
  <div class="fb-scroll" id="fb-board">
    <noscript><p class="empty">The interactive fretboard needs JavaScript. The notes of your choice are listed above.</p></noscript>
  </div>
  <p class="fb-tapped js-only" id="fb-tapped" aria-live="polite">Tap or click any fret to hear it and see what it is. With a keyboard, tab to the neck and use the arrow keys and Enter.</p>
</section>

<section class="card fb-voicings js-only" id="voicings" aria-labelledby="h-voicings" hidden>
  <h2 id="h-voicings">Chord shapes</h2>
  <p class="muted small" id="fb-voicings-help">Tap a shape to hear it strummed and see it on the neck. Numbers in the dots are fingers (1 index to 4 little finger); the square is the root; the row underneath names each string's interval. × = do not play, ○ = open string.</p>
  <ul class="cd-grid" id="fb-voicing-list"></ul>
</section>

<section class="card fb-drill js-only" id="fb-drill" aria-labelledby="h-drill">
  <h2 id="h-drill">Find the note</h2>
  <div id="fb-drill-start">
    <p class="muted">The app names a note. Tap every place it appears from fret 0 to 12, on every string, in the tuning above.</p>
    <button type="button" class="button" id="fb-drill-start-btn">Start the drill</button>
  </div>
  <div id="fb-drill-active" hidden>
    <p class="fb-drill-status" id="fb-drill-status" tabindex="-1" aria-live="polite"></p>
    <p class="fb-drill-buttons">
      <button type="button" class="button" id="fb-drill-next" hidden>Next note</button>
      <button type="button" class="button" id="fb-drill-giveup">Show me</button>
      <button type="button" class="button" id="fb-drill-stop">Stop</button>
    </p>
    <p class="muted small" id="fb-drill-score"></p>
    <p class="muted small">Drill scores are not saved on this page. When a practice session gives you this drill, type your accuracy into its log.</p>
  </div>
</section>

<div id="fb-csrf" hidden><?= $csrfField ?></div>
<script type="application/json" id="fretboard-data"><?= $f['json'] ?></script>
