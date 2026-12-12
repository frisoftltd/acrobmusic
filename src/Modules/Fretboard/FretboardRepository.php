<?php

declare(strict_types=1);

namespace App\Modules\Fretboard;

/** Read-only reference data the fretboard page needs. */
interface FretboardRepository
{
    /** Built-in tunings and the user's own, standard first. @return array<int,array{code:string,name:string,strings:string,is_standard:int|string}> */
    public function tunings(int $userId): array;

    /** @return array<int,array{code:string,name:string,symbol:string,family:string,formula:string,essential_tones?:string}> in sort order */
    public function chordTypes(): array;

    /** @return array<int,array{code:string,name:string,formula:string,is_mode:int|string,mode_degree:int|string|null,parent_name:?string}> in sort order */
    public function scaleTypes(): array;

    /**
     * Every stored chord voicing with its chord type code and tuning code.
     *
     * @return array<int,array{chord_code:string,code:string,name:string,tuning_code:string,voicing_system:string,caged_shape:?string,inversion:int|string,root_string:int|string,is_movable:int|string,fixed_root:?string,frets:string,fingers:string,difficulty:int|string}>
     */
    public function voicings(): array;

    /**
     * The fretboard preferences stored on the user's row.
     *
     * @return array{tuning_code:?string,fret_count:int|string,label_mode:string,left_handed:int|string}|null
     */
    public function settings(int $userId): ?array;

    /** @param string $labelMode 'note' or 'interval' (the users.label_mode values) */
    public function saveSettings(int $userId, string $tuningCode, int $fretCount, string $labelMode, bool $leftHanded): void;
}
