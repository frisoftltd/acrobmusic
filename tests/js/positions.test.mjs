// Step 5 theory: positions, voicings and harmony against hand-checked answers
// (tests/fixtures/theory/positions.json), plus every seeded voicing against its chord formula.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { ROOT, seedChordTypes, seedProgressions, seedVoicings, seedFormulas } from './helpers.mjs';
import { ROOTS } from '../../public/assets/js/theory/pitch.js';
import { spell } from '../../public/assets/js/theory/speller.js';
import { hasStandardSpacing, cagedWindows, positionsFor } from '../../public/assets/js/theory/positions.js';
import { parseVoicing, checkVoicing, rootFrets, placeVoicing, diagramWindow } from '../../public/assets/js/theory/voicing.js';
import { realize, diatonicChords, doubleCount, roman, chooseVoicings } from '../../public/assets/js/theory/harmony.js';

const fx = JSON.parse(readFileSync(join(ROOT, 'tests/fixtures/theory/positions.json'), 'utf8'));
const T = fx.tunings;
const types = seedChordTypes();
const typeList = Object.values(types);
const voicings = seedVoicings();
const findVoicing = (chord, code) => voicings.find((v) => v.chord === chord && v.code === code);

function cellString(cells) {
  const by = {};
  for (const c of cells) (by[c.string] ??= []).push(c.fret);
  return [6, 5, 4, 3, 2, 1].map((s) => `${s}:${(by[s] ?? []).sort((a, b) => a - b).join(',')}`).join(' ');
}

test('positions are offered only in tunings spaced like standard', () => {
  for (const [code, want] of fx.standardSpacing) assert.equal(hasStandardSpacing(T[code]), want, code);
  assert.deepEqual(positionsFor(T['drop-d'], 'A', '1 b3 4 5 b7', 'scale'), []);
});

test('CAGED windows', () => {
  for (const [root, want] of fx.cagedWindows) {
    assert.equal(cagedWindows(T.standard, root).map((w) => `${w.shape} ${w.from}-${w.to}`).join(', '), want, root);
  }
});

test('hand-checked positions', () => {
  for (const [tuning, root, formula, kind, id, label, cells] of fx.positions) {
    const p = positionsFor(T[tuning], root, formula, kind).find((x) => x.id === id);
    assert.ok(p, `${root} ${formula} ${id}`);
    assert.equal(p.label, label);
    assert.equal(cellString(p.cells), cells, `${tuning} ${root} ${formula} ${id}`);
  }
  for (const [root, formula, kind, ids] of fx.positionIds) {
    assert.equal(positionsFor(T.standard, root, formula, kind).map((p) => p.id).join(' '), ids, `${root} ${formula}`);
  }
});

test('every position of every seeded chord and scale, in all 17 roots, is complete and in order', () => {
  for (const [id, formula] of Object.entries(seedFormulas())) {
    const kind = id.startsWith('scale:') ? 'scale' : 'chord';
    for (const root of ROOTS) {
      const pcs = new Set(spell(root, formula).map((t) => t.pc));
      const ps = positionsFor(T.standard, root, formula, kind);
      assert.equal(ps.filter((p) => p.system === 'caged').length, 5, `${root} ${id}`);
      for (const p of ps) {
        const where = `${root} ${id} ${p.id}`;
        const cellPcs = new Set(p.cells.map((c) => ((c.midi % 12) + 12) % 12));
        assert.deepEqual([...cellPcs].sort(), [...pcs].sort(), `${where}: every note of the shape, and only those`);
        assert.ok(p.cells.every((c) => c.fret >= p.from && c.fret <= p.to && c.fret >= 0), `${where}: inside its frets`);
        if (p.system === 'caged') continue;
        assert.equal(p.from, Math.min(...p.cells.map((c) => c.fret)), where);
        assert.equal(p.to, Math.max(...p.cells.map((c) => c.fret)), where);
        // A box or 3-notes-per-string pattern climbs through the scale without skipping or repeating a note.
        const midis = p.cells.map((c) => c.midi).sort((a, b) => a - b);
        for (let i = 1; i < midis.length; i++) {
          assert.ok(midis[i] > midis[i - 1], `${where}: repeats a note`);
          for (let m = midis[i - 1] + 1; m < midis[i]; m++) assert.ok(!pcs.has(m % 12), `${where}: skips a scale note`);
        }
        // one string at a time: higher strings never go lower in pitch
        for (const c of p.cells) for (const d of p.cells) if (c.string > d.string) assert.ok(c.midi < d.midi, `${where}: strings overlap`);
      }
    }
  }
});

test('every seeded voicing matches its chord formula and has a playable fingering', () => {
  assert.ok(voicings.length >= 100);
  const covered = new Set();
  for (const v of voicings) {
    const t = types[v.chord];
    assert.ok(t, `unknown chord ${v.chord}`);
    covered.add(v.chord);
    assert.deepEqual(checkVoicing(parseVoicing(v), t.formula, t.essential, T.standard), [], `${v.chord} ${v.code}`);
    // and it can be placed for every root, spelled without error
    for (const root of ROOTS) {
      const pv = parseVoicing(v);
      for (const r of rootFrets(pv, root, T.standard, 15)) placeVoicing(pv, root, t.formula, T.standard, r);
    }
  }
  assert.equal(covered.size, Object.keys(types).length, 'every chord type has at least one voicing');
});

