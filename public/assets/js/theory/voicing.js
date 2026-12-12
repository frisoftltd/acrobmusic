// Chord voicings (rows of chord_voicings): parsing, the theory and fingering check, and placing a
// movable shape at a root. Pure functions; twin of src/Theory/Voicing.php.
// frets and fingers list six values low string to high: "x" = not played. Movable shapes store
// frets as offsets from the root fret on root_string; open shapes store real frets and a fixed root.

import { parseFormula } from './interval.js';
import { parseNote, mod12, octaveName } from './pitch.js';
import { spell } from './speller.js';

/** Most frets one hand covers in a voicing (lowest to highest fretted note). */
export const MAX_SPAN = 4;

/**
 * @param {{frets:string, fingers:string, root_string:number|string, is_movable:number|string|boolean, fixed_root:?string, voicing_system:string, inversion:number|string}} row
 */
export function parseVoicing(row) {
  const frets = String(row.frets).trim().split(/\s+/).map((f) => (f === 'x' ? null : Number(f)));
  const fingers = String(row.fingers).trim().split(/\s+/).map((f) => (f === 'x' ? null : f));
  for (const f of frets) if (f !== null && !Number.isInteger(f)) throw new Error(`Bad fret value in "${row.frets}"`);
  return {
    frets, fingers,
    rootString: Number(row.root_string),
    movable: row.is_movable === true || Number(row.is_movable) === 1,
    fixedRoot: row.fixed_root ?? null,
    system: String(row.voicing_system),
    inversion: Number(row.inversion ?? 0),
  };
}

const openOf = (tuning, string) => tuning[tuning.length - string];
const stringOfIndex = (i, n) => n - i;

/**
 * Every problem with a voicing for a chord formula in a tuning; an empty list means it is correct.
 * Checks: shape of the data, notes all in the chord, every essential tone present, the root on its
 * string (or absent for rootless voicings), the bass note matches the inversion, and the fingering
 * (fingers 1-4 rise with the fret, one finger per fret, span at most MAX_SPAN, open strings only in
 * open shapes, at least three strings sound).
 */
export function checkVoicing(v, formula, essential, tuning) {
  const errors = [];
  const n = tuning.length;
  if (v.frets.length !== n || v.fingers.length !== n) return [`needs ${n} fret and finger values`];
  const tones = parseFormula(formula);
  const bySemis = new Map();
  for (const t of tones) if (!bySemis.has(mod12(t.semitones))) bySemis.set(mod12(t.semitones), t);

  const rootPitch = v.movable ? openOf(tuning, v.rootString) : null;
  const fixedPc = v.movable ? null : parseNote(v.fixedRoot ?? 'C').pc;
  if (v.movable && v.fixedRoot !== null) errors.push('a movable shape has no fixed root');
  if (!v.movable && v.fixedRoot === null) errors.push('an open shape needs a fixed root');

  const sounding = [];
  v.frets.forEach((f, i) => {
    const finger = v.fingers[i];
    if ((f === null) !== (finger === null)) errors.push(`string ${stringOfIndex(i, n)}: fret and finger disagree on muting`);
    if (f === null) return;
    const string = stringOfIndex(i, n);
    const pitch = tuning[i] + f; // movable: relative pitch, the root fret is added later
    const semis = v.movable ? mod12(pitch - rootPitch) : mod12(pitch - fixedPc);
    const tone = bySemis.get(semis);
    if (!tone) errors.push(`string ${string}: ${semis} semitones above the root is not in ${formula}`);
    sounding.push({ string, fret: f, finger, pitch, semis, token: tone?.token ?? null });
  });
  if (sounding.length < 3) errors.push('fewer than three strings sound');

  for (const token of essential.trim().split(/\s+/)) {
    const s = mod12(parseFormula(token)[0].semitones);
    if (!sounding.some((x) => x.semis === s)) errors.push(`essential tone ${token} is missing`);
  }

  const onRoot = sounding.find((x) => x.string === v.rootString);
  if (v.system === 'rootless') {
    if (sounding.some((x) => x.semis === 0)) errors.push('a rootless voicing plays the root');
    if (onRoot) errors.push('a rootless voicing must not play its root string');
  } else if (!onRoot || onRoot.semis !== 0) {
    errors.push(`the root is not on string ${v.rootString}`);
  } else if (v.movable && onRoot.fret !== 0) {
    errors.push('a movable shape stores the root string as offset 0');
  }

  if (sounding.length > 0) {
    const bass = sounding.reduce((a, b) => (b.pitch < a.pitch ? b : a));
    const wanted = inversionDegrees(v.inversion, tones);
    const degree = bass.token === null ? null : parseFormula(bass.token)[0].degree;
    if (v.system !== 'rootless' && !wanted.includes(degree)) errors.push(`bass note ${bass.token} does not match inversion ${v.inversion}`);
  }

  errors.push(...fingeringErrors(v, sounding));
  return errors;
}

