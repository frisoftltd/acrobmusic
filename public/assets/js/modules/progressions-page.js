// The /progressions page: chord shapes for each chord of the progression, chosen so the hand moves
// as little as possible, and playback. The chords themselves are spelled by the server (same theory
// engine, tested against the same answers); data comes from the JSON block.

import { display } from '../theory/pitch.js';
import { parseVoicing, rootFrets, placeVoicing } from '../theory/voicing.js';
import { chooseVoicings } from '../theory/harmony.js';
import { renderDiagram, fretList } from '../fretboard/diagram.js';
import { pluck } from '../audio/pluck.js';

const STORE = 'gm.progressions.v1';
const MAX_FRET = 15;
const data = JSON.parse(document.getElementById('progressions-data').textContent);
const $ = (id) => document.getElementById(id);
document.body.classList.add('js');

function loadSaved() {
  try { return JSON.parse(localStorage.getItem(STORE) ?? '{}') ?? {}; } catch { return {}; }
}
const saved = loadSaved();
const tempo = $('pg-tempo');
const loop = $('pg-loop');
if ([...tempo.options].some((o) => o.value === String(saved.tempo))) tempo.value = String(saved.tempo);
if (typeof saved.loop === 'boolean') loop.checked = saved.loop;
const save = () => {
  try { localStorage.setItem(STORE, JSON.stringify({ tempo: Number(tempo.value), loop: loop.checked })); } catch { /* not kept */ }
};
tempo.addEventListener('change', save);
loop.addEventListener('change', save);

// Changing the progression, key, region or scale reloads the page with the new choice.
for (const id of ['pg-p', 'pg-key', 'pg-near']) $(id).addEventListener('change', () => $('pg-form').submit());
$('pg-scale').addEventListener('change', () => $('pg-scale-form').submit());

// ---------- choose and draw the shapes ----------

/** Every placement of every stored shape for a chord, with its centre fret and difficulty. */
function candidates(chord) {
  const out = [];
  for (const row of data.voicings) {
    if (row.chord !== chord.q) continue;
    const v = parseVoicing(row);
    for (const r of rootFrets(v, chord.root, data.tuning, MAX_FRET)) {
      const placed = placeVoicing(v, chord.root, chord.formula, data.tuning, r);
      const frets = placed.strings.filter((s) => s !== null).map((s) => s.fret);
      const centre = frets.reduce((a, b) => a + b, 0) / frets.length;
      // Prefer easier shapes and staying near the chosen part of the neck.
      out.push({ row, placed, centre, difficulty: Number(row.difficulty) + 0.5 * Math.abs(centre - data.near) });
    }
  }
  return out;
}

const chordName = (c) => `${display(c.root)}${display(c.symbol.slice(c.root.length))}`;
const lists = data.chords.map(candidates);
const playable = lists.every((l) => l.length > 0);
const picks = playable ? chooseVoicings(lists, data.near) : lists.map(() => 0);
const shapes = data.chords.map((c, i) => lists[i][picks[i]] ?? null);

const items = [...document.querySelectorAll('#pg-chords .pg-chord')];
items.forEach((li, i) => {
  const chord = data.chords[i];
  const shape = shapes[i];
  const host = li.querySelector('.pg-shape');
  if (!shape) {
    host.textContent = 'No chord shape is stored for this chord yet.';
    host.className = 'pg-shape empty';
    return;
  }
  const name = chordName(chord);
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'cd-card';
  const title = shape.row.is_movable ? shape.row.name : `${shape.row.name} (${display(shape.row.fixed_root)})`;
  b.setAttribute('aria-label', `${name}, ${title}, frets ${fretList(shape.placed).replace(/x/g, 'muted')}. Play it.`);
  b.appendChild(renderDiagram(shape.placed, { label: `${name} ${title}` }));
  const cap = document.createElement('span');
  cap.className = 'cd-caption';
  cap.textContent = title;
  const sub = document.createElement('span');
  sub.className = 'cd-frets';
  sub.textContent = fretList(shape.placed);
  b.append(cap, sub);
  b.addEventListener('click', () => strum(shape.placed));
  host.appendChild(b);
});

function strum(placed, spread = 0.035) {
  placed.strings.filter((s) => s !== null).forEach((s, i) => pluck(s.midi, i * spread));
}

// ---------- playback ----------

let timers = [];
const status = $('pg-status');

function stop() {
  timers.forEach((t) => window.clearTimeout(t));
  timers = [];
  items.forEach((li) => li.classList.remove('playing'));
  $('pg-play').hidden = false;
  $('pg-stop').hidden = true;
  status.textContent = '';
}

function play() {
  stop();
  if (!shapes.every(Boolean)) return;
  $('pg-play').hidden = true;
  $('pg-stop').hidden = false;
  const beat = 60000 / Number(tempo.value);
  let at = 0;
  data.chords.forEach((chord, i) => {
    timers.push(window.setTimeout(() => {
      items.forEach((li, j) => li.classList.toggle('playing', j === i));
      status.textContent = `Playing ${chordName(chord)} (${chord.roman}), ${chord.beats} beats.`;
    }, at));
    // Strum on every second beat: half notes, or one strum for a two-beat chord.
    for (let b = 0; b < chord.beats; b += 2) {
      timers.push(window.setTimeout(() => strum(shapes[i].placed), at + b * beat));
    }
    at += chord.beats * beat;
  });
  timers.push(window.setTimeout(() => (loop.checked ? play() : stop()), at));
}

$('pg-play').addEventListener('click', play);
$('pg-stop').addEventListener('click', stop);
if (!playable) {
  $('pg-play').disabled = true;
  status.textContent = 'Playback needs a chord shape for every chord.';
}
