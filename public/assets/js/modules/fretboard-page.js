// The /fretboard page: pick a root and a chord or scale, see and hear it on the neck,
// or run the "Find the note" drill. Data comes from the JSON block the server renders.

import { ROOTS, display, spoken, pcName, mod12, parseNote } from '../theory/pitch.js';
import { spell, enharmonicSuggestion, playbackRootMidi } from '../theory/speller.js';
import { positions, allNotes, fretMidi } from '../fretboard/model.js';
import { renderFretboard } from '../fretboard/render.js';
import { Drill, DRILL_MAX_FRET } from '../fretboard/drill.js';
import { pluck, playSequence } from '../audio/pluck.js';

const STORE = 'gm.fretboard.v1';
const FRET_CHOICES = [12, 15, 24];
const LABELS = ['notes', 'intervals', 'none'];
const SOLID = ['third', 'fifth', 'seventh', 'sixth'];

const data = JSON.parse(document.getElementById('fretboard-data').textContent);
const $ = (id) => document.getElementById(id);
const host = $('fb-board');
const phone = window.matchMedia('(max-width: 47.99rem)');

const shapes = new Map(data.shapes.map((s) => [s.id, s]));
const tunings = new Map(data.tunings.map((t) => [t.code, t]));

function loadSaved() {
  try { return JSON.parse(localStorage.getItem(STORE) ?? '{}') ?? {}; } catch { return {}; }
}
// Root, chord or scale, sound, black-key spelling and "no labels" stay in this browser.
// Tuning, fret count, label mode and left-handed view are saved to the account (users table).
function save() {
  try {
    localStorage.setItem(STORE, JSON.stringify({
      root: state.root, shape: state.shape, sound: state.sound, flats: state.flats, labels: state.labels,
    }));
  } catch { /* private mode: these settings just are not kept */ }
}

let saveTimer = 0;
let lastSaved = JSON.stringify([data.account.tuning, data.account.frets, data.account.labels, data.account.lefty]);
function saveAccount() {
  const labels = state.labels === 'none' ? (data.account.labels ?? 'notes') : state.labels;
  const key = JSON.stringify([state.tuning, state.frets, labels, state.lefty]);
  if (key === lastSaved) return;
  window.clearTimeout(saveTimer);
  saveTimer = window.setTimeout(async () => {
    const body = new URLSearchParams({
      _csrf: document.querySelector('#fb-csrf input[name="_csrf"]').value,
      tuning: state.tuning, frets: String(state.frets), labels, lefty: state.lefty ? '1' : '0',
    });
    const note = $('fb-save-status');
    try {
      const res = await fetch('/fretboard/settings', { method: 'POST', body, credentials: 'same-origin' });
      if (!res.ok) throw new Error(String(res.status));
      lastSaved = key;
      data.account.labels = labels;
      note.textContent = '';
    } catch {
      note.textContent = 'Your fretboard settings could not be saved to your account. They still apply on this page.';
    }
  }, 500);
}

const saved = loadSaved();
const pick = (explicit, stored, valid, fallback) => (explicit !== null && valid(explicit) ? explicit : valid(stored) ? stored : fallback);
const state = {
  root: pick(data.initial.root, saved.root, (r) => ROOTS.includes(r), data.defaults.root),
  shape: pick(data.initial.shape, saved.shape, (s) => s === '' || shapes.has(s), data.defaults.shape),
  tuning: pick(data.initial.tuning, data.account.tuning, (t) => tunings.has(t), data.defaults.tuning),
  frets: FRET_CHOICES.includes(data.account.frets) ? data.account.frets : 15,
  labels: saved.labels === 'none' ? 'none' : (LABELS.includes(data.account.labels) ? data.account.labels : 'notes'),
  lefty: data.account.lefty === true,
  sound: saved.sound !== false,
  flats: saved.flats === true,
  focusKey: '6/0',
};

