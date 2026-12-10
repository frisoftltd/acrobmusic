-- Guitar Mastery: verified theory reference data
-- Load after schema.sql. Every formula here is checked by tests/check_seed.mjs
-- (mode rotations, semitone sets, chord-scale compatibility).
--
-- Interval tokens: degree 1-13 with optional b, bb, # or ##.
-- Semitones: 1=0 2=2 3=4 4=5 5=7 6=9 7=11; 9, 11, 13 = 2, 4 and 6 plus an octave.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Tunings (MIDI numbers, low string to high; E2 = 40)
-- ---------------------------------------------------------------------------
INSERT INTO tunings (id, code, name, strings, is_standard) VALUES
 (1, 'standard',       'Standard (E A D G B E)',          '40 45 50 55 59 64', 1),
 (2, 'half-step-down', 'Half step down (Eb Ab Db Gb Bb Eb)', '39 44 49 54 58 63', 0),
 (3, 'drop-d',         'Drop D (D A D G B E)',            '38 45 50 55 59 64', 0),
 (4, 'dadgad',         'DADGAD (D A D G A D)',            '38 45 50 55 57 62', 0),
 (5, 'open-g',         'Open G (D G D G B D)',            '38 43 50 55 59 62', 0);

-- ---------------------------------------------------------------------------
-- Chord types
-- ---------------------------------------------------------------------------
INSERT INTO chord_types (id, code, name, symbol, family, formula, essential_tones, notes, sort_order) VALUES
 ( 1, 'maj',    'Major triad',              '',        'triad',     '1 3 5',            '1 3 5',     NULL, 10),
 ( 2, 'min',    'Minor triad',              'm',       'triad',     '1 b3 5',           '1 b3 5',    NULL, 20),
 ( 3, 'dim',    'Diminished triad',         'dim',     'triad',     '1 b3 b5',          '1 b3 b5',   'vii chord of a major key.', 30),
 ( 4, 'aug',    'Augmented triad',          'aug',     'triad',     '1 3 #5',           '1 3 #5',    'Symmetric: any note can be heard as the root.', 40),
 ( 5, 'sus2',   'Suspended 2',              'sus2',    'suspended', '1 2 5',            '1 2 5',     'No third, so neither major nor minor.', 50),
 ( 6, 'sus4',   'Suspended 4',              'sus4',    'suspended', '1 4 5',            '1 4 5',     'The 4 traditionally resolves down to the 3.', 60),
 ( 7, 'add9',   'Add 9',                    'add9',    'added',     '1 3 5 9',          '1 3 9',     'A triad plus the 9th, with no 7th.', 70),
 ( 8, 'madd9',  'Minor add 9',              'm(add9)', 'added',     '1 b3 5 9',         '1 b3 9',    NULL, 80),
 ( 9, '6',      'Major 6',                  '6',       'sixth',     '1 3 5 6',          '1 3 6',     'Shares its notes with the relative m7 (C6 = Am7/C).', 90),
 (10, 'm6',     'Minor 6',                  'm6',      'sixth',     '1 b3 5 6',         '1 b3 6',    'Minor tonic colour from the Dorian and melodic minor scales.', 100),
 (11, 'maj7',   'Major 7',                  'maj7',    'seventh',   '1 3 5 7',          '3 7',       'I and IV chords of a major key.', 110),
 (12, 'm7',     'Minor 7',                  'm7',      'seventh',   '1 b3 5 b7',        'b3 b7',     'ii, iii and vi chords of a major key.', 120),
 (13, '7',      'Dominant 7',               '7',       'seventh',   '1 3 5 b7',         '3 b7',      'V chord; the 3 to b7 tritone wants to resolve.', 130),
 (14, 'mMaj7',  'Minor major 7',            'm(maj7)', 'seventh',   '1 b3 5 7',         'b3 7',      'i chord of melodic or harmonic minor.', 140),
 (15, 'm7b5',   'Half-diminished 7',        'm7b5',    'seventh',   '1 b3 b5 b7',       'b3 b5 b7',  'vii of a major key; ii of a minor key.', 150),
 (16, 'dim7',   'Diminished 7',             'dim7',    'seventh',   '1 b3 b5 bb7',      'b3 b5 bb7', 'Symmetric in minor thirds; vii of harmonic minor.', 160),
 (17, '7sus4',  'Dominant 7 sus 4',         '7sus4',   'suspended', '1 4 5 b7',         '4 b7',      NULL, 170),
 (18, '7#5',    'Augmented 7',              '7(#5)',   'altered',   '1 3 #5 b7',        '3 #5 b7',   'Also written aug7 or 7+.', 180),
 (19, 'maj7#5', 'Major 7 sharp 5',          'maj7(#5)','seventh',   '1 3 #5 7',         '3 #5 7',    'III chord of melodic minor.', 190),
 (20, 'maj9',   'Major 9',                  'maj9',    'extended',  '1 3 5 7 9',        '3 7 9',     'The 5 is usually left out on guitar.', 200),
 (21, 'm9',     'Minor 9',                  'm9',      'extended',  '1 b3 5 b7 9',      'b3 b7 9',   NULL, 210),
 (22, '9',      'Dominant 9',               '9',       'extended',  '1 3 5 b7 9',       '3 b7 9',    NULL, 220),
 (23, 'maj11',  'Major 11',                 'maj11',   'extended',  '1 3 5 7 9 11',     '3 7 11',    'The natural 11 clashes with the 3 (a minor 9th apart); players usually use maj7(#11) instead.', 230),
 (24, 'maj7#11','Major 7 sharp 11',         'maj7(#11)','extended', '1 3 5 7 #11',      '3 7 #11',   'The Lydian sound.', 240),
 (25, 'm11',    'Minor 11',                 'm11',     'extended',  '1 b3 5 b7 9 11',   'b3 b7 11',  NULL, 250),
 (26, '11',     'Dominant 11',              '11',      'extended',  '1 3 5 b7 9 11',    'b7 11',     'Usually played without the 3, which makes it a 9sus4.', 260),
 (27, 'maj13',  'Major 13',                 'maj13',   'extended',  '1 3 5 7 9 13',     '3 7 13',    'The 11 is left out because it clashes with the 3.', 270),
 (28, '13',     'Dominant 13',              '13',      'extended',  '1 3 5 b7 9 13',    '3 b7 13',   'The 11 is left out because it clashes with the 3.', 280),
 (29, '7b9',    'Dominant 7 flat 9',        '7(b9)',   'altered',   '1 3 5 b7 b9',      '3 b7 b9',   'V7 of a minor key.', 290),
 (30, '7#9',    'Dominant 7 sharp 9',       '7(#9)',   'altered',   '1 3 5 b7 #9',      '3 b7 #9',   NULL, 300),
 (31, '7b5',    'Dominant 7 flat 5',        '7(b5)',   'altered',   '1 3 b5 b7',        '3 b5 b7',   NULL, 310),
 (32, '7#11',   'Dominant 7 sharp 11',      '7(#11)',  'extended',  '1 3 5 b7 #11',     '3 b7 #11',  'The Lydian dominant sound.', 320),
 (33, '7alt',   'Altered dominant',         '7alt',    'altered',   '1 3 b7 b9 #9 #11 b13', '3 b7',  'Voicings use the 3, b7 and at least one of b9, #9, #11, b13. From the altered scale.', 330);

