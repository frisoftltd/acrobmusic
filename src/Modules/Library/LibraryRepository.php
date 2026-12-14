<?php

declare(strict_types=1);

namespace App\Modules\Library;

/** Read-only queries behind the pillar and skill pages. */
interface LibraryRepository
{
    /** @return array{id:int|string,code:string,name:string,priority:int|string}|null */
    public function pillarByCode(string $code): ?array;

    /**
     * Every skill of a pillar with the user's level (0 when there is no user_skills row)
     * and the formula for chord, arpeggio, scale and mode skills.
     *
     * @return array<int,array{code:string,name:string,kind:string,sort_order:int|string,level:int|string,chord_formula:?string,scale_formula:?string}>
     */
    public function pillarSkills(int $userId, int $pillarId): array;

    /**
     * @return array{id:int|string,code:string,name:string,kind:string,pillar_code:string,pillar_name:string,level:int|string,chord_type_id:int|string|null,scale_type_id:int|string|null,progression_id:int|string|null}|null
     */
    public function skillByCode(int $userId, string $code): ?array;

    /** @return array{id:int|string,code:string,name:string,symbol:string,family:string,formula:string,essential_tones:string,notes:?string}|null */
    public function chordType(int $id): ?array;

    /** @return array{id:int|string,code:string,name:string,family:string,formula:string,parent_scale_id:int|string|null,mode_degree:int|string|null,notes:?string,parent_code:?string,parent_name:?string}|null */
    public function scaleType(int $id): ?array;

    /** @return array<int,array{code:string,name:string,preference:int|string,context:string}> */
    public function scaleOptionsForChord(int $chordTypeId): array;

    /** @return array<int,array{code:string,name:string,symbol:string,preference:int|string,context:string}> */
    public function chordOptionsForScale(int $scaleTypeId): array;

    /** @return array<int,array{code:string,name:string,mode_degree:int|string}> modes of a parent scale in degree order */
    public function modesOf(int $parentScaleId): array;

    /** @return array{id:int|string,code:string,name:string,tonality:string,style:string,steps:string,meter:string,notes:?string}|null */
    public function progression(int $id): ?array;

    /**
     * @param string[] $codes
     * @return array<string,array{code:string,name:string,symbol:string,formula:string}> keyed by code
     */
    public function chordTypesByCode(array $codes): array;

    /** Published lessons that teach or practise the skill. @return array<int,array{title:string,summary:?string,role:string}> */
    public function lessonsForSkill(int $skillId): array;

    /**
     * The skill's tests (build step 9) with the user's results.
     *
     * @return array<int,array{code:string,kind:string,attempts:int,passes:int,best:?int}>
     */
    public function testsForSkill(int $userId, int $skillId): array;
}
