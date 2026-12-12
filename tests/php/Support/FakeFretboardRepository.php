<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Fretboard\FretboardRepository;

/** In-memory fretboard reference data, filled from database/seed_reference.sql by default. */
final class FakeFretboardRepository implements FretboardRepository
{
    /** @var array<int,array<string,mixed>> */
    public array $tunings = [];
    /** @var array<int,array<string,mixed>> */
    public array $chords = [];
    /** @var array<int,array<string,mixed>> */
    public array $scales = [];
    /** @var array<int,array<string,mixed>> */
    public array $voicings = [];
    /** @var array<string,mixed>|null */
    public ?array $settings = ['tuning_code' => null, 'fret_count' => 15, 'label_mode' => 'note', 'left_handed' => 0];
    /** @var array<int,array<int,mixed>> */
    public array $saved = [];

    public static function fromSeed(): self
    {
        $repo = new self();
        foreach (SeedReader::tunings() as $t) {
            $repo->tunings[] = ['code' => $t['code'], 'name' => $t['name'], 'strings' => $t['strings'], 'is_standard' => $t['isStandard'] ? 1 : 0];
        }
        usort($repo->tunings, static fn (array $a, array $b): int => $b['is_standard'] <=> $a['is_standard']);
        foreach (SeedReader::chordTypes() as $c) {
            $repo->chords[] = ['code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'], 'family' => $c['family'], 'formula' => $c['formula'], 'essential_tones' => $c['essential']];
        }
        $scales = SeedReader::scaleTypes();
        $byId = [];
        foreach ($scales as $s) {
            $byId[$s['id']] = $s;
        }
        foreach ($scales as $s) {
            $repo->scales[] = [
                'code' => $s['code'], 'name' => $s['name'], 'formula' => $s['formula'], 'is_mode' => $s['isMode'] ? 1 : 0,
                'mode_degree' => $s['modeDegree'], 'parent_name' => $s['parent'] === null ? null : $byId[$s['parent']]['name'],
            ];
        }
        foreach (SeedReader::voicings() as $v) {
            $repo->voicings[] = ['chord_code' => $v['chord'], 'tuning_code' => 'standard'] + $v;
        }
        return $repo;
    }

    public function tunings(int $userId): array
    {
        return $this->tunings;
    }

    public function chordTypes(): array
    {
        return $this->chords;
    }

    public function scaleTypes(): array
    {
        return $this->scales;
    }

    public function voicings(): array
    {
        return $this->voicings;
    }

    public function settings(int $userId): ?array
    {
        return $this->settings;
    }

    public function saveSettings(int $userId, string $tuningCode, int $fretCount, string $labelMode, bool $leftHanded): void
    {
        $this->saved[] = [$userId, $tuningCode, $fretCount, $labelMode, $leftHanded];
        $this->settings = ['tuning_code' => $tuningCode, 'fret_count' => $fretCount, 'label_mode' => $labelMode, 'left_handed' => $leftHanded ? 1 : 0];
    }
}