-- ---------------------------------------------------------------------------
-- Scales and modes
-- ---------------------------------------------------------------------------
INSERT INTO scale_types (id, code, name, family, formula, parent_scale_id, mode_degree, is_mode, notes, sort_order) VALUES
 ( 1, 'major',            'Major (Ionian)',                 'major',          '1 2 3 4 5 6 7',    NULL, 1, 1, NULL, 10),
 ( 2, 'dorian',           'Dorian',                         'major',          '1 2 b3 4 5 6 b7',  1, 2, 1, 'Minor with a natural 6.', 20),
 ( 3, 'phrygian',         'Phrygian',                       'major',          '1 b2 b3 4 5 b6 b7', 1, 3, 1, 'Minor with a b2.', 30),
 ( 4, 'lydian',           'Lydian',                         'major',          '1 2 3 #4 5 6 7',   1, 4, 1, 'Major with a #4.', 40),
 ( 5, 'mixolydian',       'Mixolydian',                     'major',          '1 2 3 4 5 6 b7',   1, 5, 1, 'Major with a b7.', 50),
 ( 6, 'aeolian',          'Natural minor (Aeolian)',        'major',          '1 2 b3 4 5 b6 b7', 1, 6, 1, NULL, 60),
 ( 7, 'locrian',          'Locrian',                        'major',          '1 b2 b3 4 b5 b6 b7', 1, 7, 1, NULL, 70),
 ( 8, 'melodic_minor',    'Melodic minor',                  'melodic_minor',  '1 2 b3 4 5 6 7',   NULL, 1, 1, 'The ascending form, used in both directions in jazz.', 80),
 ( 9, 'dorian_b2',        'Dorian b2',                      'melodic_minor',  '1 b2 b3 4 5 6 b7', 8, 2, 1, NULL, 90),
 (10, 'lydian_augmented', 'Lydian augmented',               'melodic_minor',  '1 2 3 #4 #5 6 7',  8, 3, 1, NULL, 100),
 (11, 'lydian_dominant',  'Lydian dominant',                'melodic_minor',  '1 2 3 #4 5 6 b7',  8, 4, 1, NULL, 110),
 (12, 'mixolydian_b6',    'Mixolydian b6',                  'melodic_minor',  '1 2 3 4 5 b6 b7',  8, 5, 1, NULL, 120),
 (13, 'locrian_sharp2',   'Locrian #2',                     'melodic_minor',  '1 2 b3 4 b5 b6 b7', 8, 6, 1, NULL, 130),
 (14, 'altered',          'Altered (Super Locrian)',        'melodic_minor',  '1 b2 #2 3 b5 b6 b7', 8, 7, 1, 'Contains every altered tension: b9, #9, #11, b13.', 140),
 (15, 'harmonic_minor',   'Harmonic minor',                 'harmonic_minor', '1 2 b3 4 5 b6 7',  NULL, 1, 1, NULL, 150),
 (16, 'locrian_sharp6',   'Locrian #6',                     'harmonic_minor', '1 b2 b3 4 b5 6 b7', 15, 2, 1, NULL, 160),
 (17, 'ionian_sharp5',    'Ionian #5',                      'harmonic_minor', '1 2 3 4 #5 6 7',   15, 3, 1, NULL, 170),
 (18, 'dorian_sharp4',    'Dorian #4',                      'harmonic_minor', '1 2 b3 #4 5 6 b7', 15, 4, 1, NULL, 180),
 (19, 'phrygian_dominant','Phrygian dominant',              'harmonic_minor', '1 b2 3 4 5 b6 b7', 15, 5, 1, 'V7 of a minor key; common in Latin and flamenco.', 190),
 (20, 'lydian_sharp2',    'Lydian #2',                      'harmonic_minor', '1 #2 3 #4 5 6 7',  15, 6, 1, NULL, 200),
 (21, 'altered_bb7',      'Altered diminished (Super Locrian bb7)', 'harmonic_minor', '1 b2 b3 b4 b5 b6 bb7', 15, 7, 1, 'Fits the vii dim7 chord of harmonic minor.', 210),
 (22, 'major_pentatonic', 'Major pentatonic',               'pentatonic',     '1 2 3 5 6',        NULL, NULL, 0, NULL, 220),
 (23, 'minor_pentatonic', 'Minor pentatonic',               'pentatonic',     '1 b3 4 5 b7',      NULL, NULL, 0, 'Same notes as the major pentatonic a minor third up.', 230),
 (24, 'minor_blues',      'Blues scale',                    'blues',          '1 b3 4 b5 5 b7',   NULL, NULL, 0, 'Minor pentatonic plus the b5.', 240),
 (25, 'major_blues',      'Major blues',                    'blues',          '1 2 b3 3 5 6',     NULL, NULL, 0, 'Major pentatonic plus the b3.', 250),
 (26, 'whole_tone',       'Whole tone',                     'symmetric',      '1 2 3 #4 #5 b7',   NULL, NULL, 0, 'Six notes, all a whole step apart.', 260),
 (27, 'dim_half_whole',   'Diminished (half-whole)',        'symmetric',      '1 b2 #2 3 #4 5 6 b7', NULL, NULL, 0, 'Dominant diminished: fits 7(b9) chords.', 270),
 (28, 'dim_whole_half',   'Diminished (whole-half)',        'symmetric',      '1 2 b3 4 b5 b6 6 7', NULL, NULL, 0, 'Fits dim7 chords.', 280);

