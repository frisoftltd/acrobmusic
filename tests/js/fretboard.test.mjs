import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixtures } from './helpers.mjs';
import { spell } from '../../public/assets/js/theory/speller.js';
import { pcName, mod12 } from '../../public/assets/js/theory/pitch.js';
import { fretMidi, positions, inlay, pcPositions, allNotes } from '../../public/assets/js/fretboard/model.js';
import { Drill, DRILL_MAX_FRET } from '../../public/assets/js/fretboard/drill.js';
import { moveFocus } from '../../public/assets/js/fretboard/render.js';

const T = fixtures.tunings;

test('fret pitches in several tunings', () => {
  for (const [tuning, string, fret, midi, sharp, flat] of fixtures.fretNotes) {
    const m = fretMidi(T[tuning], string, fret);
    assert.equal(m, midi, `${tuning} string ${string} fret ${fret}`);
    assert.equal(pcName(mod12(m), false), sharp);
    assert.equal(pcName(mod12(m), true), flat);
  }
  assert.throws(() => fretMidi(T.standard, 7, 0));
});

test('every position of a chord or scale on the neck', () => {
  for (const g of fixtures.grids) {
    const cells = positions(T[g.tuning], g.maxFret, spell(g.root, g.formula));
    assert.deepEqual(cells.map((c) => `${c.string}/${c.fret} ${c.octaveName} ${c.token}`), g.cells, `${g.root} ${g.formula}`);
  }
});

test('notes-only view covers every fret', () => {
  const cells = allNotes(T.standard, 12, false);
  assert.equal(cells.length, 6 * 13);
  assert.equal(cells.find((c) => c.string === 6 && c.fret === 1).note, 'F');
  assert.equal(cells.find((c) => c.string === 4 && c.fret === 1).note, 'D#');
});

test('inlays: single at 3 5 7 9 15 17 19 21, double at 12 and 24', () => {
  const singles = []; const doubles = [];
  for (let f = 0; f <= 24; f++) { if (inlay(f) === 1) singles.push(f); if (inlay(f) === 2) doubles.push(f); }
  assert.deepEqual(singles, [3, 5, 7, 9, 15, 17, 19, 21]);
  assert.deepEqual(doubles, [12, 24]);
});

test('positions of one note from fret 0 to 12 in standard tuning', () => {
  assert.deepEqual(pcPositions(T.standard, 12, 9).sort(), ['1/5', '2/10', '3/2', '4/7', '5/0', '5/12', '6/5'].sort(), 'A');
  assert.equal(pcPositions(T.standard, 12, 4).length, 8, 'E: open and 12th fret on both E strings');
});

test('drill: rounds, taps, misses and accuracy', () => {
  const seq = [9 / 12 + 0.01, 0.9]; // pc 9 (A), then the sharp/flat coin (irrelevant for a natural)
  let i = 0;
  const d = new Drill(T.standard, () => seq[i++ % seq.length]);
  const r = d.next();
  assert.equal(r.pc, 9);
  assert.equal(r.name, 'A');
  assert.equal(r.targets.length, 7);
  assert.equal(d.accuracy(), null);
  assert.equal(d.tap(6, 6, fretMidi(T.standard, 6, 6)), 'miss');
  assert.equal(d.tap(6, 5, fretMidi(T.standard, 6, 5)), 'found');
  assert.equal(d.tap(6, 5, fretMidi(T.standard, 6, 5)), 'again');
  assert.equal(d.tap(6, 17, fretMidi(T.standard, 6, 17)), 'ignored', 'beyond fret 12');
  for (const k of ['5/0', '5/12', '4/7', '3/2', '2/10', '1/5']) {
    const [s, f] = k.split('/').map(Number);
    d.tap(s, f, fretMidi(T.standard, s, f));
  }
  assert.equal(r.done, true);
  assert.equal(d.rounds, 1);
  assert.equal(d.accuracy(), 88, '7 right of 8 taps');
  assert.equal(DRILL_MAX_FRET, 12);
});

test('drill: never the same note twice in a row; black keys named as sharp or flat', () => {
  const seq = [1 / 12 + 0.01, 0.2, 1 / 12 + 0.01, 3 / 12 + 0.01, 0.7];
  let i = 0;
  const d = new Drill(T.standard, () => seq[i++]);
  assert.equal(d.next().name, 'Db');
  const second = d.next();
  assert.equal(second.pc, 3, 'the repeated C#/Db draw is skipped');
  assert.equal(second.name, 'D#');
  assert.deepEqual(d.giveUp().length, second.targets.length);
});

test('arrow keys move the way they point', () => {
  assert.equal(moveFocus('ArrowRight', 6, 0, 6, 15, false, false), '6/1');
  assert.equal(moveFocus('ArrowRight', 6, 1, 6, 15, false, true), '6/0', 'left-handed: nut on the right');
  assert.equal(moveFocus('ArrowUp', 6, 3, 6, 15, false, false), '5/3', 'horizontal: high string on top');
  assert.equal(moveFocus('ArrowDown', 6, 3, 6, 15, true, false), '6/4', 'vertical: frets go down');
  assert.equal(moveFocus('ArrowRight', 6, 3, 6, 15, true, false), '5/3', 'vertical: low string on the left');
  assert.equal(moveFocus('ArrowLeft', 6, 3, 6, 15, false, false), '6/2');
  assert.equal(moveFocus('ArrowLeft', 6, 0, 6, 15, false, false), '6/0', 'stops at the nut');
  assert.equal(moveFocus('End', 2, 3, 6, 15, false, false), '2/15');
  assert.equal(moveFocus('a', 2, 3, 6, 15, false, false), null);
});
