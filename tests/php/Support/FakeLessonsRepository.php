<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Lessons\Catalog;
use App\Modules\Lessons\LessonFile;
use App\Modules\Lessons\LessonsRepository;

/** In-memory lessons, built from the real content/ files and the seed catalog. */
final class FakeLessonsRepository implements LessonsRepository
{
    /** @var array<string,array<string,mixed>> slug => lesson row */
    public array $lessons = [];
    /** @var array<int,array<string,string>> lesson id => kind => markdown */
    public array $sections = [];
    /** @var array<int,array<int,array{code:string,role:string}>> */
    public array $lessonSkills = [];
    /** @var array<int,string[]> lesson id => required slugs */
    public array $requires = [];
    /** @var array<string,array<string,mixed>> "uid/lessonId" => progress */
    public array $progress = [];
    /** @var array<string,int> "uid/skillCode" => level */
    public array $levels = [];
    /** @var array<string,int> "uid/skillCode" => self rating */
    public array $ratings = [];

    public static function fromContent(): self
    {
        $repo = new self();
        $root = dirname(__DIR__, 3) . '/content';
        $tracks = [];
        foreach (json_decode((string) file_get_contents($root . '/tracks.json'), true) as $t) {
            $tracks[$t['code']] = $t;
        }
        $pillarNames = ['soloing' => 'Melodic soloing and improvisation', 'harmony' => 'Advanced chords and harmony'];
        $id = 0;
        foreach (glob($root . '/*/*.md') ?: [] as $file) {
            $r = LessonFile::parse((string) file_get_contents($file), SeedCatalog::get(), $tracks);
            $m = $r['meta'];
            $t = $tracks[$m['track']];
            $repo->lessons[$m['slug']] = [
                'id' => ++$id, 'slug' => $m['slug'], 'title' => $m['title'], 'summary' => $m['summary'], 'level' => $m['level'],
                'estimated_minutes' => $m['minutes'], 'sort_order' => $m['order'],
                'track_code' => $t['code'], 'track_name' => $t['name'], 'track_description' => $t['description'] ?? null, 'track_order' => $t['order'],
                'pillar_code' => $t['pillar'], 'pillar_name' => $pillarNames[$t['pillar']] ?? $t['pillar'],
            ];
            $repo->sections[$id] = $r['sections'];
            $repo->lessonSkills[$id] = array_merge(
                array_map(static fn (string $c): array => ['code' => $c, 'role' => 'teaches'], $m['teaches']),
                array_map(static fn (string $c): array => ['code' => $c, 'role' => 'practises'], $m['practises'])
            );
            $repo->requires[$id] = $m['requires'];
        }
        uasort($repo->lessons, static fn (array $a, array $b): int => [$a['track_order'], $a['sort_order']] <=> [$b['track_order'], $b['sort_order']]);
        return $repo;
    }

    public function catalog(): Catalog
    {
        return SeedCatalog::get();
    }

    /** @param array<string,mixed> $l */
    private function withProgress(int $userId, array $l): array
    {
        $p = $this->progress["{$userId}/{$l['id']}"] ?? null;
        return $l + [
            'status' => $p['status'] ?? null, 'sections_done' => $p['sections_done'] ?? 0, 'completed_at' => $p['completed_at'] ?? null,
            'self_rating' => $p['self_rating'] ?? null, 'self_assessment' => isset($p['answers']) ? json_encode($p['answers']) : null,
        ];
    }

    public function lessonList(int $userId): array
    {
        return array_values(array_map(fn (array $l): array => $this->withProgress($userId, $l), $this->lessons));
    }

    public function lesson(int $userId, string $slug): ?array
    {
        return isset($this->lessons[$slug]) ? $this->withProgress($userId, $this->lessons[$slug]) : null;
    }

    public function sections(int $lessonId): array
    {
        return $this->sections[$lessonId] ?? [];
    }

    public function skills(int $userId, int $lessonId): array
    {
        $out = [];
        $all = SeedReader::skills();
        foreach ($this->lessonSkills[$lessonId] ?? [] as $i => $s) {
            $out[] = ['id' => crc32($s['code']), 'code' => $s['code'], 'name' => $all[$s['code']]['name'], 'role' => $s['role'],
                'level' => $this->levels["{$userId}/{$s['code']}"] ?? 0];
        }
        return $out;
    }

    public function prerequisites(int $userId, int $lessonId): array
    {
        $out = [];
        foreach ($this->requires[$lessonId] ?? [] as $slug) {
            $l = $this->lesson($userId, $slug);
            if ($l !== null) {
                $out[] = ['slug' => $slug, 'title' => $l['title'], 'status' => $l['status']];
            }
        }
        return $out;
    }

    public function saveSections(int $userId, int $lessonId, int $sectionsDone): void
    {
        $k = "{$userId}/{$lessonId}";
        $p = $this->progress[$k] ?? ['status' => 'in_progress'];
        $p['sections_done'] = ($p['status'] ?? '') === 'completed' ? 255 : $sectionsDone;
        $this->progress[$k] = $p;
    }

    public function saveSelfAssessment(int $userId, int $lessonId, int $rating, array $answers): void
    {
        $k = "{$userId}/{$lessonId}";
        $this->progress[$k] = ['self_rating' => $rating, 'answers' => $answers] + ($this->progress[$k] ?? ['status' => 'in_progress', 'sections_done' => 0]);
    }

    public function complete(int $userId, int $lessonId, int $rating, array $answers, array $skillIds): void
    {
        $k = "{$userId}/{$lessonId}";
        $this->progress[$k] = ['status' => 'completed', 'sections_done' => 255, 'self_rating' => $rating, 'answers' => $answers,
            'completed_at' => $this->progress[$k]['completed_at'] ?? '2026-12-12 10:00:00'];
        foreach ($this->lessonSkills[$lessonId] as $s) {
            if (in_array(crc32($s['code']), $skillIds, true)) {
                $key = "{$userId}/{$s['code']}";
                $this->levels[$key] = max($this->levels[$key] ?? 0, 1);
                $this->ratings[$key] = $rating;
            }
        }
    }
}