-- ---------------------------------------------------------------------------
-- Chord-scale options (by code, so ids above can change safely)
-- ---------------------------------------------------------------------------
INSERT INTO chord_scale_options (chord_type_id, scale_type_id, preference, context)
SELECT c.id, s.id, v.rank_no, v.context
FROM (
  SELECT 'maj' AS chord, 'major' AS scale, 1 AS rank_no, 'I chord in a major key' AS context
  UNION ALL SELECT 'maj','major_pentatonic',2,'Safe, open sound with no avoid notes'
  UNION ALL SELECT 'maj','lydian',3,'IV chord of a major key'
  UNION ALL SELECT 'min','aeolian',1,'i chord of a natural minor key, or vi of a major key'
  UNION ALL SELECT 'min','dorian',2,'Minor chord in a vamp, or ii of a major key'
  UNION ALL SELECT 'min','minor_pentatonic',3,'Works in any minor context'
  UNION ALL SELECT 'dim','locrian',1,'vii chord of a major key'
  UNION ALL SELECT 'aug','whole_tone',1,'Static augmented colour'
  UNION ALL SELECT 'aug','lydian_augmented',2,'III chord of melodic minor'
  UNION ALL SELECT 'sus2','major_pentatonic',1,'Contains 1, 2 and 5 without the third'
  UNION ALL SELECT 'sus4','mixolydian',1,'Sus chord on the V, or a static sus vamp'
  UNION ALL SELECT 'add9','major',1,'Major chord with added colour'
  UNION ALL SELECT 'add9','major_pentatonic',2,'Contains the 9 and avoids the 4'
  UNION ALL SELECT 'madd9','aeolian',1,'Minor tonic'
  UNION ALL SELECT 'madd9','dorian',2,'Minor vamp'
  UNION ALL SELECT '6','major',1,'Major tonic'
  UNION ALL SELECT '6','major_pentatonic',2,'Contains every chord tone of the 6 chord'
  UNION ALL SELECT 'm6','dorian',1,'Minor chord with a natural 6, often in Latin and jazz vamps'
  UNION ALL SELECT 'm6','melodic_minor',2,'i chord of a minor key in jazz'
  UNION ALL SELECT 'maj7','major',1,'I chord of a major key'
  UNION ALL SELECT 'maj7','lydian',2,'IV chord of a major key; the #4 avoids the clash with the 3'
  UNION ALL SELECT 'm7','dorian',1,'ii chord of a major key; minor vamps in Latin, funk and fusion'
  UNION ALL SELECT 'm7','aeolian',2,'vi chord of a major key, or i of a natural minor key'
  UNION ALL SELECT 'm7','phrygian',3,'iii chord of a major key'
  UNION ALL SELECT 'm7','minor_pentatonic',4,'Fits all three cases above; no avoid notes'
  UNION ALL SELECT '7','mixolydian',1,'V7 resolving to a major chord, or a static dominant'
  UNION ALL SELECT '7','minor_blues',2,'Blues: the b3 rubs against the chord''s 3 on purpose'
  UNION ALL SELECT '7','lydian_dominant',3,'Dominant that does not resolve down a fifth (IV7 in blues, bVII7, tritone subs)'
  UNION ALL SELECT '7','altered',4,'V7 resolving to a minor chord, or for maximum tension'
  UNION ALL SELECT '7','dim_half_whole',5,'V7 with b9, #9 and natural 13'
  UNION ALL SELECT 'mMaj7','melodic_minor',1,'i chord of a minor key in jazz'
  UNION ALL SELECT 'mMaj7','harmonic_minor',2,'i chord of a minor key with a classical or Latin flavour'
  UNION ALL SELECT 'm7b5','locrian',1,'ii chord of a minor key; vii of a major key'
  UNION ALL SELECT 'm7b5','locrian_sharp2',2,'Same chord with a natural 9; smoother over a minor ii-V'
  UNION ALL SELECT 'dim7','dim_whole_half',1,'Passing diminished chord'
  UNION ALL SELECT 'dim7','altered_bb7',2,'vii dim7 chord of harmonic minor'
  UNION ALL SELECT '7sus4','mixolydian',1,'Sus dominant before resolving, or a static modal vamp'
  UNION ALL SELECT '7#5','whole_tone',1,'Augmented dominant'
  UNION ALL SELECT '7#5','altered',2,'Augmented dominant resolving to a minor chord'
  UNION ALL SELECT 'maj7#5','lydian_augmented',1,'III chord of melodic minor'
  UNION ALL SELECT 'maj7#5','ionian_sharp5',2,'III chord of harmonic minor'
  UNION ALL SELECT 'maj9','major',1,'I chord'
  UNION ALL SELECT 'maj9','lydian',2,'IV chord'
  UNION ALL SELECT 'm9','dorian',1,'ii chord or minor vamp'
  UNION ALL SELECT 'm9','aeolian',2,'vi or minor tonic'
  UNION ALL SELECT '9','mixolydian',1,'Dominant'
  UNION ALL SELECT '9','lydian_dominant',2,'Non-resolving dominant'
  UNION ALL SELECT 'maj11','major',1,'Contains the natural 11; treat it as a passing colour'
  UNION ALL SELECT 'maj7#11','lydian',1,'The scale the chord is built from'
  UNION ALL SELECT 'm11','dorian',1,'ii chord or minor vamp'
  UNION ALL SELECT 'm11','aeolian',2,'vi or minor tonic'
  UNION ALL SELECT '11','mixolydian',1,'Sus dominant sound'
  UNION ALL SELECT 'maj13','major',1,'I chord'
  UNION ALL SELECT 'maj13','lydian',2,'IV chord'
  UNION ALL SELECT '13','mixolydian',1,'Dominant'
  UNION ALL SELECT '13','lydian_dominant',2,'Non-resolving dominant'
  UNION ALL SELECT '7b9','dim_half_whole',1,'V7 resolving to a major chord, natural 13'
  UNION ALL SELECT '7b9','phrygian_dominant',2,'V7 resolving to a minor chord (b13)'
  UNION ALL SELECT '7#9','altered',1,'Altered dominant, often resolving to minor'
  UNION ALL SELECT '7#9','dim_half_whole',2,'With natural 5 and 13'
  UNION ALL SELECT '7b5','whole_tone',1,'b5 and #5 colours together'
  UNION ALL SELECT '7b5','lydian_dominant',2,'Reads the b5 as #11 with a natural 5 available'
  UNION ALL SELECT '7#11','lydian_dominant',1,'The scale the chord is built from'
  UNION ALL SELECT '7alt','altered',1,'The scale the chord is built from'
) v
JOIN chord_types c ON c.code = v.chord
JOIN scale_types s ON s.code = v.scale;

