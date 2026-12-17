<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;

/** The tutor's data access. PdoTutorRepository is the MySQL implementation. */
interface TutorRepository
{
    // ---- reference data -------------------------------------------------------------------------

    public function catalog(): Catalog;

    /** @return array<string,array<int,array{scale:string,preference:int,context:string}>> chord code => scale choices, best first */
    public function chordScaleOptions(): array;

    /** @return array<string,array{is_mode:bool,parent:?string,mode_degree:?int}> scale code => mode info */
    public function scaleInfo(): array;

    /** @return array<string,array<string,mixed>> track code => code, id, name, pillar */
    public function tracks(): array;

    // ---- the learner ----------------------------------------------------------------------------

    /** @return array<int,array{code:string,name:string,priority:int}> in priority order */
    public function pillars(): array;

    /**
     * Every skill with the user's level.
     *
     * @return array<int,array{code:string,name:string,kind:string,pillar:string,level:int,practice_count:int,last_practised_at:?string,next_review_at:?string}>
     */
    public function skills(int $userId): array;

    /**
     * Published lessons in curriculum order with the user's progress.
     *
     * @return array<int,array{slug:string,title:string,summary:?string,level:int,pillar:string,track:string,status:?string,completed_at:?string,teaches:string}>
     */
    public function lessons(int $userId): array;

    /** @return array{days_mask:int,sessions_per_day:int,session_minutes:int}|null */
    public function plan(int $userId): ?array;

    /** Practice days of one particular week, or null when it follows the usual plan. */
    public function weekMask(int $userId, string $weekStart): ?int;

    /** @return array<int,array{session_date:string,slot:?int,status:string,focus:?string,key_root:?string,actual_minutes:?int}> */
    public function sessionsBetween(int $userId, string $from, string $to): array;

    /**
     * The last finished sessions, newest first, with their reflection and each item's result and notes.
     *
     * @return array<int,array{id:int,session_date:string,focus:?string,key_root:?string,actual_minutes:?int,reflection_md:?string,items:array<int,array{title:string,skill:string,completed:int,result_value:?string,measure:string,notes:?string}>}>
     */
    public function recentPractice(int $userId, int $limit): array;

    /**
     * Every item of the user's finished sessions since a date (user's time zone), oldest first, for trends.
     *
     * @return array<int,array{session_date:string,item_code:string,title:string,skill_code:string,skill_name:string,pillar:string,measure:string,target_value:?float,result_value:?float,completed:bool}>
     */
    public function itemHistory(int $userId, string $fromDate): array;

    /**
     * Ear-training answers since a UTC time, counted per exercise type and item.
     *
     * @return array<int,array{exercise_type:string,item_key:string,answers:int,correct:int}>
     */
    public function earStats(int $userId, string $fromUtc): array;

    /** @return string|null the date (user's time zone) of the user's first practice session ever */
    public function firstSessionDate(int $userId): ?string;

    /** @return array{id:int,slug:string,title:string,summary:?string}|null a published lesson */
    public function lessonBySlug(string $slug): ?array;

    /** @return array{id:int,slug:string,title:string,summary:?string}|null a published lesson */
    public function lessonById(int $id): ?array;

    /** @return array{id:int,session_date:string,focus:?string,focus_name:?string,key_root:?string,status:string}|null one of the user's sessions */
    public function practiceSession(int $userId, int $sessionId): ?array;

    /**
     * The blocks of one practice session in order, with what was logged.
     *
     * @return array<int,array{position:int,block:string,title:string,skill:string,skill_code:string,reason:string,planned_minutes:int,completed:bool,result_value:?float,measure:string,target_value:?float}>
     */
    public function sessionItems(int $sessionId): array;

    // ---- conversations --------------------------------------------------------------------------

    /** @return array<int,array{id:int,title:string,updated_at:string}> newest first */
    public function conversations(int $userId, int $limit): array;

    /** @return array{id:int,title:string,context_type:string,context_id:?int,created_at:string}|null */
    public function conversation(int $userId, int $id): ?array;

    public function createConversation(int $userId, string $title, string $contextType, ?int $contextId): int;

    /** The newest of the user's conversations started from this lesson or session, if any. */
    public function latestConversation(int $userId, string $contextType, int $contextId): ?int;

    public function renameConversation(int $conversationId, string $title): void;

    public function deleteConversation(int $userId, int $id): bool;

    /** @return array<int,array{id:int,role:string,content:array<int,array<string,mixed>>,model:?string,stop_reason:?string,created_at:string}> oldest first */
    public function messages(int $conversationId): array;

    /** @param array<int,array<string,mixed>> $content API content blocks */
    public function addMessage(int $conversationId, string $role, array $content, ?string $model = null, ?string $stopReason = null, ?int $inputTokens = null, ?int $outputTokens = null): void;

    // ---- usage ----------------------------------------------------------------------------------

    public function addUsage(int $userId, string $dateUtc, int $input, int $output, int $cacheRead, int $cacheWrite, int $costMicroUsd): void;

    /** Estimated spend of every user from $fromUtc (inclusive) to $toUtc (exclusive), in millionths of a dollar. */
    public function costBetween(string $fromUtc, string $toUtc): int;

    /** Tokens (input, cache and output) this user used on a UTC date. */
    public function tokensOn(int $userId, string $dateUtc): int;

    // ---- draft lessons --------------------------------------------------------------------------

    /**
     * Stores a tutor-written lesson as an AI draft (lessons.source = 'ai', status = 'draft') with its
     * sections, and the lesson file it came from. Returns the tutor_drafts id.
     *
     * @param array<string,mixed> $meta parsed front matter
     * @param array<string,string> $sections kind => Markdown
     * @param string[] $draftReasons
     */
    public function saveDraft(int $userId, ?int $conversationId, int $trackId, array $meta, array $sections, string $source, array $draftReasons): int;

    /** @return array<int,array{id:int,title:string,file_slug:string,track:string,created_at:string}> newest first */
    public function drafts(int $userId): array;

    /** @return array{id:int,lesson_id:int,title:string,summary:?string,level:int,file_slug:string,track:string,track_name:string,source_md:string,draft_reasons:?string,conversation_id:?int,created_at:string,sections:array<string,string>}|null */
    public function draft(int $userId, int $id): ?array;

    public function deleteDraft(int $userId, int $id): bool;
}
