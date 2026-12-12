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
 * Options:
 *   gain (default 0.3);
 *   bendFrom: a MIDI note the pitch starts on and bends up from;
 *   releaseTo, releaseAt: bend back down to this MIDI note, starting `releaseAt` seconds after the attack;
 *   vibrato: true for a pitch wobble (about a quarter tone wide, 5.5 per second) after the attack;
 *   dur: how long the note is held, in seconds (longer notes ring longer);
 *   muted: palm-muted (short and dark); dead: a muted string thud with no clear pitch.
 */
export function pluck(midi, delay = 0, opts = {}) {
  const ac = context();
  if (ac === null) return;
  const f = frequency(midi);
  const t = ac.currentTime + 0.01 + delay;
  const gain = (opts.gain ?? 0.3) * (opts.dead ? 0.7 : 1);
  const len = opts.dead ? 0.05 : opts.muted ? 0.22 : Math.max(1.6, (opts.dur ?? 0) + 0.4);

  const out = ac.createGain();
  out.gain.setValueAtTime(0.0001, t);
  out.gain.exponentialRampToValueAtTime(gain, t + (opts.dead ? 0.002 : 0.005));
  out.gain.exponentialRampToValueAtTime(0.0001, t + len);

  const filter = ac.createBiquadFilter();
  filter.type = 'lowpass';
  if (opts.dead) {
    filter.frequency.setValueAtTime(700, t);
  } else {
    filter.frequency.setValueAtTime(Math.min(f * (opts.muted ? 3 : 8), 12000), t);
    filter.frequency.exponentialRampToValueAtTime(Math.max(f * 1.5, 200), t + (opts.muted ? 0.12 : 0.8));
  }

  const body = ac.createOscillator();
  body.type = opts.dead ? 'square' : 'triangle';
  const shimmer = ac.createOscillator();
  shimmer.type = 'sine';
  const f0 = typeof opts.bendFrom === 'number' ? frequency(opts.bendFrom) : f;
  body.frequency.setValueAtTime(f0, t);
  shimmer.frequency.setValueAtTime(f0 * 2, t);
  if (f0 !== f) {
    body.frequency.linearRampToValueAtTime(f, t + 0.18);
    shimmer.frequency.linearRampToValueAtTime(f * 2, t + 0.18);
  }
  if (typeof opts.releaseTo === 'number') {
    const r = frequency(opts.releaseTo);
    const at = t + Math.max(0.2, opts.releaseAt ?? 0.4);
    body.frequency.setValueAtTime(f, at);
    body.frequency.linearRampToValueAtTime(r, at + 0.18);
    shimmer.frequency.setValueAtTime(f * 2, at);
    shimmer.frequency.linearRampToValueAtTime(r * 2, at + 0.18);
  }
  if (opts.vibrato) {
    const lfo = ac.createOscillator();
    lfo.frequency.value = 5.5;
    const depth = ac.createGain();
    depth.gain.setValueAtTime(0, t);
    depth.gain.setValueAtTime(0, t + 0.2);
    depth.gain.linearRampToValueAtTime(f * 0.015, t + 0.45);
    const depth2 = ac.createGain();
    depth2.gain.value = 2;
    lfo.connect(depth);
    depth.connect(body.frequency);
    depth.connect(depth2).connect(shimmer.frequency);
    lfo.start(t);
    lfo.stop(t + len + 0.1);
  }
  const shimmerGain = ac.createGain();
  shimmerGain.gain.value = opts.dead ? 0.1 : 0.25;

  body.connect(filter);
  shimmer.connect(shimmerGain).connect(filter);
  filter.connect(out).connect(ac.destination);
  for (const o of [body, shimmer]) {
    o.start(t);
    o.stop(t + len + 0.1);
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
