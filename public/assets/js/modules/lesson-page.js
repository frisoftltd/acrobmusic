// A lesson page: draws the lesson's widgets and plays them. The server has already checked every
// widget against the theory engine and sends the models in the JSON block; it also drew the phrase
// tabs and the backing chord charts, so this script adds the fretboards, the chord diagrams and sound.

import { display, spoken } from '../theory/pitch.js';
import { parseVoicing, placeVoicing } from '../theory/voicing.js';
import { renderDiagram, fretList } from '../fretboard/diagram.js';
import { renderFretboard } from '../fretboard/render.js';
import { pluck, click } from '../audio/pluck.js';

const data = JSON.parse(document.getElementById('lesson-data').textContent);
const tuning = data.tuning;
const SOLID = ['third', 'fifth', 'seventh', 'sixth'];
const OPEN_NAMES = ['E', 'B', 'G', 'D', 'A', 'E'];
const STORE = 'gm.lesson.v1';
document.body.classList.add('js');

const midiOf = (string, fret) => tuning[tuning.length - string] + fret;
const roleShape = (role) => (role === 'root' ? 'square' : SOLID.includes(role) ? 'disc' : 'ring');

function loadTempos() {
  try { return JSON.parse(localStorage.getItem(STORE) ?? '{}')?.tempos ?? {}; } catch { return {}; }
}
const savedTempos = loadTempos();
function saveTempo(key, bpm) {
  savedTempos[key] = bpm;
  try { localStorage.setItem(STORE, JSON.stringify({ tempos: savedTempos })); } catch { /* not kept */ }
}

// ---------- one player at a time ----------

let stopCurrent = null;
function stopAll() {
  if (stopCurrent) stopCurrent();
  stopCurrent = null;
}

// ---------- fretboard ----------

function drawFretboard(fig, m) {
  const host = fig.querySelector('.lw-board');
  const marks = new Map();
  const info = new Map();
  for (const c of m.cells) {
    const key = `${c.string}/${c.fret}`;
    info.set(key, c);
    marks.set(key, { shape: roleShape(c.role), cls: `role-${c.role}`, label: display(m.labels === 'notes' ? c.note : c.token) });
  }
  const first = m.cells.reduce((a, c) => (c.fret < a.fret || (c.fret === a.fret && c.string > a.string) ? c : a), m.cells[0]);
  renderFretboard(host, {
    strings: tuning.length,
    maxFret: m.maxFret,
    orientation: 'horizontal',
    leftHanded: false,
    stringLabels: OPEN_NAMES,
    marks,
    focusKey: `${first.string}/${first.fret}`,
    ariaLabel: (s, f) => {
      const c = info.get(`${s}/${f}`);
      return c ? `String ${s}, fret ${f}: ${spoken(c.note)}, ${c.token}` : `String ${s}, fret ${f}`;
    },
    onActivate: (s, f) => pluck(midiOf(s, f)),
  });
  // Bring the shown frets into view on a narrow screen.
  const scroller = fig.querySelector('.lw-scroll');
  const svg = host.querySelector('svg');
  if (scroller && svg) {
    const per = svg.viewBox.baseVal.width / (m.maxFret + 1.4);
    scroller.scrollLeft = Math.max(0, (first.fret - 1) * per);
  }
}

// ---------- chord diagram ----------

function drawChord(fig, m) {
  const host = fig.querySelector('.lw-chord-host');
  const placed = placeVoicing(parseVoicing(m.voicing), m.root, m.formula, tuning, m.rootFret);
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'cd-card';
  b.setAttribute('aria-label', `${m.title}, ${m.detail}, frets ${fretList(placed).replace(/x/g, 'muted')}. Play it.`);
  b.appendChild(renderDiagram(placed, { label: `${m.title} ${m.detail}` }));
  const cap = document.createElement('span');
  cap.className = 'cd-frets';
  cap.textContent = fretList(placed);
  b.appendChild(cap);
  b.addEventListener('click', () => {
    placed.strings.filter((s) => s !== null).forEach((s, i) => pluck(s.midi, i * 0.035));
  });
  host.appendChild(b);
}

// ---------- shared controls ----------

