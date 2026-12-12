// Pure fretboard maths: which fret holds which pitch, and where a chord or scale falls.
// Strings are numbered guitar-style: 1 = highest-pitched string. Tunings list MIDI numbers low to high.

import { mod12, pcName, octaveName } from '../theory/pitch.js';

export const SINGLE_DOTS = [3, 5, 7, 9, 15, 17, 19, 21];
export const DOUBLE_DOTS = [12, 24];

/** 0, 1 or 2 inlay dots at this fret. */
export function inlay(fret) {
  if (DOUBLE_DOTS.includes(fret)) return 2;
  return SINGLE_DOTS.includes(fret) ? 1 : 0;
}

/** Guitar string number (1 = highest) for an index into a low-to-high tuning. */
export function stringNumber(index, stringCount) {
  return stringCount - index;
}

/** MIDI number at a fret: open string plus one semitone per fret. */
export function fretMidi(tuning, string, fret) {
  const open = tuning[tuning.length - string];
  if (open === undefined) throw new Error(`No string ${string}`);
  return open + fret;
}

/**
 * Every position of a spelled chord or scale (from speller.spell) between fret 0 and maxFret.
 * Each cell carries the spelled note, its octave name, the interval token and the tone role.
 */
export function positions(tuning, maxFret, tones) {
  const byPc = new Map(tones.map((t) => [t.pc, t]));
  const cells = [];
  for (let string = 1; string <= tuning.length; string++) {
    for (let fret = 0; fret <= maxFret; fret++) {
      const midi = fretMidi(tuning, string, fret);
      const t = byPc.get(mod12(midi));
      if (t) cells.push({ string, fret, midi, note: t.note, octaveName: octaveName(midi, t.note), token: t.token, role: t.role, roleLabel: t.roleLabel, intervalName: t.name });
    }
  }
  return cells;
}

/** Every cell with its plain note name, for the "notes only" view. */
export function allNotes(tuning, maxFret, preferFlats) {
  const cells = [];
  for (let string = 1; string <= tuning.length; string++) {
    for (let fret = 0; fret <= maxFret; fret++) {
      const midi = fretMidi(tuning, string, fret);
      cells.push({ string, fret, midi, note: pcName(mod12(midi), preferFlats) });
    }
  }
  return cells;
}

/** Positions of one pitch class between fret 0 and maxFret, as "string/fret" keys. */
export function pcPositions(tuning, maxFret, pc) {
  const keys = [];
  for (let string = 1; string <= tuning.length; string++) {
    for (let fret = 0; fret <= maxFret; fret++) {
      if (mod12(fretMidi(tuning, string, fret)) === mod12(pc)) keys.push(`${string}/${fret}`);
    }
  }
  return keys;
}