-- ---------------------------------------------------------------------------
-- Curated progressions (key-independent; deg is relative to the major scale of the tonic)
-- ---------------------------------------------------------------------------
INSERT INTO progressions (code, name, tonality, style, steps, notes) VALUES
 ('major-ii-v-i', 'Major ii-V-I', 'major', 'jazz',
  '[{"deg":"2","q":"m7","beats":4},{"deg":"5","q":"7","beats":4},{"deg":"1","q":"maj7","beats":8}]',
  'Roots fall by fifths. The 7th of each chord moves down a step to the 3rd of the next (guide tones).'),
 ('minor-ii-v-i', 'Minor ii-V-i', 'minor', 'jazz',
  '[{"deg":"2","q":"m7b5","beats":4},{"deg":"5","q":"7b9","beats":4},{"deg":"1","q":"m6","beats":8}]',
  'Built from harmonic minor: the raised 7th makes V a dominant, and its b9 is the key''s b6.'),
 ('i-vi-ii-v', 'I-vi-ii-V turnaround', 'major', 'jazz',
  '[{"deg":"1","q":"maj7","beats":4},{"deg":"6","q":"m7","beats":4},{"deg":"2","q":"m7","beats":4},{"deg":"5","q":"7","beats":4}]',
  'A cycle back to I; vi shares three notes with I.'),
 ('iii-vi-ii-v', 'iii-VI7-ii-V turnaround', 'major', 'jazz',
  '[{"deg":"3","q":"m7","beats":4},{"deg":"6","q":"7","beats":4},{"deg":"2","q":"m7","beats":4},{"deg":"5","q":"7","beats":4}]',
  'VI7 is the secondary dominant of ii (V7/ii); its 3rd is the raised 1.'),
 ('ii-subv-i', 'ii-bII7-I (tritone substitution)', 'major', 'jazz',
  '[{"deg":"2","q":"m7","beats":4},{"deg":"b2","q":"7","beats":4},{"deg":"1","q":"maj7","beats":8}]',
  'bII7 shares its 3rd and b7 (the tritone) with V7, so it resolves the same way with a chromatic bass.'),
 ('i-iv-v', 'I-IV-V', 'major', 'general',
  '[{"deg":"1","q":"maj","beats":4},{"deg":"4","q":"maj","beats":4},{"deg":"5","q":"maj","beats":4},{"deg":"1","q":"maj","beats":4}]',
  'The three primary major chords; together they contain every note of the major scale.'),
 ('pop-i-v-vi-iv', 'I-V-vi-IV', 'major', 'pop_fusion',
  '[{"deg":"1","q":"maj","beats":4},{"deg":"5","q":"maj","beats":4},{"deg":"6","q":"min","beats":4},{"deg":"4","q":"maj","beats":4}]',
  'The most common modern pop loop.'),
 ('blues-12-bar', '12-bar blues', 'blues', 'blues_rock',
  '[{"deg":"1","q":"7","beats":16},{"deg":"4","q":"7","beats":8},{"deg":"1","q":"7","beats":8},{"deg":"5","q":"7","beats":4},{"deg":"4","q":"7","beats":4},{"deg":"1","q":"7","beats":4},{"deg":"5","q":"7","beats":4}]',
  'All three chords are dominant 7ths, so none of them is diatonic: that tension is the blues sound.'),
 ('blues-minor', 'Minor blues', 'minor', 'blues_rock',
  '[{"deg":"1","q":"m7","beats":16},{"deg":"4","q":"m7","beats":8},{"deg":"1","q":"m7","beats":8},{"deg":"b6","q":"7","beats":4},{"deg":"5","q":"7","beats":4},{"deg":"1","q":"m7","beats":4},{"deg":"5","q":"7","beats":4}]',
  'bVI7 slides down a half step to V7.'),
 ('latin-montuno-i-iv-v-iv', 'Montuno I-IV-V-IV', 'major', 'latin',
  '[{"deg":"1","q":"maj","beats":2},{"deg":"4","q":"maj","beats":2},{"deg":"5","q":"maj","beats":2},{"deg":"4","q":"maj","beats":2}]',
  'Two-bar cycle common in salsa and son montunos.'),
 ('andalusian', 'Andalusian cadence i-bVII-bVI-V', 'minor', 'latin',
  '[{"deg":"1","q":"min","beats":4},{"deg":"b7","q":"maj","beats":4},{"deg":"b6","q":"maj","beats":4},{"deg":"5","q":"maj","beats":4}]',
  'Descending bass 1-b7-b6-5; the major V comes from harmonic minor (Phrygian dominant over it).'),
 ('dorian-vamp', 'Dorian vamp i7-IV9', 'modal', 'latin',
  '[{"deg":"1","q":"m7","beats":4},{"deg":"4","q":"9","beats":4}]',
  'The major IV chord contains the natural 6 of the key, the note that makes Dorian.'),
 ('mixolydian-vamp', 'Mixolydian I-bVII-IV-I', 'modal', 'blues_rock',
  '[{"deg":"1","q":"maj","beats":4},{"deg":"b7","q":"maj","beats":4},{"deg":"4","q":"maj","beats":4},{"deg":"1","q":"maj","beats":4}]',
  'bVII comes from the b7 of Mixolydian.'),
 ('rnb-iv-iii-vi', 'IVmaj7-III7-vi7-v7-I7', 'major', 'rnb_soul',
  '[{"deg":"4","q":"maj7","beats":4},{"deg":"3","q":"7","beats":4},{"deg":"6","q":"m7","beats":4},{"deg":"5","q":"m7","beats":2},{"deg":"1","q":"7","beats":2}]',
  'III7 is V7/vi; v7-I7 is a ii-V into IV, so the loop restarts.'),
 ('rnb-ii9-v13-imaj9', 'ii9-V13-Imaj9', 'major', 'rnb_soul',
  '[{"deg":"2","q":"m9","beats":4},{"deg":"5","q":"13","beats":4},{"deg":"1","q":"maj9","beats":8}]',
  'A ii-V-I with extensions: the 9 of ii becomes the 13 of V as a common tone.');