function controls(fig, key, onPlay) {
  const box = fig.querySelector('.lw-controls');
  box.hidden = false;
  const play = box.querySelector('.lw-play');
  const stop = box.querySelector('.lw-stop');
  const bpm = box.querySelector('.lw-bpm');
  const status = box.querySelector('.lw-status');
  if ([...bpm.options].some((o) => o.value === String(savedTempos[key]))) bpm.value = String(savedTempos[key]);
  bpm.addEventListener('change', () => saveTempo(key, Number(bpm.value)));
  const ui = {
    box, status, bpm: () => Number(bpm.value),
    playing(on) { play.hidden = on; stop.hidden = !on; if (on) stop.focus(); else play.focus({ preventScroll: true }); },
  };
  play.addEventListener('click', () => { stopAll(); onPlay(ui); });
  stop.addEventListener('click', stopAll);
  return ui;
}

function strumComp(tones, at, gain = 0.09) {
  pluck(tones.bass, at, { gain: gain * 2.4 });
  tones.upper.forEach((m, i) => pluck(m, at + 0.02 + i * 0.025, { gain }));
}

// ---------- scheduling ----------

const LEAD = 0.12; // seconds of audio scheduled ahead, so timer jitter does not reach the sound

/** Runs fn(delaySeconds) so that its sound lands `sec` seconds from now; returns the timer. */
function at(sec, fn) {
  if (sec <= LEAD) { fn(Math.max(0, sec)); return 0; }
  return window.setTimeout(() => fn(LEAD), (sec - LEAD) * 1000);
}

// ---------- phrase ----------

/** Plays one phrase event (a note, or notes struck together) `d` seconds from now. */
function playEvent(e, d, beat) {
  const dur = e.beats * beat;
  // Three or more notes together are a chord: strum them quickly from the lowest string up.
  const strum = e.notes.length >= 3 ? 0.014 : 0;
  e.notes.forEach((n, k) => {
    const at = d + strum * (e.notes.length - 1 - k);
    if (n.dead) {
      pluck(midiOf(n.string, 0) + 5, at, { dead: true });
      return;
    }
    const opts = { dur, muted: e.palmMute, vibrato: e.vibrato && !e.palmMute };
    if (n.bend !== null && !n.prebend) opts.bendFrom = n.fromMidi;
    if (n.release) { opts.releaseTo = n.fromMidi; opts.releaseAt = dur * 0.55; }
    if (e.notes.length > 1) opts.gain = e.notes.length >= 3 ? 0.15 : 0.22;
    pluck(n.midi, at, opts);
  });
}

function setupPhrase(fig, m, n) {
  const groups = new Map([...fig.querySelectorAll('.tab-note')].map((g) => [Number(g.dataset.i), g]));
  const comp = fig.querySelector('.lw-comp');
  const clickBox = fig.querySelector('.lw-click');
  const loopBox = fig.querySelector('.lw-loop');
  if (m.chords.length === 0) comp.closest('label').hidden = true;
  if (m.quiz) {
    // Hide the answers until asked; without this script they simply stay visible.
    const tab = fig.querySelector('.lw-tab');
    const reveal = fig.querySelector('.lw-reveal');
    tab.classList.add('hide-answers');
    fig.classList.add('quiz-hidden');
    reveal.hidden = false;
    reveal.querySelector('.lw-show').addEventListener('click', () => {
      tab.classList.remove('hide-answers');
      fig.classList.remove('quiz-hidden');
      reveal.hidden = true;
    });
  }
  controls(fig, `phrase-${location.pathname}-${n}`, (ui) => {
    let timers = [];
    let stopped = false;
    const clear = () => groups.forEach((g) => g.classList.remove('on'));
    const finish = () => {
      stopped = true;
      timers.forEach((t) => window.clearTimeout(t));
      timers = [];
      clear();
      ui.playing(false);
      ui.status.textContent = '';
      stopCurrent = null;
    };
    // One time through the phrase, `offset` seconds from now; with Loop ticked the next pass is
    // scheduled shortly before this one ends.
    const pass = (offset, countIn) => {
      if (stopped) return;
      const beat = 60 / ui.bpm();
      let t0 = offset;
      if (countIn) {
        for (let b = 0; b < 4; b++) timers.push(at(t0 + b * beat, (d) => click(d, b === 0)));
        ui.status.textContent = 'Count-in: 4 clicks.';
        t0 += 4 * beat;
        timers.push(window.setTimeout(() => { if (!stopped) ui.status.textContent = 'Playing.'; }, t0 * 1000));
      }
      if (comp.checked) m.chords.forEach((c) => timers.push(at(t0 + c.start * beat, (d) => strumComp(c.tones, d))));
      if (clickBox.checked) {
        for (let b = 0; b < Math.ceil(m.totalBeats); b++) timers.push(at(t0 + b * beat, (d) => click(d, b % 4 === 0)));
      }
      // Swing: an off-beat eighth (the "and") sounds two thirds of the way through its beat.
      const swung = (b) => {
        if (!m.swing) return b;
        const whole = Math.floor(b + 1e-9);
        return Math.abs(b - whole - 0.5) < 1e-9 ? whole + 2 / 3 : b;
      };
      m.events.forEach((e, i) => {
        if (e.kind !== 'note') return;
        const t = t0 + swung(e.start) * beat;
        timers.push(at(t, (d) => playEvent(e, d, beat)));
        timers.push(window.setTimeout(() => { clear(); groups.get(i)?.classList.add('on'); }, t * 1000));
      });
      const end = t0 + m.totalBeats * beat;
      if (loopBox.checked) {
        const ahead = 0.5;
        timers.push(window.setTimeout(() => (loopBox.checked ? pass(ahead, false) : finish()), Math.max(0, end - ahead) * 1000));
      } else {
        timers.push(window.setTimeout(finish, end * 1000 + 400));
      }
    };
    stopped = false;
    pass(0, true);
    ui.playing(true);
    stopCurrent = finish;
  });
}