let drill = null;
let lastLayout = '';
const missKeys = new Set();
let revealKeys = [];

// ---------- controls ----------

const controls = {
  root: $('fb-root'), shape: $('fb-shape'), tuning: $('fb-tuning'), frets: $('fb-frets'),
  labels: $('fb-labels'), lefty: $('fb-lefty'), sound: $('fb-sound'), flats: $('fb-flats'),
};

function syncControls() {
  controls.root.value = state.root;
  controls.shape.value = state.shape;
  controls.tuning.value = state.tuning;
  controls.frets.value = String(state.frets);
  controls.labels.value = state.labels;
  controls.lefty.checked = state.lefty;
  controls.sound.checked = state.sound;
  controls.flats.value = state.flats ? 'flats' : 'sharps';
  $('fb-flats-field').hidden = state.shape !== '';
}

controls.root.addEventListener('change', () => { state.root = controls.root.value; changed(); });
controls.shape.addEventListener('change', () => { state.shape = controls.shape.value; changed(); });
controls.tuning.addEventListener('change', () => { state.tuning = controls.tuning.value; if (drill) startDrill(); changed(); saveAccount(); });
controls.frets.addEventListener('change', () => { state.frets = Number(controls.frets.value); changed(); saveAccount(); });
controls.labels.addEventListener('change', () => { state.labels = controls.labels.value; changed(); saveAccount(); });
controls.lefty.addEventListener('change', () => { state.lefty = controls.lefty.checked; changed(); saveAccount(); });
controls.sound.addEventListener('change', () => { state.sound = controls.sound.checked; save(); });
controls.flats.addEventListener('change', () => { state.flats = controls.flats.value === 'flats'; changed(); });
phone.addEventListener('change', () => draw());

// The form also works without JavaScript (GET /fretboard); with it, changes apply at once.
$('fb-form').addEventListener('submit', (e) => { e.preventDefault(); changed(); });
document.body.classList.add('js');

function changed() {
  syncControls();
  save();
  const url = new URL(window.location.href);
  url.searchParams.set('root', state.root);
  if (state.shape) url.searchParams.set('shape', state.shape); else url.searchParams.delete('shape');
  url.searchParams.set('tuning', state.tuning);
  url.searchParams.delete('drill');
  window.history.replaceState(null, '', url);
  $('fb-tapped').textContent = '';
  draw();
}

// ---------- drawing ----------

function currentTones() {
  const s = shapes.get(state.shape);
  return s ? spell(state.root, s.formula) : null;
}

function roleShape(role) {
  if (role === 'root') return 'square';
  return SOLID.includes(role) ? 'disc' : 'ring';
}

