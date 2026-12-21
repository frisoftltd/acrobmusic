// A practice session page: the block timer, a metronome, the backing tracks and the ear quizzes.
// The server has drawn every block and its log form; this script adds time, sound and the quiz,
// and fills in the minutes (and the quiz accuracy) so logging takes one tap.

import { pluck, click } from '../audio/pluck.js';

const data = JSON.parse(document.getElementById('practice-data').textContent);
const csrf = document.querySelector('#log input[name="_csrf"]')?.value ?? '';
const STORE = `gm.practice.${data.session}`;
document.body.classList.add('js');

async function post(url, fields) {
  const body = new URLSearchParams({ _csrf: csrf, ...fields });
  const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });
  return res.ok ? res.json() : null;
}

// ---------- scheduling (as on the lesson page) ----------

const LEAD = 0.12;
function at(sec, fn) {
  if (sec <= LEAD) { fn(Math.max(0, sec)); return 0; }
  return window.setTimeout(() => fn(LEAD), (sec - LEAD) * 1000);
}

let stopCurrent = null;
let metronomeOff = () => {};
function stopAll() {
  if (stopCurrent) stopCurrent();
  stopCurrent = null;
}

// ---------- one step at a time ----------

const finishCard = document.querySelector('section.finish');
const steps = finishCard ? [...document.querySelectorAll('section.block'), finishCard] : [];
let view = 0;

// Shows one step (a block, or the final log card) and hides the rest. Hidden blocks still send their log fields.
function show(k, scroll = true) {
  if (steps.length === 0) return;
  view = Math.max(0, Math.min(k, steps.length - 1));
  steps.forEach((el, n) => { el.hidden = n !== view; });
  document.querySelectorAll('.timer-blocks li').forEach((li, n) => li.classList.toggle('viewing', n === view));
  try { localStorage.setItem(`${STORE}.view`, String(view)); } catch { /* not kept */ }
  if (scroll) (document.getElementById('timer') ?? steps[view]).scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function setupSteps() {
  if (steps.length === 0 || data.done) return;
  document.body.classList.add('stepped');
  steps.forEach((el, n) => {
    const nav = el.querySelector('.step-nav');
    if (nav) nav.hidden = false;
    el.querySelector('.step-back')?.addEventListener('click', () => show(n - 1));
    el.querySelector('.step-next')?.addEventListener('click', () => {
      // Moving on from the block the timer is on moves the timer on too.
      if (n === state.i && n < blocks.length) next(); else show(n + 1);
    });
  });
  document.querySelectorAll('.timer-blocks li').forEach((li, n) => {
    li.tabIndex = 0;
    li.setAttribute('role', 'button');
    li.addEventListener('click', () => show(n));
    li.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); show(n); } });
  });
  let saved = 0;
  try { saved = Number(localStorage.getItem(`${STORE}.view`) ?? 0) || 0; } catch { /* ignore */ }
  // After a failed log the page comes back with an error: show the last step so it is seen.
  show(document.querySelector('#log-result.flash-error') ? steps.length - 1 : saved, false);
}

// ---------- timer ----------

const blocks = data.blocks;
const sections = [...document.querySelectorAll('section.block')];

function loadState() {
  try {
    const s = JSON.parse(localStorage.getItem(STORE) ?? 'null');
    if (s && Array.isArray(s.spent) && s.spent.length === blocks.length) {
      if (!Array.isArray(s.ex) || s.ex.length !== blocks.length) s.ex = freshEx();
      return s;
    }
  } catch { /* ignore */ }
  return { i: 0, spent: blocks.map(() => 0), started: false, ex: freshEx() };
}

// ---------- exercises: a block with several tabs gets one at a time, each with its share of the time ----------

