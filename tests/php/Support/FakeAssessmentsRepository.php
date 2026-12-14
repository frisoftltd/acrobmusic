<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Assessments\AssessmentCatalog;
use App\Modules\Assessments\AssessmentsRepository;
use App\Modules\Assessments\Reference;
use App\Modules\Progress\MasteryRules;

/** In-memory tests data built from the seed files: every seeded skill and its tests. */
final class FakeAssessmentsRepository implements AssessmentsRepository
{
    /** @var array<int,array<string,mixed>> */
    public array $skills = [];
    /** @var array<int,array<string,mixed>> */
    public array $assessments = [];
    /** @var array<int,array<string,mixed>> attempt id => attempt (with user_id) */
    public array $attempts = [];
    /** @var array<int,array<string,mixed>> */
    public array $earAnswers = [];
    /** @var array<int,array<int,int>> user => skill id => level */
    public array $levels = [];
    /** @var array<int,array<int,?string>> user => skill id => next review date */
    public array $reviews = [];
    public string $now = '2026-12-14 08:00:00';
    private ?Reference $reference = null;

    public static function fromSeed(): self
    {
        $repo = new self();
        $pillarIds = ['harmony' => 1, 'soloing' => 2, 'scales_modes' => 3, 'fretboard' => 4, 'styles' => 5, 'ear' => 6];
        $id = 0;
        foreach (SeedAssessments::skills() as $s) {
            $id++;
            $repo->skills[$id] = $s + ['id' => $id, 'pillar_id' => $pillarIds[$s['pillar']], 'sort_order' => $id];
        }
        $aid = 0;
        foreach (AssessmentCatalog::rows(array_values($repo->skills)) as $r) {
            $aid++;
            $repo->assessments[$aid] = ['id' => $aid] + $r;
        }
        return $repo;
    }

    public function reference(): Reference
    {
        return $this->reference ??= SeedAssessments::reference();
    }

    public function pillars(): array
    {
        return [
            ['id' => 2, 'code' => 'soloing', 'name' => 'Melodic soloing and improvisation', 'priority' => 1],
            ['id' => 1, 'code' => 'harmony', 'name' => 'Advanced chords and harmony', 'priority' => 2],
            ['id' => 3, 'code' => 'scales_modes', 'name' => 'Scales, modes and arpeggios', 'priority' => 3],
            ['id' => 4, 'code' => 'fretboard', 'name' => 'Fretboard mastery', 'priority' => 4],
            ['id' => 6, 'code' => 'ear', 'name' => 'Ear training and expression', 'priority' => 5],
            ['id' => 5, 'code' => 'styles', 'name' => 'Musical styles', 'priority' => 6],
        ];
    }

    public function skills(int $userId): array
    {
        $out = [];
        foreach ($this->skills as $s) {
            $out[] = [
                'id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'kind' => $s['kind'], 'pillar_id' => $s['pillar_id'],
                'sort_order' => $s['sort_order'], 'level' => $this->levels[$userId][$s['id']] ?? 0,
                'chord_code' => $s['chord_code'], 'scale_code' => $s['scale_code'], 'progression_code' => $s['progression_code'],
                'next_review_at' => $this->reviews[$userId][$s['id']] ?? null,
            ];
        }
        return $out;
    }

    public function skillIdByCode(string $code): int
    {
        foreach ($this->skills as $s) {
            if ($s['code'] === $code) {
                return $s['id'];
            }
        }
        throw new \RuntimeException("No skill {$code}");
    }

    public function assessments(): array
    {
        return array_values(array_map(static fn (array $a): array => [
            'id' => $a['id'], 'code' => $a['code'], 'skill_id' => $a['skill_id'], 'title' => $a['title'], 'kind' => $a['kind'],
            'is_applied' => $a['is_applied'], 'pass_score' => $a['pass_score'],
        ], $this->assessments));
    }

