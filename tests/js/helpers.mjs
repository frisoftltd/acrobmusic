import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

export const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..');
export const fixtures = JSON.parse(readFileSync(join(ROOT, 'tests/fixtures/theory/fretboard.json'), 'utf8'));

/** Every chord and scale formula in database/seed_reference.sql, keyed "chord:code" / "scale:code". */
export function seedFormulas() {
  const sql = readFileSync(join(ROOT, 'database/seed_reference.sql'), 'utf8');
  const out = {};
  for (const m of sql.matchAll(/\(\s*\d+,\s*'([^']+)',\s*'[^']*',\s*'[^']*',\s*'(?:triad|sixth|seventh|extended|suspended|added|altered)',\s*'([^']+)'/g)) out[`chord:${m[1]}`] = m[2];
  for (const m of sql.matchAll(/\(\s*\d+,\s*'([^']+)',\s*'[^']+',\s*'(?:major|melodic_minor|harmonic_minor|pentatonic|blues|symmetric)',\s*'([^']+)'/g)) out[`scale:${m[1]}`] = m[2];
  return out;
}

/** Chord types from the seed: code => {formula, essential, symbol}. */
export function seedChordTypes() {
  const sql = readFileSync(join(ROOT, 'database/seed_reference.sql'), 'utf8');
  const out = {};
  for (const m of sql.matchAll(/\(\s*\d+,\s*'([^']+)',\s*'[^']*',\s*'([^']*)',\s*'(?:triad|sixth|seventh|extended|suspended|added|altered)',\s*'([^']+)',\s*'([^']+)'/g)) {
    out[m[1]] = { code: m[1], symbol: m[2], formula: m[3], essential: m[4] };
  }
  return out;
}

/** Curated progressions from the seed: [{code, tonality, steps}]. */
export function seedProgressions() {
  const sql = readFileSync(join(ROOT, 'database/seed_reference.sql'), 'utf8');
  return [...sql.matchAll(/\(\s*'([^']+)',\s*'[^']+',\s*'(major|minor|modal|blues)',\s*'[a-z_]+',\s*'(\[[^']+\])'/g)]
    .map((m) => ({ code: m[1], tonality: m[2], steps: JSON.parse(m[3]) }));
}

/** Rows of database/migrations/003_chord_voicings.sql as objects with the column names. */
export function seedVoicings() {
  const sql = readFileSync(join(ROOT, 'database/migrations/003_chord_voicings.sql'), 'utf8');
  const cols = ['chord', 'code', 'name', 'voicing_system', 'caged_shape', 'inversion', 'root_string', 'is_movable', 'fixed_root', 'frets', 'fingers', 'difficulty'];
  const rows = [];
  for (const line of sql.split('\n')) {
    const m = /^\s*(?:UNION ALL )?SELECT (?!c\.id)(.+)$/.exec(line);
    if (!m) continue;
    const vals = [...m[1].matchAll(/NULL|'((?:[^']|'')*)'|(-?\d+)/g)].map((t) => (t[0] === 'NULL' ? null : t[1] !== undefined ? t[1].replace(/''/g, "'") : Number(t[2])));
    const row = {};
    cols.forEach((c, i) => { row[c] = vals[i]; });
    rows.push(row);
  }
  return rows;
}
