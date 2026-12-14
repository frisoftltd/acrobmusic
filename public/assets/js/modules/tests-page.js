// A test page: plays the sound of ear-test questions. Everything else is a plain form that works without JavaScript.

import { pluck } from '../audio/pluck.js';

document.body.classList.add('js');

let timers = [];

function stop() {
  timers.forEach((t) => window.clearTimeout(t));
  timers = [];
}

/** Plays one question's sound: an interval, a chord, a progression, or a chord then a note. */
function play(a) {
  stop();
  if (a.mode === 'melodic') {
    pluck(a.notes[0], 0);
    pluck(a.notes[1], 0.9);
  } else if (a.mode === 'chord') {
    a.notes.forEach((n, k) => pluck(n, k * 0.35, { gain: 0.22 }));
    const all = a.notes.length * 0.35 + 0.5;
    a.notes.forEach((n, k) => pluck(n, all + k * 0.015, { gain: 0.16 }));
  } else if (a.mode === 'progression') {
    let t = 0;
    const beat = 0.5;
    a.chords.forEach((c) => {
      pluck(c.bass, t, { gain: 0.26, dur: c.beats * beat });
      c.upper.forEach((m, k) => pluck(m, t + 0.02 + k * 0.012, { gain: 0.1, dur: c.beats * beat }));
      t += c.beats * beat;
    });
  } else if (a.mode === 'melody') {
    a.notes.forEach((n, k) => pluck(n, k * 0.012, { gain: 0.14, dur: 1.2 }));
    pluck(a.note, 1.6, { gain: 0.3 });
  }
}

document.querySelectorAll('button.play[data-audio]').forEach((btn) => {
  btn.addEventListener('click', () => {
    try {
      play(JSON.parse(btn.dataset.audio));
    } catch (e) {
      // A broken data attribute plays nothing.
    }
  });
});
