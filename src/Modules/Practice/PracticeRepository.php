<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/** The practice planner's data access. PdoPracticeRepository is the MySQL implementation. */
interface PracticeRepository
{
    /** @return array{days_mask:int,sessions_per_day:int,session_minutes:int,created_at:string}|null created_at in UTC */
    public function plan(int $userId): ?array;

    public function savePlan(int $userId, int $daysMask): void;

    /** The lesson widgets' reference data (chords, scales, voicings, progressions). */
    public function catalog(): \App\Modules\Lessons\Catalog;

    /** A published lesson's section text (Markdown with widget tags), or null. */
    public function lessonSection(string $slug, string $kind): ?string;

    /** @return array<string,int> week start (Monday, Y-m-d) => practice days of that week, for weeks starting between two dates */
    public function weekMasks(int $userId, string $from, string $to): array;

    /** Sets the practice days of one week, or with null goes back to the usual days. */
    public function saveWeek(int $userId, string $weekStart, ?int $daysMask): void;

    /**
     * Deletes planned sessions on these dates that were never started (their items go with them).
     *
     * @param string[] $dates Y-m-d
     */
    public function dropUnstarted(int $userId, array $dates): void;

    /** @return array<int,array{id:int,code:string,name:string,priority:int}> in priority order */
    public function pillars(): array;

    /**
     * Every skill with the user's level and the reference row it points at.
     *
     * @return array<int,array<string,mixed>> rows: id, code, name, kind, pillar, sort_order, level, next_review_at,
     *   chord_code, chord_symbol, chord_formula, scale_code, scale_name, scale_formula, prog_code
     */
    public function skills(int $userId): array;

    /**
     * Published lessons linked to skills, with the user's progress and the Backing track section.
     *
     * @return array<int,array<string,mixed>> rows: skill_id, role, slug, title, status, lesson_order, backing_md
     */
    public function lessonLinks(int $userId): array;

    /** @return array<int,array{code:string,name:string,tonality:string,style:string,steps:array}> curated progressions */
    public function progressions(): array;

    /** @return array<string,array{code:string,symbol:string,formula:string}> by code */
    public function chordTypes(): array;

    /** @return array<string,string> scale code => the chord code it fits first (lowest preference) */
    public function scaleChords(): array;

    /**
     * Completed practice per skill.
     *
     * @return array<int,array{items:int,days:int,last:string}> skill id => counts and last local date
     */
    public function practiceBySkill(int $userId): array;

    /** @return array<string,int> pillar code => planned sessions created so far (any status) */
    public function focusCounts(int $userId): array;

    /** Distinct days that already have planned sessions, before $date (for the key of the day). */
    public function plannedDaysBefore(int $userId, string $date): int;

    /** @return array<int,array<string,mixed>> sessions on a date: id, slot, status, focus code, key_root, planned and actual minutes */
    public function sessionsOn(int $userId, string $date): array;

    /** @return array<int,array<string,mixed>> sessions between two dates (inclusive), with focus code */
    public function sessionsBetween(int $userId, string $from, string $to): array;

    /**
     * Creates the planned sessions of a day with their items.
     *
     * @param array<int,array{focus_id:int,items:array<int,array<string,mixed>>}> $sessions slot => session
     */
    public function createDay(int $userId, string $date, string $key, int $minutes, array $sessions): void;

    /** @return array<string,mixed>|null one session of the user's, with focus code and name */
    public function session(int $userId, int $sessionId): ?array;

    /** @return array<int,array<string,mixed>> items of a session with their exercise and skill */
    public function items(int $sessionId): array;

    public function startSession(int $userId, int $sessionId): void;

    /**
     * Logs a finished session and updates the skills it practised, in one transaction.
     *
     * @param array<int,array{completed:bool,minutes:int,result:?float,notes:?string,rating:?int}> $results item id => result
     * @return array<int,array{skill_id:int,name:string,before:int,after:int,items:int,days:int}> skills changed or practised
     */
    public function finishSession(int $userId, int $sessionId, array $results, ?string $reflection, string $endedUtc): array;

    /** @return string[] Y-m-d dates with a finished session */
    public function doneDates(int $userId, string $since): array;

    /** @return array<int,array{pillar:string,name:string,minutes:int}> minutes of completed items per pillar since a date */
    public function minutesByPillar(int $userId, string $since): array;

    /** @return array<int,array<string,mixed>> the last finished sessions with their item titles */
    public function recentSessions(int $userId, int $limit): array;

    /** Self-report "already solid": lifts the skill to Practising (level 2) at most. Returns the new level. */
    public function markKnown(int $userId, int $skillId): int;

    /** @param array<string,mixed> $prompt */
    public function saveEarAnswer(int $userId, string $type, string $itemKey, array $prompt, string $answer, bool $correct, ?int $ms): void;
}
