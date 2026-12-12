-- Step 5: chord voicings for the standard tuning (chord diagrams on the fretboard and progressions pages).
-- Movable shapes store frets as offsets from the root fret on root_string; open shapes store real frets.
-- Every row is checked against its chord formula and for a playable fingering by
-- tests (php and node) and by bin/verify-voicings.php, which sets verified_at. The pages only show verified rows.
-- Safe to run twice: existing (chord, code) pairs are left alone.

INSERT IGNORE INTO chord_voicings
  (chord_type_id, code, name, tuning_id, voicing_system, caged_shape, inversion, root_string, is_movable, fixed_root, frets, fingers, difficulty)
SELECT c.id, v.code, v.name, t.id, v.voicing_system, v.caged_shape, v.inversion, v.root_string, v.is_movable, v.fixed_root, v.frets, v.fingers, v.difficulty
FROM (
  SELECT 'maj' AS chord, 'open-C' AS code, 'Open position' AS name, 'open' AS voicing_system, 'C' AS caged_shape, 0 AS inversion, 5 AS root_string, 0 AS is_movable, 'C' AS fixed_root, 'x 3 2 0 1 0' AS frets, 'x 3 2 0 1 0' AS fingers, 1 AS difficulty
  UNION ALL SELECT 'maj', 'open-A', 'Open position', 'open', 'A', 0, 5, 0, 'A', 'x 0 2 2 2 0', 'x 0 1 2 3 0', 1
  UNION ALL SELECT 'maj', 'open-G', 'Open position', 'open', 'G', 0, 6, 0, 'G', '3 2 0 0 0 3', '2 1 0 0 0 3', 1
  UNION ALL SELECT 'maj', 'open-E', 'Open position', 'open', 'E', 0, 6, 0, 'E', '0 2 2 1 0 0', '0 2 3 1 0 0', 1
  UNION ALL SELECT 'maj', 'open-D', 'Open position', 'open', 'D', 0, 4, 0, 'D', 'x x 0 2 3 2', 'x x 0 1 3 2', 1
  UNION ALL SELECT 'maj', 'caged-e', 'E-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 2 1 0 0', '1 3 4 2 1 1', 2
  UNION ALL SELECT 'maj', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 2 2 0', 'x 1 2 3 4 1', 2
  UNION ALL SELECT 'maj', 'caged-c', 'C shape, root on string 5', 'caged', 'C', 0, 5, 1, NULL, 'x 0 -1 -3 -2 -3', 'x 4 3 1 2 1', 3
  UNION ALL SELECT 'maj', 'caged-g', 'G shape, root on string 6', 'caged', 'G', 0, 6, 1, NULL, '0 -1 -3 -3 -3 0', '3 2 1 1 1 4', 4
  UNION ALL SELECT 'maj', 'caged-d', 'D shape, root on string 4', 'caged', 'D', 0, 4, 1, NULL, 'x x 0 2 3 2', 'x x 1 2 4 3', 2
  UNION ALL SELECT 'maj', 'triad-123-root', 'Triad on strings 3-2-1, root position', 'triad', NULL, 0, 3, 1, NULL, 'x x x 0 0 -2', 'x x x 3 4 1', 2
  UNION ALL SELECT 'maj', 'triad-123-inv1', 'Triad on strings 3-2-1, first inversion', 'triad', NULL, 1, 1, 1, NULL, 'x x x 1 0 0', 'x x x 2 1 1', 1
  UNION ALL SELECT 'maj', 'triad-123-inv2', 'Triad on strings 3-2-1, second inversion', 'triad', NULL, 2, 2, 1, NULL, 'x x x -1 0 -1', 'x x x 1 2 1', 1
  UNION ALL SELECT 'maj', 'triad-234-root', 'Triad on strings 4-3-2, root position', 'triad', NULL, 0, 4, 1, NULL, 'x x 0 -1 -2 x', 'x x 3 2 1 x', 2
  UNION ALL SELECT 'maj', 'triad-234-inv1', 'Triad on strings 4-3-2, first inversion', 'triad', NULL, 1, 2, 1, NULL, 'x x 1 -1 0 x', 'x x 3 1 2 x', 2
  UNION ALL SELECT 'maj', 'triad-234-inv2', 'Triad on strings 4-3-2, second inversion', 'triad', NULL, 2, 3, 1, NULL, 'x x 0 0 0 x', 'x x 1 2 3 x', 1
  UNION ALL SELECT 'min', 'open-A', 'Open position', 'open', 'A', 0, 5, 0, 'A', 'x 0 2 2 1 0', 'x 0 2 3 1 0', 1
  UNION ALL SELECT 'min', 'open-E', 'Open position', 'open', 'E', 0, 6, 0, 'E', '0 2 2 0 0 0', '0 2 3 0 0 0', 1
  UNION ALL SELECT 'min', 'open-D', 'Open position', 'open', 'D', 0, 4, 0, 'D', 'x x 0 2 3 1', 'x x 0 2 3 1', 1
  UNION ALL SELECT 'min', 'caged-e', 'Em-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 2 0 0 0', '1 3 4 1 1 1', 2
  UNION ALL SELECT 'min', 'caged-a', 'Am-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 2 1 0', 'x 1 3 4 2 1', 2
  UNION ALL SELECT 'min', 'caged-d', 'Dm shape, root on string 4', 'caged', 'D', 0, 4, 1, NULL, 'x x 0 2 3 1', 'x x 1 3 4 2', 3
  UNION ALL SELECT 'min', 'caged-c', 'Cm shape, root on string 5', 'caged', 'C', 0, 5, 1, NULL, 'x 0 -2 -3 -2 x', 'x 4 2 1 3 x', 3
  UNION ALL SELECT 'min', 'caged-g', 'Gm shape (low four strings), root on string 6', 'caged', 'G', 0, 6, 1, NULL, '0 -2 -3 -3 x x', '3 2 1 1 x x', 3
  UNION ALL SELECT 'min', 'triad-123-root', 'Triad on strings 3-2-1, root position', 'triad', NULL, 0, 3, 1, NULL, 'x x x 0 -1 -2', 'x x x 3 2 1', 2
  UNION ALL SELECT 'min', 'triad-123-inv1', 'Triad on strings 3-2-1, first inversion', 'triad', NULL, 1, 1, 1, NULL, 'x x x 0 0 0', 'x x x 1 1 1', 1
  UNION ALL SELECT 'min', 'triad-123-inv2', 'Triad on strings 3-2-1, second inversion', 'triad', NULL, 2, 2, 1, NULL, 'x x x -1 0 -2', 'x x x 2 3 1', 2
  UNION ALL SELECT 'min', 'triad-234-root', 'Triad on strings 4-3-2, root position', 'triad', NULL, 0, 4, 1, NULL, 'x x 0 -2 -2 x', 'x x 3 1 1 x', 2
  UNION ALL SELECT 'min', 'triad-234-inv1', 'Triad on strings 4-3-2, first inversion', 'triad', NULL, 1, 2, 1, NULL, 'x x 0 -1 0 x', 'x x 2 1 3 x', 2
  UNION ALL SELECT 'min', 'triad-234-inv2', 'Triad on strings 4-3-2, second inversion', 'triad', NULL, 2, 3, 1, NULL, 'x x 0 0 -1 x', 'x x 2 3 1 x', 2
  UNION ALL SELECT 'dim', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 1 2 1 x', 'x 1 2 4 3 x', 2
  UNION ALL SELECT 'dim', 'triad-234-root', 'Triad on strings 4-3-2, root position', 'triad', NULL, 0, 4, 1, NULL, 'x x 0 -2 -3 x', 'x x 4 2 1 x', 2
  UNION ALL SELECT 'aug', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 -2 -2 x', 'x 4 3 1 2 x', 2
  UNION ALL SELECT 'aug', 'triad-123-root', 'Triad on strings 3-2-1, root position', 'triad', NULL, 0, 3, 1, NULL, 'x x x 0 0 -1', 'x x x 2 3 1', 1
  UNION ALL SELECT 'sus2', 'open-D', 'Open position', 'open', NULL, 0, 4, 0, 'D', 'x x 0 2 3 0', 'x x 0 1 2 0', 1
  UNION ALL SELECT 'sus2', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 2 0 0', 'x 0 1 2 0 0', 1
  UNION ALL SELECT 'sus2', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 2 0 0', 'x 1 3 4 1 1', 2
  UNION ALL SELECT 'sus4', 'open-D', 'Open position', 'open', NULL, 0, 4, 0, 'D', 'x x 0 2 3 3', 'x x 0 1 3 4', 1
  UNION ALL SELECT 'sus4', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 2 3 0', 'x 0 1 2 3 0', 1
  UNION ALL SELECT 'sus4', 'open-E', 'Open position', 'open', NULL, 0, 6, 0, 'E', '0 2 2 2 0 0', '0 2 3 4 0 0', 1
  UNION ALL SELECT 'sus4', 'caged-e', 'E-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 2 2 0 0', '1 2 3 4 1 1', 2
  UNION ALL SELECT 'sus4', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 2 3 0', 'x 1 2 3 4 1', 3
  UNION ALL SELECT 'add9', 'open-C', 'Open position', 'open', NULL, 0, 5, 0, 'C', 'x 3 2 0 3 0', 'x 2 1 0 3 0', 1
  UNION ALL SELECT 'add9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 -3 0 x', 'x 3 2 1 4 x', 3
  UNION ALL SELECT 'madd9', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 4 1 0', 'x 0 2 4 1 0', 2
  UNION ALL SELECT '6', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 -1 -2 x', 'x 4 2 3 1 x', 2
  UNION ALL SELECT '6', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x -1 1 0 x', '2 x 1 4 3 x', 2
  UNION ALL SELECT '6', 'open-E', 'Open position', 'open', NULL, 0, 6, 0, 'E', '0 2 2 1 2 0', '0 2 3 1 4 0', 2
  UNION ALL SELECT 'm6', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -2 -1 -2 x', 'x 3 1 2 1 x', 2
  UNION ALL SELECT 'm6', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x -1 0 0 x', '2 x 1 3 4 x', 2
  UNION ALL SELECT 'm6', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 2 1 2', 'x 0 2 3 1 4', 2
  UNION ALL SELECT 'maj7', 'open-C', 'Open position', 'open', NULL, 0, 5, 0, 'C', 'x 3 2 0 0 0', 'x 3 2 0 0 0', 1
  UNION ALL SELECT 'maj7', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 1 2 0', 'x 0 2 1 3 0', 1
  UNION ALL SELECT 'maj7', 'open-D', 'Open position', 'open', NULL, 0, 4, 0, 'D', 'x x 0 2 2 2', 'x x 0 1 1 1', 1
  UNION ALL SELECT 'maj7', 'open-F', 'Open position', 'open', NULL, 0, 4, 0, 'F', 'x x 3 2 1 0', 'x x 3 2 1 0', 1
  UNION ALL SELECT 'maj7', 'open-E', 'Open position', 'open', NULL, 0, 6, 0, 'E', '0 2 1 1 0 0', '0 3 1 2 0 0', 1
  UNION ALL SELECT 'maj7', 'open-G', 'Open position', 'open', NULL, 0, 6, 0, 'G', '3 2 0 0 0 2', '3 1 0 0 0 2', 2
  UNION ALL SELECT 'maj7', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 1 2 0', 'x 1 3 2 4 1', 2
  UNION ALL SELECT 'maj7', 'shell-root6', 'Shell 1-7-3, root on string 6', 'shell', NULL, 0, 6, 1, NULL, '0 x 1 1 x x', '1 x 2 3 x x', 1
  UNION ALL SELECT 'maj7', 'shell-root5', 'Shell 1-3-7, root on string 5', 'shell', NULL, 0, 5, 1, NULL, 'x 0 -1 1 x x', 'x 2 1 3 x x', 1
  UNION ALL SELECT 'maj7', 'drop2-root5', 'Drop 2 on strings 5-4-3-2, root position', 'drop2', NULL, 0, 5, 1, NULL, 'x 0 2 1 2 x', 'x 1 3 2 4 x', 2
  UNION ALL SELECT 'maj7', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 2 2 2', 'x x 1 2 3 4', 2
  UNION ALL SELECT 'maj7', 'drop3-root6', 'Drop 3 on strings 6-4-3-2, root position', 'drop3', NULL, 0, 6, 1, NULL, '0 x 1 1 0 x', '1 x 3 4 2 x', 2
  UNION ALL SELECT 'm7', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 0 1 0', 'x 0 2 0 1 0', 1
  UNION ALL SELECT 'm7', 'open-E', 'Open position', 'open', NULL, 0, 6, 0, 'E', '0 2 0 0 0 0', '0 2 0 0 0 0', 1
  UNION ALL SELECT 'm7', 'open-D', 'Open position', 'open', NULL, 0, 4, 0, 'D', 'x x 0 2 1 1', 'x x 0 2 1 1', 1
  UNION ALL SELECT 'm7', 'caged-e', 'Em-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 0 0 0 0', '1 3 1 1 1 1', 2
  UNION ALL SELECT 'm7', 'caged-a', 'Am-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 0 1 0', 'x 1 3 1 2 1', 2
  UNION ALL SELECT 'm7', 'shell-root6', 'Shell 1-b7-b3, root on string 6', 'shell', NULL, 0, 6, 1, NULL, '0 x 0 0 x x', '2 x 3 4 x x', 1
  UNION ALL SELECT 'm7', 'shell-root5', 'Shell 1-b3-b7, root on string 5', 'shell', NULL, 0, 5, 1, NULL, 'x 0 -2 0 x x', 'x 2 1 3 x x', 1
  UNION ALL SELECT 'm7', 'drop2-root5', 'Drop 2 on strings 5-4-3-2, root position', 'drop2', NULL, 0, 5, 1, NULL, 'x 0 2 0 1 x', 'x 1 3 1 2 x', 2
  UNION ALL SELECT 'm7', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 2 1 1', 'x x 1 3 2 2', 2
  UNION ALL SELECT 'm7', 'drop3-root6', 'Drop 3 on strings 6-4-3-2, root position', 'drop3', NULL, 0, 6, 1, NULL, '0 x 0 0 0 x', '1 x 1 1 1 x', 1
  UNION ALL SELECT '7', 'open-E', 'Open position', 'open', NULL, 0, 6, 0, 'E', '0 2 0 1 0 0', '0 2 0 1 0 0', 1
  UNION ALL SELECT '7', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 0 2 0', 'x 0 2 0 3 0', 1
  UNION ALL SELECT '7', 'open-D', 'Open position', 'open', NULL, 0, 4, 0, 'D', 'x x 0 2 1 2', 'x x 0 2 1 3', 1
  UNION ALL SELECT '7', 'open-G', 'Open position', 'open', NULL, 0, 6, 0, 'G', '3 2 0 0 0 1', '3 2 0 0 0 1', 1
  UNION ALL SELECT '7', 'open-C', 'Open position', 'open', NULL, 0, 5, 0, 'C', 'x 3 2 3 1 0', 'x 3 2 4 1 0', 2
  UNION ALL SELECT '7', 'open-B', 'Open position', 'open', NULL, 0, 5, 0, 'B', 'x 2 1 2 0 2', 'x 2 1 3 0 4', 2
  UNION ALL SELECT '7', 'caged-e', 'E-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 0 1 0 0', '1 3 1 2 1 1', 2
  UNION ALL SELECT '7', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 0 2 0', 'x 1 3 1 4 1', 2
  UNION ALL SELECT '7', 'shell-root6', 'Shell 1-b7-3, root on string 6', 'shell', NULL, 0, 6, 1, NULL, '0 x 0 1 x x', '1 x 2 3 x x', 1
  UNION ALL SELECT '7', 'shell-root5', 'Shell 1-3-b7, root on string 5', 'shell', NULL, 0, 5, 1, NULL, 'x 0 -1 0 x x', 'x 2 1 3 x x', 1
  UNION ALL SELECT '7', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 2 1 2', 'x x 1 3 2 4', 2
  UNION ALL SELECT '7', 'drop3-root6', 'Drop 3 on strings 6-4-3-2, root position', 'drop3', NULL, 0, 6, 1, NULL, '0 x 0 1 0 x', '2 x 3 4 1 x', 2
  UNION ALL SELECT 'mMaj7', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 2 1 1 x', 'x 1 4 2 3 x', 3
  UNION ALL SELECT 'mMaj7', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 2 2 1', 'x x 1 3 4 2', 3
  UNION ALL SELECT 'm7b5', 'drop2-root5', 'Drop 2 on strings 5-4-3-2, root position', 'drop2', NULL, 0, 5, 1, NULL, 'x 0 1 0 1 x', 'x 1 3 2 4 x', 2
  UNION ALL SELECT 'm7b5', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 1 1 1', 'x x 1 2 3 4', 2
  UNION ALL SELECT 'm7b5', 'drop3-root6', 'Drop 3 on strings 6-4-3-2, root position', 'drop3', NULL, 0, 6, 1, NULL, '0 x 0 0 -1 x', '2 x 3 4 1 x', 2
  UNION ALL SELECT 'dim7', 'drop2-root5', 'Drop 2 on strings 5-4-3-2, root position', 'drop2', NULL, 0, 5, 1, NULL, 'x 0 1 -1 1 x', 'x 2 3 1 4 x', 2
  UNION ALL SELECT 'dim7', 'drop2-root4', 'Drop 2 on strings 4-3-2-1, root position', 'drop2', NULL, 0, 4, 1, NULL, 'x x 0 1 0 1', 'x x 1 3 2 4', 2
  UNION ALL SELECT 'dim7', 'drop3-root6', 'Drop 3 on strings 6-4-3-2, root position', 'drop3', NULL, 0, 6, 1, NULL, '0 x -1 0 -1 x', '2 x 1 3 1 x', 2
  UNION ALL SELECT '7sus4', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 2 0 3 0', 'x 0 2 0 3 0', 1
  UNION ALL SELECT '7sus4', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 2 0 3 0', 'x 1 3 1 4 1', 3
  UNION ALL SELECT '7sus4', 'caged-e', 'E-shape barre, root on string 6', 'caged', 'E', 0, 6, 1, NULL, '0 2 0 2 0 0', '1 3 1 4 1 1', 2
  UNION ALL SELECT '7#5', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 x 0 2 1', 'x 1 x 2 4 3', 2
  UNION ALL SELECT '7#5', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 1 x', '1 x 2 3 4 x', 2
  UNION ALL SELECT 'maj7#5', 'open-C', 'Open position', 'open', NULL, 0, 5, 0, 'C', 'x 3 2 1 0 0', 'x 3 2 1 0 0', 2
  UNION ALL SELECT 'maj7#5', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 x 1 2 1', 'x 1 x 2 4 3', 2
  UNION ALL SELECT 'maj9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 1 0 x', 'x 2 1 4 3 x', 2
  UNION ALL SELECT 'm9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -2 0 0 x', 'x 2 1 3 4 x', 2
  UNION ALL SELECT 'm9', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 0 0 2', '1 x 1 1 1 3', 3
  UNION ALL SELECT '9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 0 0 0', 'x 2 1 3 3 3', 2
  UNION ALL SELECT '9', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 0 2', '1 x 1 2 1 4', 3
  UNION ALL SELECT 'maj11', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 0 1 2 x', 'x 1 2 3 4 x', 3
  UNION ALL SELECT 'maj7#11', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 1 1 2 x', 'x 1 2 3 4 x', 3
  UNION ALL SELECT 'maj7#11', 'open-F', 'Open position', 'open', NULL, 0, 4, 0, 'F', 'x x 3 2 0 0', 'x x 3 2 0 0', 1
  UNION ALL SELECT 'm11', 'open-A', 'Open position', 'open', NULL, 0, 5, 0, 'A', 'x 0 0 0 1 0', 'x 0 0 0 1 0', 1
  UNION ALL SELECT 'm11', 'caged-a', 'A-shape barre, root on string 5', 'caged', 'A', 0, 5, 1, NULL, 'x 0 0 0 1 0', 'x 1 1 1 2 1', 2
  UNION ALL SELECT 'm11', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 0 -2 -2', '2 x 3 4 1 1', 3
  UNION ALL SELECT '11', 'root5', 'Root on string 5 (9sus4 sound)', 'other', NULL, 0, 5, 1, NULL, 'x 0 0 0 0 0', 'x 1 1 1 1 1', 2
  UNION ALL SELECT 'maj13', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 1 2 2', 'x 2 1 3 4 4', 3
  UNION ALL SELECT 'maj13', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 1 1 2 x', '1 x 2 3 4 x', 2
  UNION ALL SELECT '13', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 2 x', '1 x 2 3 4 x', 2
  UNION ALL SELECT '13', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 0 2 2', 'x 2 1 3 4 4', 3
  UNION ALL SELECT '7b9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 0 -1 x', 'x 3 1 4 2 x', 2
  UNION ALL SELECT '7b9', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 0 1', '1 x 1 2 1 3', 3
  UNION ALL SELECT '7#9', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 0 1 x', 'x 2 1 3 4 x', 2
  UNION ALL SELECT '7b5', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 1 0 2 x', 'x 1 2 1 3 x', 3
  UNION ALL SELECT '7b5', 'root6', 'Root on string 6', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 -1 x', '2 x 3 4 1 x', 2
  UNION ALL SELECT '7#11', 'root5', 'Root on string 5', 'other', NULL, 0, 5, 1, NULL, 'x 0 x 0 2 -1', 'x 2 x 3 4 1', 3
  UNION ALL SELECT '7alt', 'root6', 'Root on string 6 (b9, b13)', 'other', NULL, 0, 6, 1, NULL, '0 x 0 1 1 1', '1 x 1 2 3 4', 3
  UNION ALL SELECT '7alt', 'root5', 'Root on string 5 (#9, b13)', 'other', NULL, 0, 5, 1, NULL, 'x 0 -1 0 1 1', 'x 2 1 3 4 4', 3
) v
JOIN chord_types c ON c.code = v.chord
JOIN tunings t ON t.code = 'standard';