function draw() {
  const tuning = tunings.get(state.tuning).strings;
  const n = tuning.length;
  const tones = drill ? null : currentTones();
  const maxFret = drill ? DRILL_MAX_FRET : state.frets;
  const preferFlats = tones ? tones.some((t) => /b/.test(t.note.slice(1))) : state.flats;
  const byPc = new Map((tones ?? []).map((t) => [t.pc, t]));
  const marks = new Map();
  const info = new Map();

  if (drill) {
    const r = drill.round;
    for (const key of r.found) marks.set(key, { shape: 'found', label: display(r.name) });
    for (const key of revealKeys) marks.set(key, { shape: 'reveal', label: display(r.name) });
    for (const key of missKeys) marks.set(key, { shape: 'miss' });
  } else if (tones) {
    for (const c of positions(tuning, maxFret, tones)) {
      const label = state.labels === 'notes' ? display(c.note) : state.labels === 'intervals' ? display(c.token) : '';
      marks.set(`${c.string}/${c.fret}`, { shape: roleShape(c.role), cls: `role-${c.role}`, label });
      info.set(`${c.string}/${c.fret}`, c);
    }
  } else {
    for (const c of allNotes(tuning, maxFret, state.flats)) {
      marks.set(`${c.string}/${c.fret}`, { shape: 'plain', label: state.labels === 'none' ? '' : display(c.note) });
    }
  }

  const stringLabels = [];
  for (let s = 1; s <= n; s++) {
    const pc = mod12(fretMidi(tuning, s, 0));
    stringLabels.push(display(byPc.get(pc)?.note ?? pcName(pc, preferFlats)));
  }

  const [fs, ff] = state.focusKey.split('/').map(Number);
  if (fs > n || ff > maxFret) state.focusKey = `${n}/0`;

  const hadFocus = host.contains(document.activeElement);
  const svg = renderFretboard(host, {
    strings: n,
    maxFret,
    orientation: phone.matches ? 'vertical' : 'horizontal',
    leftHanded: state.lefty,
    stringLabels,
    marks,
    focusKey: state.focusKey,
    ariaLabel: (s, f) => {
      const base = `String ${s}, fret ${f}`;
      if (drill) {
        const k = `${s}/${f}`;
        return drill.round.found.has(k) ? `${base}: found` : base;
      }
      const c = info.get(`${s}/${f}`);
      if (c) return `${base}: ${spoken(c.note)}, ${c.token}, ${c.roleLabel}`;
      if (!tones && state.labels !== 'none') return `${base}: ${spoken(pcName(mod12(fretMidi(tuning, s, f)), state.flats))}`;
      return base;
    },
    onActivate: (s, f) => activate(s, f, info),
  });
  svg.addEventListener('fb-focus', (e) => { state.focusKey = e.detail; });
  // Start a scrolled neck at the nut, which is on the right in the left-handed view.
  const layout = `${svg.getAttribute('class')}|${maxFret}|${state.lefty}`;
  if (layout !== lastLayout) {
    host.scrollLeft = state.lefty ? host.scrollWidth : 0;
    lastLayout = layout;
  }
  if (hadFocus) svg.querySelector('.fb-cell[tabindex="0"]')?.focus();

  drawLegend(tones);
  drawDrill();
}

function shapeTitle(shape, root) {
  if (shape.kind === 'chord') return `${display(root)}${display(shape.symbol)}`;
  return `${display(root)} ${shape.name}`;
}

function drawLegend(tones) {
  const legend = $('fb-legend');
  const title = $('fb-shape-title');
  const play = $('fb-play');
  const suggest = $('fb-suggest');
  legend.replaceChildren();
  suggest.replaceChildren();
  suggest.hidden = true;
  $('fb-shape-panel').hidden = drill !== null;
  if (!tones) {
    title.textContent = 'All notes';
    play.hidden = true;
    $('fb-key-help').hidden = true;
    return;
  }
  const shape = shapes.get(state.shape);
  title.textContent = `${shapeTitle(shape, state.root)} · ${shape.name}`;
  if (shape.kind === 'scale') title.textContent = shapeTitle(shape, state.root);
  play.hidden = false;
  play.textContent = shape.kind === 'chord' ? 'Play the chord tones' : 'Play the scale';
  $('fb-key-help').hidden = false;
  for (const t of tones) {
    const li = document.createElement('li');
    li.className = `chip role-${t.role}`;
    li.textContent = `${display(t.note)} · ${display(t.token)} ${t.roleLabel}`;
    legend.appendChild(li);
  }
  const other = enharmonicSuggestion(state.root, shape.formula);
  if (other) {
    const doubles = tones.filter((t) => Math.abs(parseNote(t.note).accidental) === 2).map((t) => display(t.note));
    const p = document.createElement('p');
    p.textContent = `Spelled from ${display(state.root)} this needs ${doubles.join(', ')}. Most players write it from ${display(other)}. `;
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'button';
    b.textContent = `Use ${display(other)}`;
    b.addEventListener('click', () => { state.root = other; changed(); });
    p.appendChild(b);
    suggest.appendChild(p);
    suggest.hidden = false;
  }
}

