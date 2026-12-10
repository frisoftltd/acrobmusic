// Checks the music theory in database/seed_reference.sql.
// Run: node tests/check_seed.mjs   (no dependencies)
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const sql = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '../database/seed_reference.sql'), 'utf8');
let failures = 0, checks = 0;
const ok = (cond, msg) => { checks++; if (!cond) { failures++; console.log('FAIL ' + msg); } };

// --- interval tokens -------------------------------------------------------
const MAJOR = [0, 2, 4, 5, 7, 9, 11];
function parseToken(t) {
  const m = /^(bb|b|##|#)?(1[0-3]|[1-9])$/.exec(t);
  if (!m) return null;
  const acc = { bb: -2, b: -1, '': 0, '#': 1, '##': 2 }[m[1] ?? ''];
  const degree = Number(m[2]);
  const d0 = (degree - 1) % 7;                       // 0-6, letter offset
  return { degree, letter: d0, semis: MAJOR[d0] + acc };
}
const pcs = f => new Set(f.split(' ').map(t => ((parseToken(t).semis % 12) + 12) % 12));

// --- spelling --------------------------------------------------------------
const LETTERS = ['C', 'D', 'E', 'F', 'G', 'A', 'B'], NAT = [0, 2, 4, 5, 7, 9, 11];
function spell(root, formula) {
  const L = LETTERS.indexOf(root[0]);
  const rootPc = (NAT[L] + (root.slice(1) === '#' ? 1 : root.slice(1) === 'b' ? -1 : 0) + 12) % 12;
  return formula.split(' ').map(t => {
    const p = parseToken(t), li = (L + p.letter) % 7;
    const target = (rootPc + p.semis + 120) % 12;
    let acc = ((target - NAT[li]) % 12 + 12) % 12; if (acc > 6) acc -= 12;
    return LETTERS[li] + (acc > 0 ? '#'.repeat(acc) : 'b'.repeat(-acc));
  }).join(' ');
}

// --- read seed rows --------------------------------------------------------
const chords = {}, scales = {}, scaleById = {};
for (const m of sql.matchAll(/\(\s*(\d+),\s*'([^']+)',\s*'[^']*',\s*'[^']*',\s*'(triad|sixth|seventh|extended|suspended|added|altered)',\s*'([^']+)',\s*'([^']+)'/g))
  chords[m[2]] = { formula: m[4], essential: m[5] };
for (const m of sql.matchAll(/\(\s*(\d+),\s*'([^']+)',\s*'[^']+',\s*'(major|melodic_minor|harmonic_minor|pentatonic|blues|symmetric)',\s*'([^']+)',\s*(NULL|\d+),\s*(NULL|\d+),\s*(\d)/g)) {
  const s = { id: +m[1], code: m[2], formula: m[4], parent: m[5] === 'NULL' ? null : +m[5], degree: m[6] === 'NULL' ? null : +m[6] };
  scales[s.code] = s; scaleById[s.id] = s;
}
ok(Object.keys(chords).length === 33, `33 chord types parsed (got ${Object.keys(chords).length})`);
ok(Object.keys(scales).length === 28, `28 scales parsed (got ${Object.keys(scales).length})`);

// 1. tokens valid, no duplicate pitch classes in a formula
for (const [code, c] of Object.entries({ ...chords, ...Object.fromEntries(Object.entries(scales).map(([k, v]) => [k, v])) })) {
  const toks = c.formula.split(' ');
  ok(toks.every(parseToken), `${code}: all tokens valid`);
  ok(pcs(c.formula).size === toks.length, `${code}: no repeated pitch class`);
  ok(toks[0] === '1', `${code}: starts on the root`);
}
// 2. essential tones are part of the formula
for (const [code, c] of Object.entries(chords))
  ok(c.essential.split(' ').every(t => c.formula.split(' ').includes(t)), `${code}: essential tones within formula`);

// 3. seven-note scales use each letter once (correct spelling in every key)
for (const s of Object.values(scales)) {
  const toks = s.formula.split(' ');
  // Altered is spelled the jazz way (b9 #9 3 #11 b13 b7), which repeats letter 2 on purpose.
  if (toks.length === 7 && s.code !== 'altered') ok(new Set(toks.map(t => parseToken(t).letter)).size === 7, `${s.code}: one letter per degree`);
}

// 4. every mode is its parent rotated to the stated degree
for (const s of Object.values(scales)) {
  if (s.parent == null) continue;
  const p = scaleById[s.parent], semis = p.formula.split(' ').map(t => parseToken(t).semis);
  const start = semis[s.degree - 1];
  const rotated = new Set(semis.map(x => ((x - start) % 12 + 12) % 12));
  ok([...rotated].sort((a, b) => a - b).join() === [...pcs(s.formula)].sort((a, b) => a - b).join(), `${s.code} = ${p.code} from degree ${s.degree}`);
}

// 5. chord-scale options: every chord tone is in the scale
const INTENTIONAL = {
  '7|minor_blues': 'blues b3 against the major 3 is the point',
  '7|altered': 'a plain 7 symbol on a V to minor may be played altered: the scale replaces the 5 with b5/#5',
  '7#9|altered': 'same: the #9 chord is commonly treated as altered, replacing the natural 5',
};
for (const m of sql.matchAll(/SELECT '([^']+)'(?: AS chord)?,\s*'([^']+)'(?: AS scale)?,\s*(\d+)/g)) {
  const [ , chord, scale] = m;
  ok(chords[chord] && scales[scale], `option ${chord}/${scale} refers to known codes`);
  if (!chords[chord] || !scales[scale] || INTENTIONAL[`${chord}|${scale}`]) continue;
  const sp = pcs(scales[scale].formula);
  ok([...pcs(chords[chord].formula)].every(x => sp.has(x)), `${chord} tones all inside ${scale}`);
}

// 6. hand-checked spellings
const expect = [
  ['Db', chords['maj7'].formula, 'Db F Ab C'],
  ['C', chords['dim7'].formula, 'C Eb Gb Bbb'],
  ['F#', chords['m7b5'].formula, 'F# A C E'],
  ['Bb', chords['13'].formula, 'Bb D F Ab C G'],
  ['E', chords['7#9'].formula, 'E G# B D F##'],
  ['G', chords['7alt'].formula, 'G B F Ab A# C# Eb'],
  ['C', scales['altered'].formula, 'C Db D# E Gb Ab Bb'],
  ['A', scales['harmonic_minor'].formula, 'A B C D E F G#'],
  ['Gb', scales['major'].formula, 'Gb Ab Bb Cb Db Eb F'],
  ['D', scales['dorian'].formula, 'D E F G A B C'],
  ['F', scales['lydian'].formula, 'F G A B C D E'],
  ['E', scales['phrygian_dominant'].formula, 'E F G# A B C D'],
  ['A', scales['minor_blues'].formula, 'A C D Eb E G'],
  ['C', scales['whole_tone'].formula, 'C D E F# G# Bb'],
  ['C', scales['dim_half_whole'].formula, 'C Db D# E F# G A Bb'],
];
for (const [root, f, want] of expect) { const got = spell(root, f); ok(got === want, `${root} ${f} -> ${want} (got ${got})`); }

// 7. progressions: valid degrees and qualities; blues forms are 12 bars
for (const m of sql.matchAll(/\('([a-z0-9-]+)', '[^']+', '(?:major|minor|modal|blues)', '[a-z_]+',\s*'(\[[^']+\])'/g)) {
  const steps = JSON.parse(m[2]);
  ok(steps.every(s => parseToken(s.deg) && chords[s.q]), `progression ${m[1]} uses valid degrees and chord codes`);
  if (m[1].startsWith('blues')) ok(steps.reduce((a, s) => a + s.beats, 0) === 48, `${m[1]} is 12 bars of 4/4`);
}

// 8. tunings map to the right open-string names
const NAMES = ['C', 'C#', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'Ab', 'A', 'Bb', 'B'];
const tun = Object.fromEntries([...sql.matchAll(/\(\d, '([a-z-]+)',\s+'[^']+',\s+'([\d ]+)'/g)].map(m => [m[1], m[2].split(' ').map(n => NAMES[n % 12]).join(' ')]));
ok(tun['standard'] === 'E A D G B E', `standard tuning (got ${tun['standard']})`);
ok(tun['half-step-down'] === 'Eb Ab C# F# Bb Eb', `half step down (got ${tun['half-step-down']})`);
ok(tun['drop-d'] === 'D A D G B E', 'drop D');
ok(tun['dadgad'] === 'D A D G A D', 'DADGAD');
ok(tun['open-g'] === 'D G D G B D', 'open G');

console.log(`${checks - failures}/${checks} checks passed`);
process.exit(failures ? 1 : 0);