-- ---------------------------------------------------------------------------
-- Pillars
-- ---------------------------------------------------------------------------
INSERT INTO pillars (id, code, name, priority, sort_order) VALUES
 (1, 'harmony',      'Advanced chords and harmony',       2, 1),
 (2, 'soloing',      'Melodic soloing and improvisation', 1, 2),
 (3, 'scales_modes', 'Scales, modes and arpeggios',       3, 3),
 (4, 'fretboard',    'Fretboard mastery',                 4, 4),
 (5, 'styles',       'Musical styles',                    6, 5),
 (6, 'ear',          'Ear training and expression',       5, 6);

-- ---------------------------------------------------------------------------
-- Skills
-- ---------------------------------------------------------------------------

-- One chord skill per chord type
INSERT INTO skills (pillar_id, kind, code, name, chord_type_id, sort_order)
SELECT 1, 'chord', CONCAT('chord-', code), CONCAT(name, ' chords'), id, sort_order FROM chord_types;

-- Arpeggios from the brief
INSERT INTO skills (pillar_id, kind, code, name, chord_type_id, sort_order)
SELECT 3, 'arpeggio', CONCAT('arp-', code), CONCAT(name, ' arpeggio'), id, 500 + sort_order
FROM chord_types WHERE code IN ('maj','min','dim','aug','maj7','m7','7','m7b5','dim7');

