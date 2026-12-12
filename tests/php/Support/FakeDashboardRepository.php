<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Dashboard\DashboardRepository;

/** Returns whatever the test sets and remembers the dates it was asked with. */
final class FakeDashboardRepository implements DashboardRepository
{
    public array $pillars = [];
    public array $skillLevelCounts = [];
    public array $published = [];
    public array $completed = [];
    public array $inProgress = [];
    public array $practiceDays = [];
    /** @var array{days_mask:int,created_at:string}|null */
    public ?array $plan = null;
    public array $totals = ['sessions' => 0, 'minutes' => 0];
    public array $reviews = [];
    public array $assessments = [];
    public array $ear = [];
    public array $reference = ['chord_types' => 0, 'scale_types' => 0, 'progressions' => 0, 'tunings' => 0];

    /** @var array<string,mixed> */
    public array $args = [];

    public function pillars(): array
    {
        return $this->pillars;
    }

    public function skillLevelCounts(int $userId): array
    {
        return $this->skillLevelCounts;
    }

    public function publishedLessonsPerPillar(): array
    {
        return $this->published;
    }

    public function completedLessonsPerPillar(int $userId): array
    {
        return $this->completed;
    }

    public function lessonsInProgress(int $userId): array
    {
        return $this->inProgress;
    }

    public function practiceDays(int $userId, string $since): array
    {
        $this->args['since'] = $since;
        return $this->practiceDays;
    }

    public function practicePlan(int $userId): ?array
    {
        return $this->plan;
    }

    public function practiceTotals(int $userId, string $from, string $to): array
    {
        $this->args['from'] = $from;
        $this->args['to'] = $to;
        return $this->totals;
    }

    public function reviewsDue(int $userId, string $today): array
    {
        $this->args['reviewsToday'] = $today;
        return $this->reviews;
    }

    public function recentAssessments(int $userId): array
    {
        return $this->assessments;
    }

    public function earTraining(int $userId, string $sinceUtc): array
    {
        $this->args['earSince'] = $sinceUtc;
        return $this->ear;
    }

    public function referenceCounts(): array
    {
        return $this->reference;
    }
}
