<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

/** Data access for the lesson pages. Only published lessons are ever returned. */
interface LessonsRepository
{
    public function catalog(): Catalog;

    /**
     * Published lessons with their track, pillar and the user's progress, in curriculum order
     * (pillar priority, track order, lesson order).
     *
     * @return array<int,array<string,mixed>> id, slug, title, summary, level, estimated_minutes, track_code, track_name,
     *   track_description, pillar_code, pillar_name, status (null = not started), sections_done, completed_at
     */
    public function lessonList(int $userId): array;

    /** One published lesson with its track, pillar and the user's progress (same keys as lessonList, plus self_rating, self_assessment). */
    public function lesson(int $userId, string $slug): ?array;

    /** @return array<string,string> section kind => Markdown, in lesson order */
    public function sections(int $lessonId): array;

    /** @return array<int,array{id:int,code:string,name:string,role:string,level:int}> */
    public function skills(int $userId, int $lessonId): array;

    /** @return array<int,array{slug:string,title:string,status:?string}> published prerequisites only */
    public function prerequisites(int $userId, int $lessonId): array;

    /** Starts or updates the user's progress, keeping a completed lesson completed. */
    public function saveSections(int $userId, int $lessonId, int $sectionsDone): void;

    /**
     * Stores self-assessment answers without completing the lesson.
     *
     * @param array<string,mixed> $answers
     */
    public function saveSelfAssessment(int $userId, int $lessonId, int $rating, array $answers): void;

    /**
     * Completes the lesson and lifts each skill it teaches to at least level 1 (Introduced).
     * Never lowers a level and never lifts one above 1.
     *
     * @param array<string,mixed> $answers
     * @param int[] $skillIds skills the lesson teaches
     */
    public function complete(int $userId, int $lessonId, int $rating, array $answers, array $skillIds): void;
}
