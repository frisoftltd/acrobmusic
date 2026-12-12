<?php

declare(strict_types=1);

namespace App\Modules\Progressions;

/** Read-only reference data for the progressions page. */
interface ProgressionsRepository
{
    /** Curated progressions in seed order. @return array<int,array{code:string,name:string,tonality:string,style:string,steps:string,meter:string,notes:?string}> */
    public function progressions(): array;

    /** @return array<int,array{code:string,name:string,symbol:string,formula:string,essential_tones:string}> in sort order */
    public function chordTypes(): array;

    /** Formulas of these scale codes. @param string[] $codes @return array<string,array{code:string,name:string,formula:string}> */
    public function scales(array $codes): array;

    /** Built-in standard tuning as MIDI numbers ("40 45 50 55 59 64"), or null. */
    public function standardTuning(): ?string;

    /** Same rows as FretboardRepository::voicings(). @return array<int,array<string,mixed>> */
    public function voicings(): array;
}