    public function stats(int $userId): array
    {
        $out = [];
        foreach ($this->attempts as $a) {
            if ($a['user_id'] !== $userId || $a['finished_at'] === null) {
                continue;
            }
            $s = $out[$a['assessment_id']] ?? ['attempts' => 0, 'passes' => 0, 'best' => null, 'last_score' => null, 'last_passed' => null, 'last_at' => null];
            $s['attempts']++;
            $s['passes'] += $a['passed'] ? 1 : 0;
            $s['best'] = max($s['best'] ?? 0, $a['score']);
            $s['last_score'] = $a['score'];
            $s['last_passed'] = $a['passed'];
            $s['last_at'] = $a['finished_at'];
            $out[$a['assessment_id']] = $s;
        }
        return $out;
    }

    public function skillAttempts(int $userId, int $skillId): array
    {
        $out = [];
        foreach ($this->attempts as $a) {
            $as = $this->assessments[$a['assessment_id']];
            if ($a['user_id'] === $userId && $as['skill_id'] === $skillId && $a['finished_at'] !== null) {
                $out[] = ['id' => $a['id'], 'assessment_id' => $a['assessment_id'], 'at' => $a['finished_at'], 'score' => $a['score'], 'passed' => $a['passed'], 'applied' => $as['is_applied']];
            }
        }
        usort($out, static fn (array $x, array $y): int => [$x['at'], $x['id']] <=> [$y['at'], $y['id']]);
        return $out;
    }

    public function openAttempt(int $userId, int $assessmentId): ?int
    {
        $found = null;
        foreach ($this->attempts as $a) {
            if ($a['user_id'] === $userId && $a['assessment_id'] === $assessmentId && $a['finished_at'] === null) {
                $found = $a['id'];
            }
        }
        return $found;
    }

    public function createAttempt(int $userId, int $assessmentId, array $details): int
    {
        $id = count($this->attempts) + 1;
        $this->attempts[$id] = [
            'id' => $id, 'user_id' => $userId, 'assessment_id' => $assessmentId, 'started_at' => $this->now, 'finished_at' => null,
            'score' => null, 'passed' => null, 'details' => json_decode((string) json_encode($details), true),
        ];
        return $id;
    }

    public function attempt(int $userId, int $attemptId): ?array
    {
        $a = $this->attempts[$attemptId] ?? null;
        if ($a === null || $a['user_id'] !== $userId) {
            return null;
        }
        unset($a['user_id']);
        return $a;
    }

    public function finishAttempt(int $userId, int $attemptId, int $skillId, int $score, bool $passed, array $details, array $earAnswers): ?array
    {
        $a = $this->attempts[$attemptId] ?? null;
        if ($a === null || $a['user_id'] !== $userId || $a['finished_at'] !== null) {
            return null;
        }
        $this->attempts[$attemptId] = ['finished_at' => $this->now, 'score' => $score, 'passed' => $passed, 'details' => $details] + $a;
        foreach ($earAnswers as $e) {
            $this->earAnswers[] = $e + ['attempt' => $attemptId];
        }
        $before = $this->levels[$userId][$skillId] ?? 0;
        $m = MasteryRules::afterAssessments($before, array_map(static fn (array $x): array => ['at' => $x['at'], 'passed' => $x['passed'], 'applied' => $x['applied']], $this->skillAttempts($userId, $skillId)));
        $this->levels[$userId][$skillId] = $m['level'];
        $this->reviews[$userId][$skillId] = $m['next_review_at'];
        return ['before' => $before, 'after' => $m['level'], 'next_review_at' => $m['next_review_at']];
    }

    public function recentAttempts(int $userId, int $limit): array
    {
        $out = [];
        foreach (array_reverse($this->attempts) as $a) {
            if ($a['user_id'] === $userId && $a['finished_at'] !== null) {
                $as = $this->assessments[$a['assessment_id']];
                $out[] = ['id' => $a['id'], 'code' => $as['code'], 'title' => $as['title'], 'score' => $a['score'], 'passed' => $a['passed'],
                    'finished_at' => $a['finished_at'], 'skill_code' => $this->skills[$as['skill_id']]['code']];
            }
        }
        return array_slice($out, 0, $limit);
    }
}
