// Theory engine against hand-checked answers. Run: npm test (or node --test tests/js/*.test.mjs)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixtures, seedFormulas } from './helpers.mjs';
import { parseInterval, intervalName, parseFormula, toneRole } from '../../public/assets/js/theory/interval.js';
import { ROOTS, parseNote, octaveName, frequency, display, spoken, pcName } from '../../public/assets/js/theory/pitch.js';
import { spell, enharmonicSuggestion, playbackRootMidi } from '../../public/assets/js/theory/speller.js';

test('interval semitones and names', () => {
  assert.equal(parseInterval('bb7').semitones, 9);
  assert.equal(parseInterval('#11').semitones, 18);
  assert.equal(parseInterval('b13').semitones, 20);
  assert.equal(parseInterval('#9').semitones, 15);
  assert.equal(intervalName(parseInterval('b5')), 'diminished 5th');
  assert.equal(intervalName(parseInterval('#4')), 'augmented 4th');
  assert.equal(intervalName(parseInterval('bb7')), 'diminished 7th');
  assert.equal(intervalName(parseInterval('b9')), 'minor 9th');
  assert.equal(intervalName(parseInterval('13')), 'major 13th');
  assert.equal(intervalName(parseInterval('1')), 'Root');
  for (const bad of ['', '0', '14', 'b', '###3', 'x3', '3b']) assert.throws(() => parseInterval(bad), bad);
});

test('tone roles follow the PHP rules', () => {
  const role = (f, t) => { const p = parseFormula(f); return toneRole(p.find((i) => i.token === t), p); };
  assert.equal(role('1 4 5', '4'), 'suspension');
  assert.equal(role('1 2 5', '2'), 'suspension');
  assert.equal(role('1 2 b3 4 5 6 b7', '2'), 'colour');
  assert.equal(role('1 3 5 6', '6'), 'sixth');
  assert.equal(role('1 3 5 9', '9'), 'extension');
  assert.equal(role('1 b2 #2 3 b5 b6 b7', '#2'), 'colour');
  assert.equal(role('1 b3 b5 bb7', 'bb7'), 'seventh');
});

test('the 17 root spellings', () => {
  assert.deepEqual(ROOTS, fixtures.roots);
  assert.equal(ROOTS.length, 17);
});

test('hand-checked spellings and enharmonic suggestions', () => {
  for (const [root, formula, notes, suggest] of fixtures.spelling) {
    assert.equal(spell(root, formula).map((t) => t.note).join(' '), notes, `${root} ${formula}`);
    assert.equal(enharmonicSuggestion(root, formula), suggest, `suggestion for ${root} ${formula}`);
  }
});

test('every seed formula spells in all 17 roots, with the right pitches and letters', () => {
  const formulas = seedFormulas();
  assert.equal(Object.keys(formulas).length, 61, '33 chords and 28 scales');
  for (const [code, formula] of Object.entries(formulas)) {
    const tokens = parseFormula(formula);
    for (const root of ROOTS) {
      const tones = spell(root, formula);
      const r = parseNote(root);
      tones.forEach((t, i) => {
        const n = parseNote(t.note);
        assert.equal(n.pc, (r.pc + tokens[i].semitones) % 12, `${root} ${code} ${t.token} pitch`);
        assert.equal(n.letter, (r.letter + tokens[i].letterOffset) % 7, `${root} ${code} ${t.token} letter`);
      });
    }
  }
});

test('octave names follow the letter', () => {
  for (const [midi, note, want] of fixtures.octaveNames) assert.equal(octaveName(midi, note), want);
  assert.throws(() => octaveName(61, 'C'));
});

test('frequencies (A4 = 440 Hz, equal temperament)', () => {
  for (const [midi, hz] of fixtures.frequencies) assert.ok(Math.abs(frequency(midi) - hz) < 0.001, `MIDI ${midi}`);
});

test('display and spoken names', () => {
  assert.equal(display('F##'), 'F♯♯');
  assert.equal(display('Bbb'), 'B♭♭');
  assert.equal(display('b3'), '♭3');
  assert.equal(display('m7b5'), 'm7♭5');
  assert.equal(display('B'), 'B');
  assert.equal(display('Bb3'), 'B♭3');
  assert.equal(display('Fbb'), 'F♭♭');
  assert.equal(display('Major blues'), 'Major blues');
  assert.equal(display('Blues scale'), 'Blues scale');
  assert.equal(display('Dorian b2 (mode 2 of Melodic minor)'), 'Dorian ♭2 (mode 2 of Melodic minor)');
  assert.equal(display('Altered diminished (Super Locrian bb7)'), 'Altered diminished (Super Locrian ♭♭7)');
  assert.equal(display('7(#9)'), '7(♯9)');
  assert.equal(spoken('F##'), 'F double sharp');
  assert.equal(spoken('Eb'), 'E flat');
  assert.equal(pcName(1, true), 'Db');
  assert.equal(pcName(1, false), 'C#');
});

test('playback root sits between C3 and B3', () => {
  assert.equal(playbackRootMidi('C'), 48);
  assert.equal(playbackRootMidi('E'), 52);
  assert.equal(playbackRootMidi('B'), 59);
  assert.equal(playbackRootMidi('Db'), 49);
});
