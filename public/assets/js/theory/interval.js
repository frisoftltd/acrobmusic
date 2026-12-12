// Interval tokens from the formulas in the database: an optional accidental (bb, b, #, ##)
// and a degree 1 to 13, e.g. "1", "b3", "#11", "bb7". Twin of src/Theory/Interval.php.

const TOKEN = /^(bb|b|##|#)?(1[0-3]|[1-9])$/;
const MAJOR_SCALE = [0, 2, 4, 5, 7, 9, 11];
export const ACCIDENTAL_OFFSET = { bb: -2, b: -1, '': 0, '#': 1, '##': 2 };
const PERFECT_DEGREES = [1, 4, 5, 8, 11, 12];
const PERFECT_QUALITY = { bb: 'doubly diminished', b: 'diminished', '': 'perfect', '#': 'augmented', '##': 'doubly augmented' };
const MAJOR_QUALITY = { bb: 'diminished', b: 'minor', '': 'major', '#': 'augmented', '##': 'doubly augmented' };

/**
 * @param {string} token
 * @returns {{token: string, accidental: string, degree: number, letterOffset: number, semitones: number}}
 */
export function parseInterval(token) {
  const m = TOKEN.exec(token);
  if (!m) throw new Error(`Invalid interval token: "${token}"`);
  const accidental = m[1] ?? '';
  const degree = Number(m[2]);
  const letterOffset = (degree - 1) % 7;
  const base = MAJOR_SCALE[letterOffset] + (degree > 7 ? 12 : 0);
  return { token, accidental, degree, letterOffset, semitones: base + ACCIDENTAL_OFFSET[accidental] };
}

/** @param {string} formula space-separated tokens */
export function parseFormula(formula) {
  const tokens = formula.trim().split(/\s+/).filter(Boolean);
  if (tokens.length === 0) throw new Error('Empty formula');
  return tokens.map(parseInterval);
}

/** "Root", "minor 3rd", "perfect 11th", "augmented 9th". */
export function intervalName(interval) {
  if (interval.degree === 1 && interval.accidental === '') return 'Root';
  const table = PERFECT_DEGREES.includes(interval.degree) ? PERFECT_QUALITY : MAJOR_QUALITY;
  return `${table[interval.accidental]} ${ordinal(interval.degree)}`;
}

export function ordinal(n) {
  if (n % 100 >= 11 && n % 100 <= 13) return `${n}th`;
  return n + ({ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] ?? 'th');
}

/**
 * What the tone does, for colour and shape. Same rules as src/Theory/ToneRole.php:
 * 1 root, 3 third, 5 fifth, 7 seventh, 6 sixth, 9/11/13 extension,
 * 2 and 4 suspension when the formula has no third (3 or b3), otherwise colour; anything else colour.
 */
export function toneRole(interval, formula) {
  switch (interval.degree) {
    case 1: return 'root';
    case 3: return 'third';
    case 5: return 'fifth';
    case 7: return 'seventh';
    case 6: return 'sixth';
    case 9: case 11: case 13: return 'extension';
    case 2: case 4: return formula.some((i) => i.degree === 3) ? 'colour' : 'suspension';
    default: return 'colour';
  }
}

export const ROLE_LABELS = {
  root: 'root', third: 'third', fifth: 'fifth', seventh: 'seventh', sixth: 'sixth',
  extension: 'extension', suspension: 'suspension', colour: 'colour tone',
};
