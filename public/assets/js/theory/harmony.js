// Chords in a key: Roman numerals, progression steps spelled in a key, diatonic chords of a scale,
// and choosing voicings that move the hand as little as possible. Twin of src/Theory/Harmony.php
// and src/Theory/Roman.php (except chooseVoicings, which only the browser needs).

import { parseInterval, parseFormula } from './interval.js';
import { mod12 } from './pitch.js';
import { spell } from './speller.js';

const NUMERALS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII'];
const ACC = { bb: '♭♭', b: '♭', '': '', '#': '♯', '##': '♯♯' };

/** Lowercase when the formula has a b3 and no 3. */
export function isMinorQuality(formula) {
  const tokens = parseFormula(formula).map((t) => t.token);
  return tokens.includes('b3') && !tokens.includes('3');
}

/** Roman numeral for a step: its root as an interval token above the tonic, and the chord's formula. */
export function roman(degree, formula) {
  const iv = parseInterval(degree);
  if (iv.degree > 7) throw new Error(`A progression root must be degree 1 to 7, got "${degree}"`);
  const n = NUMERALS[iv.degree - 1];
  return ACC[iv.accidental] + (isMinorQuality(formula) ? n.toLowerCase() : n);
}

/** The note a degree token names in a key: ("Bb", "2") -> "C", ("C", "b7") -> "Bb". */
export function degreeNote(key, degree) {
  return spell(key, `1 ${degree}`)[1].note;
}

/**
 * A progression spelled in a key.
 * @param {Array<{deg:string, q:string, beats:number}>} steps
 * @param {Map<string,{formula:string, symbol:string}>|Object} chordTypes by code
 */
export function realize(key, steps, chordTypes) {
  const get = (q) => (chordTypes instanceof Map ? chordTypes.get(q) : chordTypes[q]);
  return steps.map((s) => {
    const type = get(s.q);
    if (!type) throw new Error(`Unknown chord type ${s.q}`);
    const root = degreeNote(key, s.deg);
    const tones = spell(root, type.formula);
    return { deg: s.deg, q: s.q, beats: Number(s.beats), root, symbol: root + type.symbol, notes: tones.map((t) => t.note), roman: roman(s.deg, type.formula) };
  });
}

/** Double sharps and flats in a progression spelled in a key (Infinity when it cannot be spelled). */
export function doubleCount(key, steps, chordTypes) {
  try {
    return realize(key, steps, chordTypes).flatMap((c) => [c.root, ...c.notes]).filter((n) => /##|bb/.test(n.slice(1))).length;
  } catch {
    return Infinity;
  }
}

/**
 * The chord type whose formula has exactly these semitones above its root (mod 12, in stacking order).
 * @param {number[]} semis e.g. [0, 4, 7, 11]
 * @param {Array<{code:string, formula:string}>} types
 */
export function matchChord(semis, types) {
  const want = semis.map(mod12).join(' ');
  return types.find((t) => parseFormula(t.formula).map((i) => mod12(i.semitones)).join(' ') === want) ?? null;
}

/**
 * Triads (size 3) or seventh chords (size 4) built in thirds on each degree of a seven-note scale.
 * @returns {Array<{deg:string, root:string, code:string|null, symbol:string, notes:string[], roman:string}>}
 */
export function diatonicChords(key, scaleFormula, size, types) {
  const scale = parseFormula(scaleFormula);
  if (scale.length !== 7) throw new Error('Diatonic chords need a seven-note scale');
  const notes = spell(key, scaleFormula).map((t) => t.note);
  return scale.map((deg, i) => {
    const idx = Array.from({ length: size }, (_, k) => (i + 2 * k) % 7);
    const semis = idx.map((j) => mod12(scale[j].semitones - deg.semitones));
    const type = matchChord(semis, types);
    const chordNotes = idx.map((j) => notes[j]);
    return {
      deg: deg.token, root: notes[i], code: type?.code ?? null,
      symbol: type ? notes[i] + type.symbol : '', notes: chordNotes,
      roman: type ? roman(deg.token, type.formula) : '',
    };
  });
}

/**
 * Picks one placed voicing per chord so the hand moves as little as possible (Viterbi over the
 * candidates). Cost of a move = distance between the average fretted positions of the two shapes,
 * plus each shape's difficulty. The first chord also pays its distance from `nearFret`.
 * @param {Array<Array<{centre:number, difficulty:number}>>} candidates per chord (non-empty lists)
 * @returns {number[]} chosen index per chord
 */
export function chooseVoicings(candidates, nearFret) {
  if (candidates.length === 0) return [];
  let cost = candidates[0].map((c) => Math.abs(c.centre - nearFret) + c.difficulty);
  const back = [];
  for (let i = 1; i < candidates.length; i++) {
    const prev = candidates[i - 1];
    const next = [];
    const from = [];
    for (const c of candidates[i]) {
      let best = Infinity;
      let arg = 0;
      prev.forEach((p, j) => {
        const v = cost[j] + Math.abs(c.centre - p.centre);
        if (v < best) { best = v; arg = j; }
      });
      next.push(best + c.difficulty);
      from.push(arg);
    }
    cost = next;
    back.push(from);
  }
  let k = cost.indexOf(Math.min(...cost));
  const out = [k];
  for (let i = back.length - 1; i >= 0; i--) {
    k = back[i][k];
    out.unshift(k);
  }
  return out;
}
