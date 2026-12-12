<?php
/** @var array<string,mixed> $g Page model from ProgressionsService */
$sel = $g['selected'];
?>
<section class="card fb-head">
  <p class="eyebrow">Progressions</p>
  <h1>Play a progression in any key</h1>
  <p class="muted">Pick a progression and a key. Each chord is spelled with its Roman numeral, and shown as a chord shape chosen so your hand moves as little as possible. Press Play to hear it.</p>

  <form id="pg-form" class="pg-controls" method="get" action="/progressions">
    <div class="field field-wide">
      <label for="pg-p">Progression</label>
      <select id="pg-p" name="p">
<?php foreach ($g['progressions'] as $group => $options): ?>
        <optgroup label="<?= e($group) ?>">
<?php foreach ($options as $o): ?>
          <option value="<?= e($o['code']) ?>"<?= $o['code'] === $sel['p'] ? ' selected' : '' ?>><?= e($o['label']) ?></option>
<?php endforeach; ?>
        </optgroup>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="pg-key">Key</label>
      <select id="pg-key" name="key">
<?php foreach ($g['roots'] as $r): ?>
        <option value="<?= e($r['value']) ?>"<?= $r['value'] === $sel['key'] ? ' selected' : '' ?>><?= e($r['label']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="pg-near">Play around</label>
      <select id="pg-near" name="near">
<?php foreach ($g['near'] as $fret => $label): ?>
        <option value="<?= e((string) $fret) ?>"<?= $fret === $sel['near'] ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <input type="hidden" name="scale" value="<?= e($sel['scale']) ?>">
    <div class="no-js">
      <button type="submit" class="button">Show</button>
    </div>
  </form>
</section>

<section class="card" aria-labelledby="pg-title">
  <h2 id="pg-title"><?= e($g['name']) ?> in <?= e($g['keyName']) ?></h2>
  <p class="muted small"><?= e($g['style']) ?> · <?= e($g['meter']) ?> · <?= e($g['length']) ?></p>
<?php if ($g['notes'] !== null): ?>
  <p><?= e($g['notes']) ?></p>
<?php endif; ?>
<?php if ($g['suggest'] !== null): ?>
  <div class="fb-suggest"><p>This key needs double sharps or flats. Most players write it in <a href="<?= e(\App\Modules\Progressions\ProgressionsService::href($sel['p'], $g['suggest'])) ?>&amp;near=<?= e((string) $sel['near']) ?>"><?= e($g['suggestLabel']) ?></a>.</p></div>
<?php endif; ?>
<?php if ($g['error'] !== null): ?>
  <p class="alert"><?= e($g['error']) ?></p>
<?php endif; ?>

  <div class="pg-play js-only">
    <button type="button" class="button" id="pg-play">Play</button>
    <button type="button" class="button" id="pg-stop" hidden>Stop</button>
    <label for="pg-tempo">Tempo</label>
    <select id="pg-tempo">
<?php foreach ([60, 72, 84, 96, 108, 120, 144] as $bpm): ?>
      <option value="<?= $bpm ?>"<?= $bpm === 84 ? ' selected' : '' ?>><?= $bpm ?> beats a minute</option>
<?php endforeach; ?>
    </select>
    <label class="pg-loop"><input type="checkbox" id="pg-loop" checked> Loop</label>
  </div>
  <p class="muted small js-only" id="pg-status" aria-live="polite"></p>

  <ol class="pg-chords" id="pg-chords">
<?php foreach ($g['chords'] as $i => $c): ?>
    <li class="pg-chord" data-index="<?= $i ?>">
      <span class="pg-roman"><?= e($c['roman']) ?></span>
      <a class="pg-symbol" href="<?= e($c['fretboard']) ?>"><?= e($c['display']) ?></a>
      <span class="pg-notes"><?= e($c['notesDisplay']) ?></span>
      <span class="pg-beats"><?= e((string) $c['beats']) ?> beats</span>
      <div class="pg-shape"></div>
    </li>
<?php endforeach; ?>
  </ol>
  <p class="muted small">Tap a chord name to see it on the fretboard, or a chord shape to hear it. Numbers in the dots are fingers; the square is the root.</p>
</section>

<section class="card" aria-labelledby="pg-key-title">
  <h2 id="pg-key-title">Chords in <?= e($g['scaleName']) ?></h2>
  <form class="pg-controls" method="get" action="/progressions" id="pg-scale-form">
    <input type="hidden" name="p" value="<?= e($sel['p']) ?>">
    <input type="hidden" name="key" value="<?= e($sel['key']) ?>">
    <input type="hidden" name="near" value="<?= e((string) $sel['near']) ?>">
    <div class="field field-wide">
      <label for="pg-scale">Scale</label>
      <select id="pg-scale" name="scale">
<?php foreach ($g['scales'] as $code => $label): ?>
        <option value="<?= e($code) ?>"<?= $code === $sel['scale'] ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="no-js">
      <button type="submit" class="button">Show</button>
    </div>
  </form>
  <p class="muted small">Chords built in thirds on each note of the scale. The 7th chords add one more third.</p>
  <div class="table-wrap">
    <table class="pg-table">
      <thead>
        <tr><th scope="col">Scale degree</th><th scope="col">Triad</th><th scope="col">7th chord</th><th scope="col">Notes of the 7th chord</th></tr>
      </thead>
      <tbody>
<?php foreach ($g['diatonic'] as $d): ?>
        <tr>
          <td class="pg-roman"><?= e($d['deg']) ?></td>
          <td><?php if ($d['triad']['href'] !== null): ?><a href="<?= e($d['triad']['href']) ?>"><?= e($d['triad']['symbol']) ?></a> <span class="muted small"><?= e($d['triad']['roman']) ?></span><?php else: ?><span class="muted">no stored chord type</span><?php endif; ?></td>
          <td><?php if ($d['seventh']['href'] !== null): ?><a href="<?= e($d['seventh']['href']) ?>"><?= e($d['seventh']['symbol']) ?></a> <span class="muted small"><?= e($d['seventh']['roman']) ?></span><?php else: ?><span class="muted">no stored chord type</span><?php endif; ?></td>
          <td><?= e($d['seventh']['notes']) ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script type="application/json" id="progressions-data"><?= $g['json'] ?></script>
