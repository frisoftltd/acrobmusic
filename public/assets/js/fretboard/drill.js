// "Find the note": the app names a note, you tap every place it appears from fret 0 to 12.
// Pure logic; the page draws it. Results are kept for this visit only (practice tracking is build step 7).

import { pcPositions } from './model.js';
import { pcName, mod12 } from '../theory/pitch.js';

export const DRILL_MAX_FRET = 12;

export class Drill {
  /** @param {number[]} tuning MIDI numbers low to high @param {() => number} rng returns [0, 1) */
  constructor(tuning, rng = Math.random) {
    this.tuning = tuning;
    this.rng = rng;
    this.lastPc = null;
    this.rounds = 0;
    this.found = 0;
    this.misses = 0;
    this.round = null;
  }

  /** Starts a round on a new pitch class (never the same twice in a row). */
  next() {
    let pc;
    do { pc = Math.floor(this.rng() * 12); } while (pc === this.lastPc);
    this.lastPc = pc;
    // Black keys are asked as a sharp or a flat at random; naturals by their letter.
    const name = pcName(pc, this.rng() < 0.5);
    const targets = pcPositions(this.tuning, DRILL_MAX_FRET, pc);
    this.round = { pc, name, targets, found: new Set(), misses: 0, done: false, gaveUp: false };
    return this.round;
  }

  /** @returns {'found'|'again'|'miss'|'ignored'} */
  tap(string, fret, midi) {
    const r = this.round;
    if (!r || r.done || fret > DRILL_MAX_FRET) return 'ignored';
    const key = `${string}/${fret}`;
    if (mod12(midi) !== r.pc) {
      r.misses++;
      this.misses++;
      return 'miss';
    }
    if (r.found.has(key)) return 'again';
    r.found.add(key);
    this.found++;
    if (r.found.size === r.targets.length) {
      r.done = true;
      this.rounds++;
    }
    return 'found';
  }

  /** Ends the round and returns the positions not yet found. */
  giveUp() {
    const r = this.round;
    if (!r || r.done) return [];
    r.done = true;
    r.gaveUp = true;
    return r.targets.filter((k) => !r.found.has(k));
  }

  /** Share of taps that were right, as a whole percentage, or null before any tap. */
  accuracy() {
    const taps = this.found + this.misses;
    return taps === 0 ? null : Math.round((100 * this.found) / taps);
  }
}