test('every movable voicing fits somewhere on a 15-fret neck in every root', () => {
  for (const v of voicings.filter((x) => x.is_movable === 1)) {
    for (const root of ROOTS) assert.ok(rootFrets(parseVoicing(v), root, T.standard, 15).length > 0, `${v.chord} ${v.code} ${root}`);
  }
});

test('hand-checked voicing placements, notes and root frets', () => {
  for (const [chord, code, root, want] of fx.voicingPlacements) {
    const v = parseVoicing(findVoicing(chord, code));
    const r = rootFrets(v, root, T.standard, 15)[0];
    const placed = placeVoicing(v, root, types[chord].formula, T.standard, r);
    assert.equal(placed.strings.map((s) => (s === null ? 'x' : s.fret)).join(' '), want, `${root} ${chord} ${code}`);
  }
  for (const [chord, code, root, want] of fx.voicingNotes) {
    const v = parseVoicing(findVoicing(chord, code));
    const placed = placeVoicing(v, root, types[chord].formula, T.standard, rootFrets(v, root, T.standard, 15)[0]);
    assert.equal(placed.strings.map((s) => (s === null ? 'x' : s.octaveName)).join(' '), want);
  }
  for (const [chord, code, root, maxFret, want] of fx.rootFrets) {
    assert.deepEqual(rootFrets(parseVoicing(findVoicing(chord, code)), root, T.standard, maxFret), want, `${root} ${chord} ${code}`);
  }
});

test('the checker rejects wrong voicings', () => {
  for (const [why, , formula, essential, row, message] of fx.badVoicings) {
    const errors = checkVoicing(parseVoicing(row), formula, essential, T.standard);
    assert.ok(errors.some((e) => e.includes(message)), `${why}: ${errors.join('; ')}`);
  }
});

test('diagram window: open shapes start at the nut, high shapes at their lowest fret', () => {
  const at = (chord, code, root) => {
    const v = parseVoicing(findVoicing(chord, code));
    return diagramWindow(placeVoicing(v, root, types[chord].formula, T.standard, rootFrets(v, root, T.standard, 15)[0]));
  };
  assert.deepEqual(at('maj', 'open-C', 'C'), { base: 1, rows: 4 });
  assert.deepEqual(at('maj', 'caged-e', 'F'), { base: 1, rows: 4 });
  assert.deepEqual(at('m7', 'drop2-root4', 'C'), { base: 10, rows: 4 });
  assert.deepEqual(at('maj', 'caged-c', 'D'), { base: 2, rows: 4 });
});

test('diatonic chords of major, natural, harmonic and melodic minor', () => {
  for (const [key, formula, size, symbols, romans] of fx.diatonic) {
    const chords = diatonicChords(key, formula, size, typeList);
    assert.equal(chords.map((c) => c.symbol).join(' '), symbols, `${key} ${formula} ${size}`);
    assert.equal(chords.map((c) => c.roman).join(' '), romans, `${key} ${formula} ${size}`);
  }
});

test('progressions spelled in a key', () => {
  const progs = new Map(seedProgressions().map((p) => [p.code, p]));
  assert.equal(progs.size, 15);
  for (const [code, key, symbols, romans] of fx.progressions) {
    const chords = realize(key, progs.get(code).steps, types);
    assert.equal(chords.map((c) => c.symbol).join(' '), symbols, `${code} in ${key}`);
    assert.equal(chords.map((c) => c.roman).join(' '), romans, `${code} in ${key}`);
  }
  for (const [code, key, notes, doubles] of fx.progressionNotes) {
    const chords = realize(key, progs.get(code).steps, types);
    assert.equal(chords.map((c) => c.notes.join(' ')).join(' | '), notes);
    assert.equal(doubleCount(key, progs.get(code).steps, types), doubles);
  }
  // Every curated progression spells in every key without a triple accidental (some need doubles).
  for (const p of progs.values()) for (const key of ROOTS) assert.ok(doubleCount(key, p.steps, types) < Infinity, `${p.code} in ${key}`);
  assert.equal(roman('b7', '1 3 5'), '♭VII');
});

test('voice leading picks the closest shapes', () => {
  const c = (centre, difficulty = 0) => ({ centre, difficulty });
  assert.deepEqual(chooseVoicings([[c(1), c(8)], [c(3), c(10)], [c(9), c(2)]], 1), [0, 0, 1]);
  assert.deepEqual(chooseVoicings([[c(1), c(8)], [c(3), c(10)], [c(9), c(2)]], 9), [1, 1, 0]);
  assert.deepEqual(chooseVoicings([], 5), []);
});