$('fb-play').addEventListener('click', () => {
  const shape = shapes.get(state.shape);
  const tones = currentTones();
  if (!shape || !tones) return;
  const root = playbackRootMidi(state.root);
  const midis = tones.map((t) => root + t.semitones).sort((a, b) => a - b);
  if (shape.kind === 'scale') midis.push(root + 12);
  playSequence(midis);
});

function activate(s, f, info) {
  const tuning = tunings.get(state.tuning).strings;
  const midi = fretMidi(tuning, s, f);
  state.focusKey = `${s}/${f}`;
  if (state.sound) pluck(midi);
  if (drill) {
    tapDrill(s, f, midi);
    return;
  }
  const c = info.get(`${s}/${f}`);
  const where = `string ${s}, fret ${f}`;
  const out = $('fb-tapped');
  if (c) {
    out.textContent = `${display(c.octaveName)}: ${display(c.token)}, ${c.intervalName} (${c.roleLabel}) · ${where}`;
  } else {
    const pc = mod12(midi);
    const sharp = pcName(pc, false);
    const flat = pcName(pc, true);
    const name = sharp === flat ? display(sharp) : `${display(sharp)} / ${display(flat)}`;
    out.textContent = `${name} · ${where}${currentTones() ? ' · not in this shape' : ''}`;
  }
}

// ---------- drill ----------

function startDrill() {
  drill = new Drill(tunings.get(state.tuning).strings);
  drill.next();
  missKeys.clear();
  revealKeys = [];
  state.focusKey = `${tunings.get(state.tuning).strings.length}/0`;
  draw();
  $('fb-drill-status').focus();
}

function tapDrill(s, f, midi) {
  const key = `${s}/${f}`;
  const result = drill.tap(s, f, midi);
  if (result === 'miss') {
    missKeys.add(key);
    window.setTimeout(() => { missKeys.delete(key); if (drill) draw(); }, 1200);
  }
  draw();
}

function drawDrill() {
  const panel = $('fb-drill');
  const active = drill !== null;
  $('fb-drill-start').hidden = active;
  $('fb-drill-active').hidden = !active;
  panel.classList.toggle('drilling', active);
  const banner = $('fb-drill-banner');
  banner.hidden = !active;
  if (!active) return;
  const r = drill.round;
  const status = $('fb-drill-status');
  if (r.done && r.gaveUp) {
    status.textContent = `Shown: every ${display(r.name)} from fret 0 to ${DRILL_MAX_FRET}. You found ${r.found.size} of ${r.targets.length}.`;
  } else if (r.done) {
    status.textContent = `All ${r.targets.length} found${r.misses ? ` with ${r.misses} wrong tap${r.misses === 1 ? '' : 's'}` : ' with no wrong taps'}.`;
  } else {
    status.textContent = `Find every ${display(r.name)} from fret 0 to ${DRILL_MAX_FRET}: ${r.found.size} of ${r.targets.length} found.`;
  }
  banner.textContent = status.textContent;
  $('fb-drill-next').hidden = !r.done;
  $('fb-drill-giveup').hidden = r.done;
  const acc = drill.accuracy();
  $('fb-drill-score').textContent = `This visit: ${drill.rounds} round${drill.rounds === 1 ? '' : 's'} complete, ${drill.found} found, ${drill.misses} wrong tap${drill.misses === 1 ? '' : 's'}${acc === null ? '' : ` (${acc}% right)`}.`;
}

$('fb-drill-start-btn').addEventListener('click', startDrill);
$('fb-drill-next').addEventListener('click', () => { drill.next(); missKeys.clear(); revealKeys = []; draw(); });
$('fb-drill-giveup').addEventListener('click', () => { revealKeys = drill.giveUp(); draw(); });
$('fb-drill-stop').addEventListener('click', () => { drill = null; missKeys.clear(); revealKeys = []; draw(); });

// ---------- start ----------

syncControls();
draw();
if (data.initial.drill) startDrill();
