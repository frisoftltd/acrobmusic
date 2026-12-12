// Fingering positions for scales and arpeggios: CAGED windows, pentatonic boxes and
// three-notes-per-string patterns. Pure functions; twin of src/Theory/Positions.php.
// Strings are numbered guitar-style (1 = highest); tunings are MIDI numbers low to high.
//
// Definitions used everywhere (also printed on the page):
// - CAGED window: a four-fret span around one of the five CAGED chord shapes, anchored on the root. C and G shapes: root fret r on string 5 / 6, frets r-3 to r.
//   A and E shapes: root on string 5 / 6, frets r-1 to r+2. D shape: root on string 4, frets r to r+3.
//   r is the lowest root fret where the chord shape fits above the nut; a window that would start
//   at fret -1 starts at the nut instead (open E, open A).
// - Notes-per-string pattern: start on one scale degree on the lowest string, then take the next
//   2 (pentatonic) or 3 (seven-note scales) scale notes on each string, moving up in pitch.
//   The pattern sits at the lowest fret where no note falls below the nut.
// - Blues scales: the pentatonic box they contain, plus each extra note on the string whose
//   range (from its first box note up to the next string's first box note) contains it.

import { mod12, parseNote } from './pitch.js';
import { parseFormula } from './interval.js';

/** Semitones between adjacent strings, low to high, in standard tuning. */
export const STANDARD_STEPS = [5, 5, 5, 4, 5];

/** The CAGED shapes: root string, lowest chord-shape fret and window, all relative to the root fret. */
export const CAGED = [
  { shape: 'C', rootString: 5, chordMin: -3, lo: -3, hi: 0 },
  { shape: 'A', rootString: 5, chordMin: 0, lo: -1, hi: 2 },
  { shape: 'G', rootString: 6, chordMin: -3, lo: -3, hi: 0 },
  { shape: 'E', rootString: 6, chordMin: 0, lo: -1, hi: 2 },
  { shape: 'D', rootString: 4, chordMin: 0, lo: 0, hi: 3 },
];

const MAJOR_PENT = [0, 2, 4, 7, 9];
const MINOR_PENT = [0, 3, 5, 7, 10];

/** True when the tuning has six strings spaced like standard tuning (any pitch, e.g. half step down). */
export function hasStandardSpacing(tuning) {
  if (tuning.length !== 6) return false;
  return STANDARD_STEPS.every((step, i) => tuning[i + 1] - tuning[i] === step);
}

const openOf = (tuning, string) => tuning[tuning.length - string];

/** Distinct semitones (0-11) of a formula, in formula order. */
export function semitoneSet(formula) {
  const out = [];
  for (const iv of parseFormula(formula)) {
    const s = mod12(iv.semitones);
    if (!out.includes(s)) out.push(s);
  }
  return out;
}

/**
 * The five CAGED windows for a root, sorted by fret.
 * @returns {Array<{shape:string, rootString:number, rootFret:number, from:number, to:number}>}
 */
export function cagedWindows(tuning, root) {
  if (!hasStandardSpacing(tuning)) return [];
  const pc = parseNote(root).pc;
  return CAGED.map((c) => {
    let r = mod12(pc - openOf(tuning, c.rootString));
    while (r + c.chordMin < 0) r += 12;
    return { shape: c.shape, rootString: c.rootString, rootFret: r, from: Math.max(0, r + c.lo), to: r + c.hi };
  }).sort((a, b) => a.from - b.from || a.to - b.to);
}

/** Cells ("string/fret") of the given pitch classes inside a fret window. */
export function windowCells(tuning, pcs, from, to) {
  const cells = [];
  for (let string = 1; string <= tuning.length; string++) {
    for (let fret = from; fret <= to; fret++) {
      if (pcs.includes(mod12(openOf(tuning, string) + fret))) cells.push({ string, fret, midi: openOf(tuning, string) + fret });
    }
  }
  return cells;
}

/**
 * A notes-per-string pattern. `semis` are the scale's semitones above the root (0-11, ascending
 * order not required); the pattern starts on semis[start] on the lowest string.
 * @returns {Array<{string:number, fret:number, midi:number}>} low string first, ascending pitch
 */