// ---------- backing track ----------

function setupBacking(fig, m) {
  const cells = [...fig.querySelectorAll('.lw-chart li')];
  const clickBox = fig.querySelector('.lw-click');
  controls(fig, `backing-${m.href}`, (ui) => {
    let timers = [];
    let stopped = false;
    // One time through the progression, starting `offset` seconds from now; the next pass is
    // scheduled shortly before this one ends, so the loop never stops until Stop is pressed.
    const pass = (offset, countIn) => {
      if (stopped) return;
      const beat = 60 / ui.bpm();
      let t0 = offset;
      if (countIn) {
        for (let b = 0; b < 4; b++) timers.push(at(t0 + b * beat, (d) => click(d, b === 0)));
        ui.status.textContent = 'Count-in: 4 clicks.';
        t0 += 4 * beat;
      }
      m.chords.forEach((c, i) => {
        timers.push(window.setTimeout(() => {
          cells.forEach((li, j) => li.classList.toggle('on', j === i));
          ui.status.textContent = `${c.symbol} (${c.roman}), ${c.beats} beats.`;
        }, t0 * 1000));
        for (let b = 0; b < c.beats; b++) {
          const t = t0 + b * beat;
          // Click on every beat, bass on beats 1 and 3, the chord on 2 and 4.
          timers.push(at(t, (d) => {
            if (clickBox.checked) click(d, b % 4 === 0);
            if (b % 2 === 0) pluck(c.tones.bass, d, { gain: 0.24 });
            else c.tones.upper.forEach((mm, k) => pluck(mm, d + k * 0.012, { gain: 0.08 }));
          }));
        }
        t0 += c.beats * beat;
      });
      const ahead = 0.5;
      timers.push(window.setTimeout(() => pass(ahead, false), Math.max(0, t0 - ahead) * 1000));
    };
    pass(0, true);
    ui.playing(true);
    stopCurrent = () => {
      stopped = true;
      timers.forEach((t) => window.clearTimeout(t));
      timers = [];
      cells.forEach((li) => li.classList.remove('on'));
      ui.status.textContent = '';
      ui.playing(false);
      stopCurrent = null;
    };
  });
}

// ---------- draw everything ----------

function drawAll(root, widgets) {
  for (const fig of root.querySelectorAll('figure.lw[data-w]')) {
    const n = Number(fig.dataset.w);
    const m = widgets[n];
    if (!m || fig.dataset.drawn) continue;
    fig.dataset.drawn = '1';
    try {
      if (m.type === 'fretboard') drawFretboard(fig, m);
      else if (m.type === 'chord') drawChord(fig, m);
      else if (m.type === 'phrase') setupPhrase(fig, m, n);
      else if (m.type === 'backing') setupBacking(fig, m);
    } catch (err) {
      console.error('lesson widget', n, err);
    }
  }
}

drawAll(document, data.widgets);

// The coach panel adds answers with their own widgets (numbered from 1000, so they never clash with the page's).
document.addEventListener('gm:widgets', (e) => {
  if (e.detail?.root && e.detail?.widgets) drawAll(e.detail.root, e.detail.widgets);
});
