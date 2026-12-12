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