const exFigs = sections.map((s) => [...s.querySelectorAll('.block-visuals figure.lw-phrase')]);
const exCount = (i) => (exFigs[i]?.length >= 2 ? exFigs[i].length : 0);
const exShare = (i) => (blocks[i].minutes * 60) / exCount(i);
function freshEx() {
  return blocks.map((_, i) => ({ k: 0, spent: Array(exCount(i)).fill(0) }));
}

function showExercise(i, k) {
  const n = exCount(i);
  if (!n) return;
  const ex = state.ex[i];
  ex.k = Math.max(0, Math.min(k, n - 1));
  exFigs[i].forEach((f, m) => f.classList.toggle('ex-hidden', m !== ex.k));
  renderExercises(i);
  save();
}

function renderExercises(i) {
  const n = exCount(i);
  const bar = sections[i]?.querySelector('.ex-bar');
  if (!n || !bar) return;
  const ex = state.ex[i];
  const share = exShare(i);
  bar.querySelector('.ex-now').textContent = `Exercise ${ex.k + 1} of ${n}`;
  bar.querySelector('.ex-left').textContent = `${fmt(Math.max(0, share - ex.spent[ex.k]))} left`;
  bar.querySelector('.ex-prev').disabled = ex.k === 0;
  bar.querySelector('.ex-next').disabled = ex.k === n - 1;
  bar.querySelectorAll('.ex-chips li').forEach((li, m) => {
    li.classList.toggle('now', m === ex.k);
    li.classList.toggle('done', ex.spent[m] >= share - 0.5);
    li.querySelector('.ex-t').textContent = ex.spent[m] > 0 ? fmt(ex.spent[m]) : fmt(share);
  });
  const field = sections[i].querySelector('.f-ex');
  if (field && !field.disabled) field.value = ex.spent.some((t) => t > 0) ? ex.spent.map((t) => Math.round(t)).join(',') : '';
}

function setupExercises() {
  if (data.done) return;
  sections.forEach((sec, i) => {
    const n = exCount(i);
    if (!n) return;
    const share = exShare(i);
    const bar = document.createElement('div');
    bar.className = 'ex-bar';
    bar.innerHTML = `<p class="ex-head"><strong class="ex-now"></strong> <span class="ex-left num"></span>`
      + ` <span class="muted small">${fmt(share)} each</span></p>`
      + `<ol class="ex-chips">${exFigs[i].map((_, m) => `<li><button type="button" class="ex-go" data-k="${m}">${m + 1}</button> <span class="ex-t num small"></span></li>`).join('')}</ol>`
      + '<p class="ex-buttons"><button type="button" class="button secondary ex-prev">Previous exercise</button>'
      + ' <button type="button" class="button primary-outline ex-next">Next exercise</button></p>';
    exFigs[i][0].parentElement.before(bar);
    bar.querySelector('.ex-prev').addEventListener('click', () => showExercise(i, state.ex[i].k - 1));
    bar.querySelector('.ex-next').addEventListener('click', () => showExercise(i, state.ex[i].k + 1));
    bar.querySelectorAll('.ex-go').forEach((b) => b.addEventListener('click', () => showExercise(i, Number(b.dataset.k))));
    showExercise(i, state.ex[i].k);
  });
}

function exerciseTick(i, dt) {
  const n = exCount(i);
  if (!n) return;
  const ex = state.ex[i];
  const share = exShare(i);
  const before = ex.spent[ex.k];
  ex.spent[ex.k] += dt;
  if (before < share && ex.spent[ex.k] >= share && ex.k < n - 1) {
    tone();
    showExercise(i, ex.k + 1);
  } else {
    renderExercises(i);
  }
}

function tone() {
  if (!document.querySelector('.t-chime')?.checked) return;
  pluck(81, 0, { gain: 0.2 });
}
let state = loadState();
let running = false;
let lastTick = 0;
let ticker = 0;
let wakeLock = null;

function save() {
  try { localStorage.setItem(STORE, JSON.stringify(state)); } catch { /* not kept */ }
}

