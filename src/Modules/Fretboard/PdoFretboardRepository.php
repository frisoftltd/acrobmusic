<?php

declare(strict_types=1);

namespace App\Modules\Fretboard;

use App\Core\Db;
use PDO;

final class PdoFretboardRepository implements FretboardRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function tunings(int $userId): array
    {
        $st = $this->db->pdo()->prepare(
            'SELECT code, name, strings, is_standard FROM tunings
             WHERE user_id IS NULL OR user_id = :uid
             ORDER BY is_standard DESC, user_id IS NOT NULL, id'
        );
        $st->execute(['uid' => $userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function chordTypes(): array
    {
        return $this->db->pdo()
            ->query('SELECT code, name, symbol, family, formula, essential_tones FROM chord_types ORDER BY sort_order, id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function scaleTypes(): array
    {
        return $this->db->pdo()
            ->query(
                'SELECT s.code, s.name, s.formula, s.is_mode, s.mode_degree, p.name AS parent_name
                 FROM scale_types s LEFT JOIN scale_types p ON p.id = s.parent_scale_id
                 ORDER BY s.sort_order, s.id'
            )
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function voicings(): array
    {
        return $this->db->pdo()
            ->query(
                'SELECT c.code AS chord_code, v.code, v.name, t.code AS tuning_code, v.voicing_system, v.caged_shape,
                        v.inversion, v.root_string, v.is_movable, v.fixed_root, v.frets, v.fingers, v.difficulty
                 FROM chord_voicings v
                 JOIN chord_types c ON c.id = v.chord_type_id
                 JOIN tunings t ON t.id = v.tuning_id
                 WHERE t.user_id IS NULL
                 ORDER BY c.sort_order, v.is_movable, v.difficulty, v.id'
            )
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function settings(int $userId): ?array
    {
        $st = $this->db->pdo()->prepare(
            'SELECT t.code AS tuning_code, u.fret_count, u.label_mode, u.left_handed
             FROM users u LEFT JOIN tunings t ON t.id = u.default_tuning_id
             WHERE u.id = :uid'
        );
        $st->execute(['uid' => $userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function saveSettings(int $userId, string $tuningCode, int $fretCount, string $labelMode, bool $leftHanded): void
    {
        $st = $this->db->pdo()->prepare(
            'UPDATE users SET
                default_tuning_id = (SELECT id FROM tunings WHERE code = :code AND (user_id IS NULL OR user_id = :uid1)),
                fret_count = :frets, label_mode = :labels, left_handed = :lefty
             WHERE id = :uid2'
        );
        $st->execute([
            'code' => $tuningCode, 'uid1' => $userId, 'uid2' => $userId,
            'frets' => $fretCount, 'labels' => $labelMode, 'lefty' => $leftHanded ? 1 : 0,
        ]);
    }
}
