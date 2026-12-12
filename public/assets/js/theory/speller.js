// Spells a chord or scale from a root and a formula. Twin of src/Theory/Speller.php.
// Letter = root letter + (degree - 1); the accidental makes the pitch match. Db maj7 = Db F Ab C.

import { parseFormula, intervalName, toneRole, ROLE_LABELS } from './interval.js';
import { parseNote, noteName, naturalPc, mod12, ENHARMONIC } from './pitch.js';

/**
 * @param {string} root one of ROOTS
 * @param {string} formula interval tokens
 * @returns {Array<{token:string, note:string, pc:number, semitones:number, name:string, role:string, roleLabel:string}>}
 */
export function spell(root, formula) {
  const r = parseNote(root);
  const intervals = parseFormula(formula);
  return intervals.map((iv) => {
    const letter = (r.letter + iv.letterOffset) % 7;
    const pc = mod12(r.pc + iv.semitones);
    let acc = mod12(pc - naturalPc(letter));
    if (acc > 6) acc -= 12;
    if (acc < -2 || acc > 2) throw new Error(`${root} ${iv.token} needs a triple accidental`);
    const role = toneRole(iv, intervals);
    return { token: iv.token, note: noteName(letter, acc), pc, semitones: iv.semitones, name: intervalName(iv), role, roleLabel: ROLE_LABELS[role] };
  });
}

const doubles = (tones) => tones.filter((t) => Math.abs(parseNote(t.note).accidental) === 2).length;

/**
 * The enharmonic root to suggest, or null. Only when this spelling has a double sharp or double flat
 * and the other spelling of the root needs strictly fewer (Gb dim7 -> F#, D# major -> Eb; C dim7 -> null).
 */
export function enharmonicSuggestion(root, formula) {
  const other = ENHARMONIC[root];
  if (!other) return null;
  const mine = doubles(spell(root, formula));
  return mine > 0 && doubles(spell(other, formula)) < mine ? other : null;
}

/** MIDI number of the root in the octave from C3 (48) to B3 (59), used for playback. */
export function playbackRootMidi(root) {
  return 48 + parseNote(root).pc;
}