const fmt = (s) => {
  const v = Math.max(0, Math.round(s));
  return `${String(Math.floor(v / 60)).padStart(2, '0')}:${String(v % 60).padStart(2, '0')}`;
};

function fillMinutes(i) {
  const input = sections[i]?.querySelector('.f-min');
  if (!input || input.disabled) return;
  const mins = Math.round(state.spent[i] / 60);
  if (mins > 0) input.value = String(mins);
  const done = sections[i].querySelector('.f-done');
  if (done && state.spent[i] >= 60) done.checked = true;
}

function chime() {
  if (!document.querySelector('.t-chime')?.checked) return;
  [0, 0.25, 0.5].forEach((d, k) => pluck(76 + k * 4, d, { gain: 0.25 }));
}

function render() {
  const timer = document.getElementById('timer');
  if (!timer) return;
  const i = Math.min(state.i, blocks.length - 1);
  const finished = state.i >= blocks.length;
  const left = finished ? 0 : blocks[i].minutes * 60 - state.spent[i];
  const n = finished ? 0 : exCount(i);
  timer.querySelector('.timer-block').textContent = finished ? 'All blocks done: log the session below'
    : `${i + 1}. ${blocks[i].name}${n ? ` · exercise ${state.ex[i].k + 1} of ${n}` : ''}`;
  const clock = timer.querySelector('.timer-clock');
  // With several exercises the big clock counts down the current exercise.
  const exLeft = n ? exShare(i) - state.ex[i].spent[state.ex[i].k] : null;
  const shown = exLeft !== null && exLeft > 0 ? exLeft : left;
  clock.textContent = shown >= 0 ? fmt(shown) : `+${fmt(-shown)}`;
  const total = state.spent.reduce((a, b) => a + b, 0);
  timer.querySelector('.timer-total').textContent = `Practised ${fmt(total)} of ${fmt(blocks.reduce((a, b) => a + b.minutes * 60, 0))}`
    + (n ? ` · this block ${fmt(Math.max(0, left))} left` : '');
  timer.querySelectorAll('.timer-blocks li').forEach((li, k) => {
    li.classList.toggle('now', k === state.i);
    li.classList.toggle('past', k < state.i);
  });
  sections.forEach((s, k) => s.classList.toggle('now', running && k === state.i));
  timer.querySelector('.t-start').hidden = running;
  timer.querySelector('.t-start').textContent = state.started ? 'Resume' : 'Start';
  timer.querySelector('.t-pause').hidden = !running;
  timer.querySelector('.t-next').disabled = finished;
}

function tick() {
  const now = performance.now();
  const dt = (now - lastTick) / 1000;
  lastTick = now;
  if (!running || state.i >= blocks.length) return;
  const i = state.i;
  const before = state.spent[i];
  state.spent[i] += dt;
  exerciseTick(i, dt);
  const limit = blocks[i].minutes * 60;
  if (before < limit && state.spent[i] >= limit) {
    chime();
    fillMinutes(i);
    state.i += 1;
    show(state.i);
    if (state.i >= blocks.length) pause();
  }
  if (Math.floor(state.spent[i]) % 5 === 0) save();
  render();
}

async function lockScreen() {
  try { wakeLock = await navigator.wakeLock?.request('screen'); } catch { wakeLock = null; }
}

function start() {
  if (!state.started) {
    state.started = true;
    post(`/practice/session/${data.session}/start`, {});
  }
  if (state.i >= blocks.length) return;
  running = true;
  lastTick = performance.now();
  ticker = window.setInterval(tick, 250);
  lockScreen();
  if (view !== state.i) show(state.i);
  save();
  render();
}

function pause() {
  running = false;
  window.clearInterval(ticker);
  wakeLock?.release?.();
  wakeLock = null;
  state.spent.forEach((_, k) => fillMinutes(k));
  save();
  render();
}

