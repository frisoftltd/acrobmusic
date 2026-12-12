<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Progressions\ProgressionsRepository;

/** In-memory progressions reference data, from database/seed_reference.sql and migration 003. */
final class FakeProgressionsRepository implements ProgressionsRepository
{
    /** @var array<int,array<string,mixed>> */
    public array $progressions = [];
    /** @var array<int,array<string,mixed>> */
    public array $chords = [];
    /** @var array<string,array<string,mixed>> */
    public array $scales = [];
    /** @var array<int,array<string,mixed>> */
    public array $voicings = [];
    public ?string $standard = '40 45 50 55 59 64';

    public static function fromSeed(): self
    {
        $repo = new self();
        foreach (SeedReader::progressions() as $p) {
            $repo->progressions[] = [
                'code' => $p['code'], 'name' => $p['name'], 'tonality' => $p['tonality'], 'style' => $p['style'],
                'steps' => $p['stepsJson'], 'meter' => '4/4', 'notes' => $p['notes'],
            ];
        }
        foreach (SeedReader::chordTypes() as $c) {
            $repo->chords[] = ['code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'], 'formula' => $c['formula'], 'essential_tones' => $c['essential']];
        }
        foreach (SeedReader::scaleTypes() as $s) {
            $repo->scales[$s['code']] = ['code' => $s['code'], 'name' => $s['name'], 'formula' => $s['formula']];
        }
        foreach (SeedReader::voicings() as $v) {
            $repo->voicings[] = ['chord_code' => $v['chord'], 'tuning_code' => 'standard'] + $v;
        }
        return $repo;
    }

    public function progressions(): array
    {
        return $this->progressions;
    }

    public function chordTypes(): array
    {
        return $this->chords;
    }

    public function scales(array $codes): array
    {
        return array_intersect_key($this->scales, array_flip($codes));
    }

    public function standardTuning(): ?string
    {
        return $this->standard;
    }

    public function voicings(): array
    {
        return $this->voicings;
    }
}