export function npsPattern(tuning, root, semis, start, perString) {
  const sorted = [...new Set(semis.map(mod12))].sort((a, b) => a - b);
  const rootPc = parseNote(root).pc;
  const first = mod12(rootPc + mod12(semis[start]));
  const n = tuning.length;
  const low = tuning[0];
  let startFret = mod12(first - low);
  for (;;) {
    const cells = [];
    let midi = low + startFret;
    for (let i = 0; i < n; i++) {
      const open = tuning[i];
      for (let k = 0; k < perString; k++) {
        if (i > 0 || k > 0) midi = nextScaleMidi(midi, rootPc, sorted);
        cells.push({ string: n - i, fret: midi - open, midi });
      }
    }
    if (cells.every((c) => c.fret >= 0)) return cells;
    startFret += 12;
  }
}

function nextScaleMidi(midi, rootPc, sorted) {
  for (let m = midi + 1; m <= midi + 12; m++) {
    if (sorted.includes(mod12(m - rootPc))) return m;
  }
  throw new Error('Empty scale');
}

/**
 * The pentatonic this scale contains when it is a six-note scale built on one (the blues scales):
 * {pent: semitones of that pentatonic, extra: the added semitones}, else null.
 */
export function pentatonicCore(semis) {
  const set = new Set(semis.map(mod12));
  if (set.size !== 6) return null;
  for (const pent of [MINOR_PENT, MAJOR_PENT]) {
    if (pent.every((s) => set.has(s))) return { pent, extra: [...set].filter((s) => !pent.includes(s)) };
  }
  return null;
}

/** A pentatonic box plus the extra notes of a blues scale (see the rule at the top). */
export function bluesBox(tuning, root, core, start) {
  const box = npsPattern(tuning, root, core.pent, start, 2);
  const rootPc = parseNote(root).pc;
  const extraPcs = core.extra.map((s) => mod12(rootPc + s));
  const cells = [...box];
  const n = tuning.length;
  for (let i = 0; i < n; i++) {
    const string = n - i;
    const lo = box.find((c) => c.string === string).midi;
    const next = box.find((c) => c.string === string - 1);
    const hi = next ? next.midi - 1 : Math.max(...box.filter((c) => c.string === string).map((c) => c.midi));
    for (let m = lo; m <= hi; m++) {
      if (extraPcs.includes(mod12(m))) cells.push({ string, fret: m - tuning[i], midi: m });
    }
  }
  return cells.sort((a, b) => b.string - a.string || a.fret - b.fret);
}

/**
 * Every position on offer for a chord or scale in this tuning (empty when the spacing is not standard).
 * Each has an id, a kind, a label and its cells. The formula's first token must be the root.
 * @param {'chord'|'scale'} kind
 */
export function positionsFor(tuning, root, formula, kind) {
  if (!hasStandardSpacing(tuning)) return [];
  const tokens = parseFormula(formula);
  const semis = semitoneSet(formula);
  const rootPc = parseNote(root).pc;
  const pcs = semis.map((s) => mod12(rootPc + s));
  const out = [];
  for (const w of cagedWindows(tuning, root)) {
    out.push({
      id: `caged-${w.shape}`, system: 'caged', shape: w.shape,
      label: `${w.shape} shape`, detail: `frets ${w.from} to ${w.to}`,
      from: w.from, to: w.to, cells: windowCells(tuning, pcs, w.from, w.to),
    });
  }
  if (kind !== 'scale') return out;

  const degreeToken = (s) => tokens.find((t) => mod12(t.semitones) === s)?.token ?? null;
  const core = pentatonicCore(semis);
  if (semis.length === 5 || core) {
    const pent = core ? core.pent : [...semis].sort((a, b) => a - b);
    pent.forEach((s, i) => {
      const cells = core ? bluesBox(tuning, root, core, i) : npsPattern(tuning, root, pent, i, 2);
      out.push(npsEntry('pent', i, degreeToken(s), cells));
    });
  } else if (semis.length === 7) {
    const sorted = [...semis].sort((a, b) => a - b);
    sorted.forEach((s, i) => out.push(npsEntry('3nps', i, degreeToken(s), npsPattern(tuning, root, sorted, i, 3))));
  }
  return out;
}

function npsEntry(system, i, token, cells) {
  const frets = cells.map((c) => c.fret);
  const from = Math.min(...frets);
  const to = Math.max(...frets);
  const name = system === 'pent' ? 'Position' : '3 notes per string';
  return {
    id: `${system}-${i + 1}`, system, shape: null, startToken: token,
    label: `${name} ${i + 1}`, detail: `starts on the ${token} on string 6, frets ${from} to ${to}`,
    from, to, cells,
  };
}