function next() {
  if (state.i >= blocks.length) return;
  fillMinutes(state.i);
  state.i += 1;
  if (state.i >= blocks.length) pause();
  show(state.i);
  save();
  render();
}

function setupTimer() {
  const timer = document.getElementById('timer');
  if (!timer || data.done) return;
  timer.hidden = false;
  timer.querySelector('.t-start').addEventListener('click', start);
  timer.querySelector('.t-pause').addEventListener('click', pause);
  timer.querySelector('.t-next').addEventListener('click', next);
  timer.querySelector('.t-reset').addEventListener('click', () => {
    pause();
    state = { i: 0, spent: blocks.map(() => 0), started: state.started, ex: freshEx() };
    sections.forEach((_, k) => showExercise(k, 0));
    save();
    render();
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && running) lockScreen();
  });
  // Before logging, put the timer's minutes into any empty minute fields.
  document.getElementById('log')?.addEventListener('submit', () => {
    state.spent.forEach((_, k) => fillMinutes(k));
    try { localStorage.removeItem(STORE); localStorage.removeItem(`${STORE}.view`); } catch { /* ignore */ }
  });
  setupMetronome(timer);
  render();
}

// ---------- metronome ----------

function setupMetronome(timer) {
  const toggle = timer.querySelector('.m-toggle');
  const bpm = timer.querySelector('.m-bpm');
  let on = false;
  let timers = [];
  let beat = 0;
  const run = () => {
    timers.forEach((t) => window.clearTimeout(t));
    timers = [];
    // Eight clicks at a time; the next eight are scheduled half a second before these end.
    const ahead = 0.5;
    const pass = (offset) => {
      if (!on) return;
      const sec = 60 / Number(bpm.value);
      for (let k = 0; k < 8; k++) {
        const b = beat++;
        timers.push(at(offset + k * sec, (d) => click(d, b % 4 === 0)));
      }
      timers.push(window.setTimeout(() => pass(ahead), Math.max(0, offset + 8 * sec - ahead) * 1000));
    };
    pass(0);
  };
  const set = (v) => {
    on = v;
    toggle.setAttribute('aria-pressed', String(on));
    toggle.textContent = on ? 'Click off' : 'Click on';
    if (on) { stopAll(); beat = 0; run(); } else { timers.forEach((t) => window.clearTimeout(t)); timers = []; }
  };
  metronomeOff = () => { if (on) set(false); };
  toggle.addEventListener('click', () => set(!on));
  bpm.addEventListener('change', () => { if (on) { beat = 0; run(); } });
}

// ---------- backing track ----------