/** Degrees allowed in the bass for an inversion: root, third (or the suspension), fifth, seventh (or sixth). */
export function inversionDegrees(inversion, tones) {
  const hasThird = tones.some((t) => t.degree === 3);
  switch (inversion) {
    case 0: return [1];
    case 1: return hasThird ? [3] : [2, 4];
    case 2: return [5];
    case 3: return [7, 6];
    default: return [];
  }
}

function fingeringErrors(v, sounding) {
  const errors = [];
  const fretted = [];
  const spanFrets = [];
  for (const s of sounding) {
    if (!v.movable && s.fret === 0) {
      if (s.finger !== '0') errors.push(`string ${s.string}: an open string takes finger 0`);
      continue;
    }
    if (s.finger === '0') { errors.push(`string ${s.string}: finger 0 on a fretted note`); continue; }
    spanFrets.push(s.fret);
    if (s.finger === 'T') continue;
    if (!['1', '2', '3', '4'].includes(s.finger)) { errors.push(`string ${s.string}: unknown finger ${s.finger}`); continue; }
    if (!v.movable && s.fret < 0) errors.push(`string ${s.string}: negative fret in an open shape`);
    fretted.push(s);
  }
  for (const a of fretted) {
    for (const b of fretted) {
      if (a.fret < b.fret && Number(a.finger) >= Number(b.finger)) errors.push(`strings ${a.string} and ${b.string}: finger ${a.finger} on fret offset ${a.fret} but ${b.finger} on ${b.fret}`);
      if (a.string > b.string && a.finger === b.finger && a.fret !== b.fret) errors.push(`finger ${a.finger} is on two frets`);
    }
  }
  if (spanFrets.length > 0 && Math.max(...spanFrets) - Math.min(...spanFrets) > MAX_SPAN) errors.push(`the stretch is wider than ${MAX_SPAN} frets`);
  return errors;
}

/**
 * Root frets where this voicing can be played for a root, lowest first, with every fretted note
 * from fret 1 to maxFret (a movable shape never lands on an open string). Open shapes: [0] when
 * the root matches their fixed root by pitch, else [].
 */
export function rootFrets(v, root, tuning, maxFret) {
  const pc = parseNote(root).pc;
  if (!v.movable) return parseNote(v.fixedRoot).pc === pc ? [0] : [];
  const offsets = v.frets.filter((f) => f !== null);
  const lo = Math.min(...offsets);
  const hi = Math.max(...offsets);
  const out = [];
  for (let r = mod12(pc - openOf(tuning, v.rootString)); r + hi <= maxFret; r += 12) {
    if (r + lo >= 1) out.push(r);
  }
  return out;
}

/**
 * The voicing played for a root: one entry per string (low to high) with the real fret, finger,
 * MIDI note, spelled note and interval token, or null for a muted string.
 * @param {number} rootFret one of rootFrets(); ignored for open shapes
 */
export function placeVoicing(v, root, formula, tuning, rootFret) {
  const n = tuning.length;
  const tones = spell(root, formula);
  const rootPc = parseNote(root).pc;
  const strings = v.frets.map((f, i) => {
    if (f === null) return null;
    const fret = v.movable ? rootFret + f : f;
    const midi = tuning[i] + fret;
    const tone = tones.find((t) => t.pc === mod12(midi));
    if (!tone) throw new Error(`fret ${fret} on string ${n - i} is not in ${root} ${formula}`);
    return { string: n - i, fret, finger: v.fingers[i], midi, note: tone.note, octaveName: octaveName(midi, tone.note), token: tone.token, role: tone.role, isRoot: mod12(midi) === rootPc };
  });
  const frets = strings.filter((s) => s !== null).map((s) => s.fret);
  return { strings, low: Math.min(...frets), high: Math.max(...frets) };
}

/**
 * Where a chord diagram starts: fret 1 (drawn with the nut) when the shape fits in the first
 * `rows` frets, else its lowest fretted note. Returns {base, rows}.
 */
export function diagramWindow(placed, minRows = 4) {
  const fretted = placed.strings.filter((s) => s !== null && s.fret > 0).map((s) => s.fret);
  if (fretted.length === 0) return { base: 1, rows: minRows };
  const lo = Math.min(...fretted);
  const hi = Math.max(...fretted);
  if (hi <= minRows) return { base: 1, rows: minRows };
  return { base: lo, rows: Math.max(minRows, hi - lo + 1) };
}