-- Parent and non-modal scales count as scales; the other modes as modes
INSERT INTO skills (pillar_id, kind, code, name, scale_type_id, sort_order)
SELECT 3, IF(code IN ('major','aeolian') OR is_mode = 0 OR mode_degree = 1, 'scale', 'mode'),
       CONCAT('scale-', code), name, id, sort_order
FROM scale_types;

-- One skill per curated progression
INSERT INTO skills (pillar_id, kind, code, name, progression_id, sort_order)
SELECT 1, 'progression', CONCAT('prog-', code), name, id, 900 + id FROM progressions WHERE source = 'curated';

INSERT INTO skills (pillar_id, kind, code, name, sort_order) VALUES
 -- Soloing concepts
 (2, 'improvisation', 'solo-phrasing',            'Melodic phrasing', 10),
 (2, 'improvisation', 'solo-call-response',       'Call and response', 20),
 (2, 'improvisation', 'solo-motif',               'Motif development', 30),
 (2, 'improvisation', 'solo-repetition-variation','Repetition and variation', 40),
 (2, 'improvisation', 'solo-chord-tones',         'Chord-tone targeting', 50),
 (2, 'improvisation', 'solo-connecting-changes',  'Connecting notes between chords', 60),
 (2, 'improvisation', 'solo-chromatic-approach',  'Chromatic approach notes', 70),
 (2, 'improvisation', 'solo-enclosures',          'Enclosures', 80),
 (2, 'improvisation', 'solo-passing-tones',       'Passing tones', 90),
 (2, 'improvisation', 'solo-tension-resolution',  'Melodic tension and resolution', 100),
 (2, 'improvisation', 'solo-rhythm',              'Rhythmic variation', 110),
 (2, 'improvisation', 'solo-space-dynamics',      'Silence and dynamics', 120),
 -- Improvisation challenge levels
 (2, 'improvisation', 'impro-level-1', 'Level 1: improvise with three notes', 201),
 (2, 'improvisation', 'impro-level-2', 'Level 2: pentatonic melodies', 202),
 (2, 'improvisation', 'impro-level-3', 'Level 3: melodies that follow chord changes', 203),
 (2, 'improvisation', 'impro-level-4', 'Level 4: target chord tones on changes', 204),
 (2, 'improvisation', 'impro-level-5', 'Level 5: arpeggios and modes in solos', 205),
 (2, 'improvisation', 'impro-level-6', 'Level 6: complete musical solos', 206),
 -- Lead technique
 (2, 'technique', 'tech-bends',        'Bends', 310),
 (2, 'technique', 'tech-vibrato',      'Vibrato', 320),
 (2, 'technique', 'tech-slides',       'Slides', 330),
 (2, 'technique', 'tech-legato',       'Hammer-ons and pull-offs', 340),
 (2, 'technique', 'tech-double-stops', 'Double stops', 350),
 (2, 'technique', 'tech-octaves',      'Octave melodies', 360),
 -- Fretboard
 (4, 'fretboard', 'fb-note-names',        'Note names across the neck', 10),
 (4, 'fretboard', 'fb-octaves',           'Octave relationships', 20),
 (4, 'fretboard', 'fb-intervals',         'Interval shapes', 30),
 (4, 'fretboard', 'fb-caged',             'CAGED system', 40),
 (4, 'fretboard', 'fb-pentatonic-positions', 'Five pentatonic positions', 50),
 (4, 'fretboard', 'fb-scale-positions',   'Major and minor scale positions', 60),
 (4, 'fretboard', 'fb-triad-inversions',  'Triad inversions', 70),
 (4, 'fretboard', 'fb-chord-inversions',  'Seventh-chord inversions', 80),
 (4, 'fretboard', 'fb-arpeggio-positions','Arpeggio positions', 90),
 (4, 'fretboard', 'fb-connecting',        'Connecting positions along and across the neck', 100),
 -- Ear training
 (6, 'ear', 'ear-intervals',        'Interval recognition', 10),
 (6, 'ear', 'ear-chord-quality',    'Chord quality recognition', 20),
 (6, 'ear', 'ear-progressions',     'Progressions by ear', 30),
 (6, 'ear', 'ear-melody-notes',     'Melody notes over chords', 40),
 (6, 'ear', 'ear-singing-scales',   'Singing scales', 50),
 (6, 'ear', 'ear-sing-then-play',   'Singing melodies before playing them', 60),
 (6, 'ear', 'ear-transcription',    'Transcribing solos', 70);