function setupBacking(fig, m) {
  const box = fig.querySelector('.lw-controls');
  box.hidden = false;
  const play = box.querySelector('.lw-play');
  const stop = box.querySelector('.lw-stop');
  const bpm = box.querySelector('.lw-bpm');
  const status = box.querySelector('.lw-status');
  const clickBox = box.querySelector('.lw-click');
  const cells = [...fig.querySelectorAll('.lw-chart li')];
  const playing = (on) => { play.hidden = on; stop.hidden = !on; if (on) stop.focus(); else play.focus({ preventScroll: true }); };

  play.addEventListener('click', () => {
    stopAll();
    metronomeOff();
    let timers = [];
    let stopped = false;
    const pass = (offset, countIn) => {
      if (stopped) return;
      const beat = 60 / Number(bpm.value);
      let t0 = offset;
      if (countIn) {
        for (let b = 0; b < 4; b++) timers.push(at(t0 + b * beat, (d) => click(d, b === 0)));
        status.textContent = 'Count-in: 4 clicks.';
        t0 += 4 * beat;
      }
      m.chords.forEach((c, i) => {
        timers.push(window.setTimeout(() => {
          cells.forEach((li, j) => li.classList.toggle('on', j === i));
          status.textContent = `${c.symbol} (${c.roman}), ${c.beats} beats.`;
        }, t0 * 1000));
        for (let b = 0; b < c.beats; b++) {
          const t = t0 + b * beat;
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
    playing(true);
    stopCurrent = () => {
      stopped = true;
      timers.forEach((t) => window.clearTimeout(t));
      timers = [];
      cells.forEach((li) => li.classList.remove('on'));
      status.textContent = '';
      playing(false);
      stopCurrent = null;
    };
  });
  stop.addEventListener('click', stopAll);
}

// ---------- ear quiz ----------

function setupQuiz(host, m, section) {
  host.hidden = false;
  const startBtn = host.querySelector('.q-start');
  const replay = host.querySelector('.q-replay');
  const feedback = host.querySelector('.q-feedback');
  const score = host.querySelector('.q-score');
  const choices = host.querySelector('.q-choices');
  const result = section.querySelector('.f-result');
  let asked = 0;
  let right = 0;
  let q = null;
  let shownAt = 0;

  const sound = () => {
    if (!q) return;
    const notes = q.choice.semitones.map((s) => q.root + s);
    if (m.type === 'interval') {
      pluck(notes[0], 0);
      pluck(notes[1], 0.8);
    } else {
      notes.forEach((n, k) => pluck(n, k * 0.35, { gain: 0.22 }));
      const all = notes.length * 0.35 + 0.3;
      notes.forEach((n, k) => pluck(n, all + k * 0.015, { gain: 0.16 }));
    }
  };

  const ask = () => {
    const choice = m.choices[Math.floor(Math.random() * m.choices.length)];
    // Roots from C3 to B3 keep every question inside the guitar's middle range.
    q = { choice, root: 48 + Math.floor(Math.random() * 12) };
    feedback.textContent = 'Listen…';
    feedback.className = 'q-feedback';
    choices.querySelectorAll('button').forEach((b) => { b.disabled = false; });
    shownAt = performance.now();
    sound();
  };

  m.choices.forEach((c) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'button';
    b.textContent = c.label;
    b.disabled = true;
    b.addEventListener('click', async () => {
      if (!q) return;
      const ms = Math.round(performance.now() - shownAt);
      const current = q;
      q = null;
      choices.querySelectorAll('button').forEach((x) => { x.disabled = true; });
      const ok = c.code === current.choice.code;
      asked += 1;
      if (ok) right += 1;
      feedback.textContent = ok ? `Right: ${current.choice.label}.` : `Not quite: it was ${current.choice.label}.`;
      feedback.className = `q-feedback ${ok ? 'right' : 'wrong'}`;
      score.textContent = `${right} of ${asked} right (${Math.round((right / asked) * 100)}%)`;
      if (result && !result.disabled) result.value = String(Math.round((right / asked) * 1000) / 10);
      const done = section.querySelector('.f-done');
      if (done && asked >= 5) done.checked = true;
      post('/practice/ear', { type: m.type, asked: current.choice.code, answer: c.code, root: String(current.root), ms: String(ms) });
      window.setTimeout(ask, ok ? 900 : 1800);
    });
    choices.appendChild(b);
  });

  startBtn.addEventListener('click', () => {
    stopAll();
    startBtn.hidden = true;
    replay.hidden = false;
    ask();
  });
  replay.addEventListener('click', sound);
}

// ---------- draw everything ----------

setupExercises();
setupTimer();
setupSteps();
document.querySelectorAll('figure.lw-backing[data-b]').forEach((fig) => {
  const m = blocks[Number(fig.dataset.b)]?.backing;
  if (m) {
    try { setupBacking(fig, m); } catch (err) { console.error('backing', err); }
  }
});
document.querySelectorAll('.quiz[data-b]').forEach((host) => {
  const i = Number(host.dataset.b);
  const m = blocks[i]?.quiz;
  if (m) {
    try { setupQuiz(host, m, sections[i]); } catch (err) { console.error('quiz', err); }
  }
});
