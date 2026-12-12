// Note names, pitch classes, octaves and frequencies. Twin of src/Theory/Pitch.php.

export const LETTERS = ['C', 'D', 'E', 'F', 'G', 'A', 'B'];
const NATURAL_PC = [0, 2, 4, 5, 7, 9, 11];
const ACC = { bb: -2, b: -1, '': 0, '#': 1, '##': 2 };

/** The 17 root spellings offered in the app. */
export const ROOTS = ['C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B'];

/** The other spelling of each black-key root. */
export const ENHARMONIC = { 'C#': 'Db', Db: 'C#', 'D#': 'Eb', Eb: 'D#', 'F#': 'Gb', Gb: 'F#', 'G#': 'Ab', Ab: 'G#', 'A#': 'Bb', Bb: 'A#' };

const SHARP_NAMES = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
const FLAT_NAMES = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];

export const mod12 = (n) => ((n % 12) + 12) % 12;

/** @param {string} name e.g. "F##", "Bbb", "C" */
export function parseNote(name) {
  const m = /^([A-G])(bb|b|##|#)?$/.exec(name);
  if (!m) throw new Error(`Invalid note name: "${name}"`);
  const letter = LETTERS.indexOf(m[1]);
  const accidental = ACC[m[2] ?? ''];
  return { name, letter, accidental, pc: mod12(NATURAL_PC[letter] + accidental) };
}

/** Letter index 0-6 (C-B) plus an accidental -2..2 gives a name. */
export function noteName(letter, accidental) {
  if (accidental < -2 || accidental > 2) throw new Error('Accidental out of range');
  return LETTERS[letter] + (accidental > 0 ? '#'.repeat(accidental) : 'b'.repeat(-accidental));
}

export function naturalPc(letter) {
  return NATURAL_PC[letter];
}

/** Name for a pitch class with no musical context. */
export function pcName(pc, preferFlats) {
  return (preferFlats ? FLAT_NAMES : SHARP_NAMES)[mod12(pc)];
}

/** Scientific pitch name; the octave follows the letter (MIDI 60 as B# is "B#3"). */
export function octaveName(midi, note) {
  const n = parseNote(note);
  if (mod12(midi) !== n.pc) throw new Error(`${note} is not MIDI ${midi}`);
  return note + (Math.floor((midi - n.accidental) / 12) - 1);
}

export function frequency(midi) {
  return 440 * 2 ** ((midi - 69) / 12);
}

/**
 * For display: note names ("F##" -> "F♯♯", "Bb3" -> "B♭3"), interval tokens ("b3" -> "♭3") and
 * chord symbols or labels ("m7b5" -> "m7♭5", "Dorian b2" -> "Dorian ♭2"). Words keep their b ("Major blues").
 */
export function display(text) {
  const m = /^([A-G])(bb|b|##|#)?(\d*)$/.exec(text);
  if (m) return m[1] + (m[2] ?? '').replace(/#/g, '♯').replace(/b/g, '♭') + m[3];
  return text.replace(/#/g, '♯').replace(/b(?=b?\d)/g, '♭');
}

/** For screen readers: "F##" -> "F double sharp". */
export function spoken(name) {
  const n = parseNote(name);
  const words = { '-2': ' double flat', '-1': ' flat', 0: '', 1: ' sharp', 2: ' double sharp' };
  return LETTERS[n.letter] + words[n.accidental];
}
