// The /fretboard page: pick a root and a chord or scale, see and hear it on the neck,
// or run the "Find the note" drill. Data comes from the JSON block the server renders.

import { ROOTS, display, spoken, pcName, mod12, parseNote } from '../theory/pitch.js';
import { spell, enharmonicSuggestion, playbackRootMidi } from '../theory/speller.js';
import { positions, allNotes, fretMidi } from '../fretboard/model.js';
import { positionsFor, hasStandardSpacing } from '../theory/positions.js';
import { parseVoicing, rootFrets, placeVoicing } from '../theory/voicing.js';
import { renderDiagram, fretList } from '../fretboard/diagram.js';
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
const VOICING_MAX_FRET = 15;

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
  position: data.initial.position ?? '',
  quality: 'any', // major | minor | other | any: which chords and scales the list offers
  voicing: null, // code of the chord shape shown on the neck, or null
  focusKey: '6/0',
};

state.quality = shapes.get(state.shape)?.quality ?? 'any';

let drill = null;
let lastLayout = '';
const missKeys = new Set();
let revealKeys = [];

// ---------- controls ----------

const controls = {
  root: $('fb-root'), quality: $('fb-quality'), shape: $('fb-shape'), tuning: $('fb-tuning'), frets: $('fb-frets'),
  labels: $('fb-labels'), lefty: $('fb-lefty'), sound: $('fb-sound'), flats: $('fb-flats'),
};

/** Fills the chord or scale list with the shapes of the chosen quality. */
function fillShapes() {
  const groups = new Map();
  for (const s of shapes.values()) {
    if (state.quality !== 'any' && s.quality !== state.quality) continue;
    if (!groups.has(s.group)) {
      const og = document.createElement('optgroup');
      og.label = s.group;
      groups.set(s.group, og);
    }
    groups.get(s.group).appendChild(new Option(s.label, s.id));
  }
  controls.shape.replaceChildren(new Option('None: show every note', ''), ...groups.values());
}

function syncControls() {
  controls.root.value = state.root;
  controls.quality.value = state.quality;
  fillShapes();
  controls.shape.value = state.shape;
  controls.tuning.value = state.tuning;
  controls.frets.value = String(state.frets);
  controls.labels.value = state.labels;
  controls.lefty.checked = state.lefty;
  controls.sound.checked = state.sound;
  controls.flats.value = state.flats ? 'flats' : 'sharps';
  $('fb-flats-field').hidden = state.shape !== '';
}

controls.root.addEventListener('change', () => { state.root = controls.root.value; state.voicing = null; changed(); });
// Major <-> minor keeps the root and moves to the partner shape (blues scale <-> major blues).
controls.quality.addEventListener('change', () => {
  state.quality = controls.quality.value;
  if (state.quality !== 'any') {
    const from = shapes.get(state.shape) ?? shapes.get(data.defaults.shape);
    state.shape = from.swap[state.quality] ?? state.shape;
    state.voicing = null;
  }
  changed();
});
controls.shape.addEventListener('change', () => { state.shape = controls.shape.value; state.voicing = null; changed(); });
controls.tuning.addEventListener('change', () => { state.tuning = controls.tuning.value; state.voicing = null; if (drill) startDrill(); changed(); saveAccount(); });
$('fb-position').addEventListener('change', () => { state.position = $('fb-position').value; state.voicing = null; changed(); });
$('fb-voicing-clear').addEventListener('click', () => { state.voicing = null; changed(); });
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
  if (state.position) url.searchParams.set('position', state.position); else url.searchParams.delete('position');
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

/** Positions on offer for the current choice (empty for "all notes", odd tunings and the drill). */
function currentPositions() {
  const shape = shapes.get(state.shape);
  if (!shape || drill) return [];
  return positionsFor(tunings.get(state.tuning).strings, state.root, shape.formula, shape.kind);
}

/** Chord shapes stored for this chord and tuning, placed at the current root (lowest fit), open shapes first. */
function currentVoicings() {
  const shape = shapes.get(state.shape);
  if (!shape || shape.kind !== 'chord') return [];
  const tuning = tunings.get(state.tuning).strings;
  const out = [];
  for (const row of data.voicings) {
    if (row.chord !== shape.code || row.tuning !== state.tuning) continue;
    const v = parseVoicing(row);
    const frets = rootFrets(v, state.root, tuning, VOICING_MAX_FRET);
    if (frets.length === 0) continue;
    out.push({ row, placed: placeVoicing(v, state.root, shape.formula, tuning, frets[0]) });
  }
  return out.sort((a, b) => a.row.is_movable - b.row.is_movable || a.placed.low - b.placed.low);
}

