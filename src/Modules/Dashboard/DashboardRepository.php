<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

/** Read-only queries behind the dashboard. Dates are computed by the caller in the user's time zone. */
interface DashboardRepository
{
    /** @return array<int,array{id:int|string,code:string,name:string,priority:int|string}> */
    public function pillars(): array;

    /** @return array<int,array{pillar_id:int|string,level:int|string,n:int|string}> */
    public function skillLevelCounts(int $userId): array;

    /** @return array<int,array{pillar_id:int|string,n:int|string}> */
    public function publishedLessonsPerPillar(): array;

    /** @return array<int,array{pillar_id:int|string,n:int|string}> */
    public function completedLessonsPerPillar(int $userId): array;

    /** @return array<int,array{title:string,sections_done:int|string,first_opened_at:string}> */
    public function lessonsInProgress(int $userId): array;

    /** @return string[] Y-m-d dates with a done session, newest first, from $since on */
    public function practiceDays(int $userId, string $since): array;

    /**
     * The weekly practice plan (build step 7), or null before one is chosen.
     *
     * @return array{days_mask:int,created_at:string,weeks:array<string,int>}|null created_at in UTC; weeks = Monday => days of a week changed on its own
     */
    public function practicePlan(int $userId): ?array;

    /** @return array{sessions:int,minutes:int} */
    public function practiceTotals(int $userId, string $from, string $to): array;

    /** @return array<int,array{name:string,next_review_at:string}> */
    public function reviewsDue(int $userId, string $today): array;

    /** @return array<int,array{title:string,score:int|string|null,passed:int|string|null,finished_at:string}> */
    public function recentAssessments(int $userId): array;

    /** @return array<int,array{exercise_type:string,answered:int|string,correct:int|string|null}> */
    public function earTraining(int $userId, string $sinceUtc): array;

    /** @return array{chord_types:int|string,scale_types:int|string,progressions:int|string,tunings:int|string} */
    public function referenceCounts(): array;
}
