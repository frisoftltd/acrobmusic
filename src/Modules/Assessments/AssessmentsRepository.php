<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

/** Data access for the tests (build step 9). Times are UTC "Y-m-d H:i:s". */
interface AssessmentsRepository
{
    public function reference(): Reference;

    /** @return array<int,array{id:int,code:string,name:string,priority:int}> highest priority first */
    public function pillars(): array;

    /**
     * Every skill with the user's level and its theory reference codes.
     *
     * @return array<int,array{id:int,code:string,name:string,kind:string,pillar_id:int,sort_order:int,level:int,chord_code:?string,scale_code:?string,progression_code:?string,next_review_at:?string}>
     */
    public function skills(int $userId): array;

    /** @return array<int,array{id:int,code:string,skill_id:int,title:string,kind:string,is_applied:bool,pass_score:int}> */
    public function assessments(): array;

    /**
     * The user's results per assessment id.
     *
     * @return array<int,array{attempts:int,passes:int,best:?int,last_score:?int,last_passed:?bool,last_at:?string}>
     */
    public function stats(int $userId): array;

    /**
     * Finished attempts of a skill's assessments, oldest first, with whether each was applied (a playing check).
     *
     * @return array<int,array{id:int,assessment_id:int,at:string,score:int,passed:bool,applied:bool}>
     */
    public function skillAttempts(int $userId, int $skillId): array;

    /** The newest unfinished attempt of an assessment, or null. */
    public function openAttempt(int $userId, int $assessmentId): ?int;

    /** @param array<string,mixed> $details */
    public function createAttempt(int $userId, int $assessmentId, array $details): int;

    /** @return array{id:int,assessment_id:int,started_at:string,finished_at:?string,score:?int,passed:?bool,details:array<string,mixed>}|null */
    public function attempt(int $userId, int $attemptId): ?array;

    /**
     * Finishes an attempt in one transaction: stores the result, saves ear answers, and recalculates the
     * skill's level from its assessment history (MasteryRules::afterAssessments). Returns the level before
     * and after, or null when the attempt is not this user's or is already finished.
     *
     * @param array<string,mixed> $details
     * @param array<int,array{type:string,item:string,prompt:array<string,mixed>,answer:string,correct:bool}> $earAnswers
     * @return array{before:int,after:int,next_review_at:?string}|null
     */
    public function finishAttempt(int $userId, int $attemptId, int $skillId, int $score, bool $passed, array $details, array $earAnswers): ?array;

    /** @return array<int,array{id:int,code:string,title:string,score:int,passed:bool,finished_at:string,skill_code:string}> newest first */
    public function recentAttempts(int $userId, int $limit): array;
}