function draw() {
  const tuning = tunings.get(state.tuning).strings;
  const n = tuning.length;
  const tones = drill ? null : currentTones();
  const available = currentPositions();
  if (state.position && !available.some((p) => p.id === state.position)) state.position = '';
  const position = available.find((p) => p.id === state.position) ?? null;
  const voicing = state.voicing === null ? null : currentVoicings().find((x) => x.row.code === state.voicing) ?? null;
  if (state.voicing !== null && voicing === null) state.voicing = null;
  let maxFret = drill ? DRILL_MAX_FRET : state.frets;
  if (position && position.to > maxFret) maxFret = position.to <= 15 ? 15 : 24;
  if (voicing && voicing.placed.high > maxFret) maxFret = voicing.placed.high <= 15 ? 15 : 24;
  const only = voicing
    ? new Set(voicing.placed.strings.filter((x) => x !== null).map((x) => `${x.string}/${x.fret}`))
    : position ? new Set(position.cells.map((c) => `${c.string}/${c.fret}`)) : null;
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
      const key = `${c.string}/${c.fret}`;
      const outside = only !== null && !only.has(key);
      info.set(key, { ...c, outside });
      if (outside) continue;
      const label = state.labels === 'notes' ? display(c.note) : state.labels === 'intervals' ? display(c.token) : '';
      marks.set(key, { shape: roleShape(c.role), cls: `role-${c.role}`, label });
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
      if (c) return `${base}: ${spoken(c.note)}, ${c.token}, ${c.roleLabel}${c.outside ? `, outside this ${voicing ? 'chord shape' : 'position'}` : ''}`;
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
  drawPositions(available, position);
  drawVoicings(voicing);
  drawDrill();
}

const POSITION_HELP = {
  caged: (p) => `The notes inside the ${p.shape} shape of the CAGED system, ${p.detail}. Each CAGED window is four frets around one of the five open-chord shapes (C, A, G, E, D) moved up to this root.`,
  pent: (p) => `Two notes on every string, ${p.detail}. Five positions cover the whole neck and overlap at their edges.`,
  '3nps': (p) => `Three notes on every string, ${p.detail}. Seven patterns cover the neck, one starting on each note of the scale.`,
};

function drawPositions(available, position) {
  const select = $('fb-position');
  const help = $('fb-position-help');
  const field = $('fb-position-field');
  const shape = shapes.get(state.shape);
  field.hidden = drill !== null || !shape;
  const options = [new Option('Whole neck', '')];
  const groups = { caged: 'CAGED shapes', pent: 'Pentatonic positions', '3nps': '3 notes per string' };
  for (const [system, label] of Object.entries(groups)) {
    const list = available.filter((p) => p.system === system);
    if (list.length === 0) continue;
    const og = document.createElement('optgroup');
    og.label = label;
    for (const p of list) og.appendChild(new Option(`${p.label} (frets ${p.from} to ${p.to})`, p.id));
    options.push(og);
  }
  select.replaceChildren(...options);
  select.value = state.position;
  select.disabled = available.length === 0;
  if (!hasStandardSpacing(tunings.get(state.tuning).strings)) {
    help.textContent = 'Positions need standard tuning or half step down: the shapes change when a string is retuned.';
  } else if (position) {
    help.textContent = POSITION_HELP[position.system](position);
  } else {
    help.textContent = '';
  }
}

function drawVoicings(active) {
  const card = $('voicings');
  const shape = shapes.get(state.shape);
  const clear = $('fb-voicing-clear');
  clear.hidden = active === null;
  if (drill || !shape || shape.kind !== 'chord') { card.hidden = true; return; }
  card.hidden = false;
  const name = `${display(state.root)}${display(shape.symbol)}`;
  $('h-voicings').textContent = `Chord shapes for ${name}`;
  const list = $('fb-voicing-list');
  list.replaceChildren();
  const voicings = currentVoicings();
  const help = $('fb-voicings-help');
  help.hidden = voicings.length === 0;
  if (voicings.length === 0) {
    const li = document.createElement('li');
    li.className = 'empty';
    li.textContent = state.tuning === 'standard'
      ? `No chord shapes are stored for ${shape.name} chords yet.`
      : 'Chord shapes are stored for standard tuning. Choose Standard as the tuning to see them.';
    list.appendChild(li);
    return;
  }
  for (const { row, placed } of voicings) {
    const li = document.createElement('li');
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'cd-card';
    b.setAttribute('aria-pressed', String(active !== null && active.row.code === row.code));
    const title = row.is_movable ? row.name : `${row.name} (${display(row.fixed_root)})`;
    const frets = fretList(placed);
    b.setAttribute('aria-label', `${name}, ${title}, frets ${frets.replace(/x/g, 'muted')}`);
    b.appendChild(renderDiagram(placed, { label: `${name} ${title}`, leftHanded: state.lefty }));
    const cap = document.createElement('span');
    cap.className = 'cd-caption';
    cap.textContent = title;
    const sub = document.createElement('span');
    sub.className = 'cd-frets';
    sub.textContent = frets;
    b.append(cap, sub);
    b.addEventListener('click', () => {
      state.voicing = row.code;
      strum(placed);
      draw();
      $('fb-board').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
    li.appendChild(b);
    list.appendChild(li);
  }
}

/** Plays a placed voicing low string to high, like a quick downstroke. */
function strum(placed) {
  if (!state.sound) return;
  placed.strings.filter((x) => x !== null).forEach((x, i) => pluck(x.midi, i * 0.045));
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
  const note = $('fb-quality-note');
  note.hidden = !tones;
  if (!tones) {
    title.textContent = 'All notes';
    play.hidden = true;
    $('fb-key-help').hidden = true;
    return;
  }
  const shape = shapes.get(state.shape);
  title.textContent = `${shapeTitle(shape, state.root)} · ${shape.name}`;
  if (shape.kind === 'scale') title.textContent = shapeTitle(shape, state.root);
  $('fb-quality-badge').textContent = shape.badge;
  $('fb-quality-why').textContent = shape.why;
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
    const outside = c.outside ? ` · outside this ${state.voicing === null ? 'position' : 'chord shape'}` : '';
    out.textContent = `${display(c.octaveName)}: ${display(c.token)}, ${c.intervalName} (${c.roleLabel}) · ${where}${outside}`;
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
