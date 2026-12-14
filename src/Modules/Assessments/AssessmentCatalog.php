<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

/**
 * Which tests each skill has, as assessments rows: a theory test ("theory-<skill>") or an ear test
 * ("listen-<skill>") where QuestionBank can generate one, and a playing check ("play-<skill>") for every
 * skill. bin/sync-assessments.php writes these rows; codes never change, so attempts stay attached.
 */
final class AssessmentCatalog
{
    public const QUIZ_PASS = 80;
    public const QUIZ_PREFIX = 'theory-';
    public const EAR_PREFIX = 'listen-';
    public const PLAY_PREFIX = 'play-';

    /**
     * @param array<int,array{id:int,code:string,name:string,kind:string}> $skills
     * @return array<int,array{code:string,skill_id:int,title:string,kind:string,is_applied:bool,config:array<string,mixed>,pass_score:int}>
     */
    public static function rows(array $skills): array
    {
        $out = [];
        foreach ($skills as $s) {
            $test = QuestionBank::testKind($s);
            if ($test === 'quiz') {
                $out[] = [
                    'code' => self::QUIZ_PREFIX . $s['code'], 'skill_id' => $s['id'], 'title' => 'Theory test: ' . $s['name'], 'kind' => 'quiz',
                    'is_applied' => false, 'config' => ['questions' => QuestionBank::COUNT], 'pass_score' => self::QUIZ_PASS,
                ];
            } elseif ($test === 'ear') {
                $out[] = [
                    'code' => self::EAR_PREFIX . $s['code'], 'skill_id' => $s['id'], 'title' => 'Ear test: ' . $s['name'], 'kind' => 'ear',
                    'is_applied' => false, 'config' => ['questions' => QuestionBank::COUNT], 'pass_score' => self::QUIZ_PASS,
                ];
            }
            $out[] = [
                'code' => self::PLAY_PREFIX . $s['code'], 'skill_id' => $s['id'], 'title' => 'Playing check: ' . $s['name'], 'kind' => 'performance',
                'is_applied' => true, 'config' => ['type' => 'playing-check'], 'pass_score' => 100,
            ];
        }
        return $out;
    }

    /** Short label for a test kind. */
    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            'quiz' => 'Theory test',
            'ear' => 'Ear test',
            default => 'Playing check',
        };
    }
}
