<?php

declare(strict_types=1);

namespace App\Modules\Progressions;

use App\Core\Db;
use App\Modules\Fretboard\PdoFretboardRepository;
use PDO;

final class PdoProgressionsRepository implements ProgressionsRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function progressions(): array
    {
        return $this->db->pdo()
            ->query("SELECT code, name, tonality, style, steps, meter, notes FROM progressions WHERE source = 'curated' ORDER BY id")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function chordTypes(): array
    {
        return $this->db->pdo()
            ->query('SELECT code, name, symbol, formula, essential_tones FROM chord_types ORDER BY sort_order, id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function scales(array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        $st = $this->db->pdo()->prepare("SELECT code, name, formula FROM scale_types WHERE code IN ({$in})");
        $st->execute(array_values($codes));
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['code']] = $r;
        }
        return $out;
    }

    public function standardTuning(): ?string
    {
        $v = $this->db->pdo()->query("SELECT strings FROM tunings WHERE code = 'standard' AND user_id IS NULL")->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function voicings(): array
    {
        return (new PdoFretboardRepository($this->db))->voicings();
    }
}
