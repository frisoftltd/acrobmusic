// A short plucked-string sound from two oscillators, so pitch is exact at every fret.

import { frequency } from '../theory/pitch.js';

let ctx = null;

function context() {
  if (ctx === null) {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    ctx = new AC();
  }
  if (ctx.state === 'suspended') ctx.resume();
  return ctx;
}

/**
 * Plays one MIDI note, optionally delayed by `delay` seconds.
 * Options: gain (default 0.3); bendFrom, a MIDI note the pitch starts on and bends up from.
 */
export function pluck(midi, delay = 0, opts = {}) {
  const ac = context();
  if (ac === null) return;
  const f = frequency(midi);
  const t = ac.currentTime + 0.01 + delay;
  const gain = opts.gain ?? 0.3;

  const out = ac.createGain();
  out.gain.setValueAtTime(0.0001, t);
  out.gain.exponentialRampToValueAtTime(gain, t + 0.005);
  out.gain.exponentialRampToValueAtTime(0.0001, t + 1.6);

  const filter = ac.createBiquadFilter();
  filter.type = 'lowpass';
  filter.frequency.setValueAtTime(Math.min(f * 8, 12000), t);
  filter.frequency.exponentialRampToValueAtTime(Math.max(f * 1.5, 200), t + 0.8);

  const body = ac.createOscillator();
  body.type = 'triangle';
  const shimmer = ac.createOscillator();
  shimmer.type = 'sine';
  if (typeof opts.bendFrom === 'number') {
    const f0 = frequency(opts.bendFrom);
    body.frequency.setValueAtTime(f0, t);
    body.frequency.linearRampToValueAtTime(f, t + 0.18);
    shimmer.frequency.setValueAtTime(f0 * 2, t);
    shimmer.frequency.linearRampToValueAtTime(f * 2, t + 0.18);
  } else {
    body.frequency.value = f;
    shimmer.frequency.value = f * 2;
  }
  const shimmerGain = ac.createGain();
  shimmerGain.gain.value = 0.25;

  body.connect(filter);
  shimmer.connect(shimmerGain).connect(filter);
  filter.connect(out).connect(ac.destination);
  for (const o of [body, shimmer]) {
    o.start(t);
    o.stop(t + 1.7);
  }
}

/** Plays a list of MIDI notes one after another. */
export function playSequence(midis, gap = 0.28) {
  midis.forEach((m, i) => pluck(m, i * gap));
}

/** A short metronome click, optionally delayed; accented clicks are higher. */
export function click(delay = 0, accent = false) {
  const ac = context();
  if (ac === null) return;
  const t = ac.currentTime + 0.01 + delay;
  const out = ac.createGain();
  out.gain.setValueAtTime(0.0001, t);
  out.gain.exponentialRampToValueAtTime(accent ? 0.22 : 0.12, t + 0.002);
  out.gain.exponentialRampToValueAtTime(0.0001, t + 0.05);
  const o = ac.createOscillator();
  o.type = 'square';
  o.frequency.value = accent ? 1760 : 1320;
  o.connect(out).connect(ac.destination);
  o.start(t);
  o.stop(t + 0.06);
}
