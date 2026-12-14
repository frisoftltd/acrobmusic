<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Practice\EarQuiz;
use App\Modules\Practice\WeekPlan;
use App\Modules\Progress\MasteryLevel;

/**
 * Reads the learner's own data for the last four weeks (sessions kept against the plan, focus balance,
 * exercise results over time, ear-training accuracy, skill levels and reviews) and turns it into findings
 * and suggestions, each backed by the numbers it came from. Pure: no database, no AI.
 */
final class PracticeAnalysis
{
    public const WEEKS = 4;
    /** Practice sessions finished at least this often in a row at Practising suggest an assessment. */
    public const ASSESS_AFTER = 6;

    /**
     * @param array{days_mask:int,sessions_per_day:int,session_minutes:int}|null $plan
     * @param array<string,int> $weekMasks Monday (Y-m-d) => that week's own days
     * @param array<int,array<string,mixed>> $sessions sessions from the period start to today
     * @param array<int,array<string,mixed>> $skills every skill with the learner's level
     * @param array<int,array<string,mixed>> $items items of finished sessions in the period, oldest first
     * @param array<int,array<string,mixed>> $ear ear answers counted per item in the period
     * @param array<int,array<string,mixed>> $lessons published lessons in curriculum order with the learner's status
     * @param array<string,string> $pillarNames code => name, in priority order
     * @return array<string,mixed>
     */
    public static function build(
        string $today,
        ?array $plan,
        array $weekMasks,
        ?string $firstSession,
        array $sessions,
        array $skills,
        array $items,
        array $ear,
        array $lessons,
        array $pillarNames,
    ): array {
        $start = self::periodStart($today);
        $perDay = $plan['sessions_per_day'] ?? WeekPlan::SESSIONS_PER_DAY;
        $done = array_values(array_filter($sessions, static fn (array $s): bool => $s['status'] === 'done' && $s['session_date'] >= $start));

        // Weeks: sessions finished against the sessions the plan asked for so far.
        $weeks = [];
        $planned = 0;
        $finished = 0;
        for ($w = 0; $w < self::WEEKS; $w++) {
            $monday = WeekPlan::addDays($start, 7 * $w);
            $mask = $weekMasks[$monday] ?? ($plan['days_mask'] ?? 0);
            $inWeek = array_values(array_filter($done, static fn (array $s): bool => $s['session_date'] >= $monday && $s['session_date'] <= WeekPlan::addDays($monday, 6)));
            $asked = 0;
            for ($d = 0; $d < 7; $d++) {
                $day = WeekPlan::addDays($monday, $d);
                if ($plan === null || !WeekPlan::isPlanDay($mask, $day) || $day > $today || ($firstSession !== null && $day < $firstSession) || $firstSession === null) {
                    continue;
                }
                // Today counts only with what is already done, so an unfinished today is not a miss yet.
                $asked += $day === $today ? min($perDay, count(array_filter($inWeek, static fn (array $s): bool => $s['session_date'] === $day))) : $perDay;
            }
            if ($firstSession === null || WeekPlan::addDays($monday, 6) < $firstSession) {
                continue;
            }
            $weeks[] = [
                'week_of' => $monday,
                'practice_days' => count(WeekPlan::days($mask)),
                'sessions_done' => count($inWeek),
                'sessions_planned_so_far' => $asked,
                'minutes' => array_sum(array_map(static fn (array $s): int => (int) ($s['actual_minutes'] ?? 0), $inWeek)),
            ];
            $planned += $asked;
            $finished += count($inWeek);
        }
        $kept = $planned > 0 ? (int) round(100 * min($finished, $planned) / $planned) : null;

        // Focus balance against the plan's weights.
        $byFocus = [];
        foreach ($done as $s) {
            if ($s['focus'] !== null) {
                $byFocus[(string) $s['focus']] = ($byFocus[(string) $s['focus']] ?? 0) + 1;
            }
        }
        $balance = [];
        $total = array_sum($byFocus);
        $weightSum = array_sum(array_intersect_key(WeekPlan::WEIGHTS, $pillarNames)) ?: 1.0;
        foreach ($pillarNames as $code => $name) {
            if (!isset(WeekPlan::WEIGHTS[$code])) {
                continue;
            }
            $target = WeekPlan::WEIGHTS[$code] / $weightSum;
            $balance[] = [
                'pillar' => $name, 'code' => $code, 'sessions' => $byFocus[$code] ?? 0,
                'share_percent' => $total > 0 ? (int) round(100 * ($byFocus[$code] ?? 0) / $total) : 0,
                'plan_percent' => (int) round(100 * $target),
                'expected' => round($target * $total, 1),
            ];
        }

        // Levels, reviews, skills ready for an assessment, skills introduced but never practised.
        $levels = [];
        $due = [];
        $ready = [];
        $untouched = [];
        foreach ($skills as $s) {
            $p = (string) $s['pillar'];
            if (!isset($pillarNames[$p])) {
                continue;
            }
            $label = MasteryLevel::from(max(0, min(4, (int) $s['level'])))->label();
            $levels[$p] ??= ['pillar' => $pillarNames[$p]];
            $levels[$p][$label] = ($levels[$p][$label] ?? 0) + 1;
            if ((int) $s['level'] > 0 && $s['next_review_at'] !== null && (string) $s['next_review_at'] <= $today) {
                $due[] = ['skill' => $s['name'], 'code' => $s['code']];
            }
            if ((int) $s['level'] === 2 && (int) $s['practice_count'] >= self::ASSESS_AFTER) {
                $ready[] = ['skill' => $s['name'], 'code' => $s['code'], 'practised' => (int) $s['practice_count']];
            }
            if ((int) $s['level'] === 1 && (int) $s['practice_count'] === 0) {
                $untouched[] = ['skill' => $s['name'], 'code' => $s['code']];
            }
        }

        // Exercise results over time (tempo and accuracy), and items often left unfinished.
        $series = [];
        $bySkill = [];
        foreach ($items as $i) {
            $k = (string) $i['skill_code'];
            $bySkill[$k] ??= ['skill' => $i['skill_name'], 'code' => $k, 'items' => 0, 'unfinished' => 0];
            $bySkill[$k]['items']++;
            $bySkill[$k]['unfinished'] += $i['completed'] ? 0 : 1;
            if (!in_array($i['measure'], ['bpm', 'accuracy'], true) || $i['result_value'] === null) {
                continue;
            }
            $series[$i['item_code']] ??= ['exercise' => $i['title'], 'skill' => $i['skill_name'], 'code' => $k, 'measure' => $i['measure'], 'target' => $i['target_value'], 'values' => []];
            $series[$i['item_code']]['values'][] = (float) $i['result_value'];
        }
        $trends = [];
        foreach ($series as $t) {
            $v = $t['values'];
            $first = $v[0];
            $latest = $v[count($v) - 1];
            $change = $first > 0 ? ($latest - $first) / $first : 0.0;
            $trends[] = [
                'exercise' => $t['exercise'], 'skill' => $t['skill'], 'code' => $t['code'], 'measure' => $t['measure'],
                'results' => count($v), 'first' => $first, 'latest' => $latest, 'best' => max($v), 'target' => $t['target'],
                'trend' => count($v) < 2 ? 'one result' : ($change >= 0.03 ? 'rising' : ($change <= -0.03 ? 'falling' : 'steady')),
                'reached_target' => $t['target'] !== null && max($v) >= $t['target'],
            ];
        }
        $unfinished = array_values(array_filter($bySkill, static fn (array $s): bool => $s['items'] >= 3 && $s['unfinished'] * 2 >= $s['items']));

        // Ear training accuracy per item, weakest first.
        $earOut = [];
        foreach ($ear as $e) {
            if ((int) $e['answers'] < 5) {
                continue;
            }
            $earOut[] = ['item' => self::earLabel((string) $e['exercise_type'], (string) $e['item_key']), 'answers' => (int) $e['answers'],
                'correct_percent' => (int) round(100 * (int) $e['correct'] / (int) $e['answers'])];
        }
        usort($earOut, static fn (array $a, array $b): int => [$a['correct_percent'], -$a['answers']] <=> [$b['correct_percent'], -$b['answers']]);

        // Next lessons: in progress first, then the first not started in curriculum (priority) order.
        $next = [];
        foreach ([fn (array $l): bool => $l['status'] === 'in_progress', fn (array $l): bool => $l['status'] === null || $l['status'] === 'not_started'] as $pick) {
            foreach ($lessons as $l) {
                if (count($next) < 3 && $pick($l) && !in_array($l['slug'], array_column($next, 'slug'), true)) {
                    $next[] = ['title' => $l['title'], 'slug' => $l['slug'], 'link' => '/lessons/' . $l['slug'], 'pillar' => $pillarNames[$l['pillar']] ?? $l['pillar'], 'status' => $l['status'] ?? 'not started'];
                }
            }
        }

        $a = [
            'period' => ['from' => $start, 'to' => $today],
            'has_plan' => $plan !== null,
            'plan_days' => $plan === null ? 0 : count(WeekPlan::days($plan['days_mask'])),
            'weeks' => $weeks,
            'sessions_done' => count($done),
            'sessions_planned_so_far' => $planned,
            'plan_kept_percent' => $kept,
            'minutes' => array_sum(array_column($weeks, 'minutes')),
            'focus_balance' => $balance,
            'levels' => array_values($levels),
            'reviews_due' => $due,
            'ready_for_assessment' => array_slice($ready, 0, 5),
            'introduced_not_practised' => count($untouched),
            'exercise_trends' => $trends,
            'often_unfinished' => $unfinished,
            'ear_training' => $earOut,
            'next_lessons' => $next,
        ];
        $tagged = self::taggedSuggestions($a);
        $a['suggestions'] = array_column($tagged, 1);
        $a['suggestion_tags'] = array_column($tagged, 0);
        return $a;
    }

    /** Monday of the first of the WEEKS weeks that end with the current one. */
    public static function periodStart(string $today): string
    {
        return WeekPlan::addDays(WeekPlan::weekStart($today), -7 * (self::WEEKS - 1));
    }

    /**
     * Suggestions in the order to act on them. Each one quotes the data behind it.
     *
     * @param array<string,mixed> $a
     * @return array<int,array{0:string,1:string}> [topic tag, Markdown]: plan, none, reviews, trend, assess, balance, ear, unfinished, lesson
     */
    public static function taggedSuggestions(array $a): array
    {
        $out = [];
        if (!$a['has_plan']) {
            $out[] = ['plan', 'Choose your practice days on [Practice](/practice). Everything here works better once there is a plan to measure against.'];
        }
        if ($a['sessions_done'] === 0) {
            $out[] = ['none', 'There are no finished practice sessions in the last four weeks yet. Start with today\'s first session on [Practice](/practice) and log it; the next analysis will have real numbers.'];
        } elseif ($a['plan_kept_percent'] !== null && $a['plan_kept_percent'] < 60 && $a['sessions_planned_so_far'] >= 6) {
            $out[] = ['plan', "You finished {$a['sessions_done']} of the {$a['sessions_planned_so_far']} sessions your plan asked for ({$a['plan_kept_percent']}%). A plan you keep beats a bigger one you miss: "
                . ($a['plan_days'] > WeekPlan::MIN_DAYS ? 'try ' . WeekPlan::MIN_DAYS . ' days a week, or give a busy week its own days on [Practice](/practice).' : 'give a busy week its own days on [Practice](/practice), and on a short day finish at least one session.')];
        }
        if ($a['reviews_due'] !== []) {
            $names = array_map(static fn (array $s): string => "[{$s['skill']}](/skills/{$s['code']})", array_slice($a['reviews_due'], 0, 4));
            $n = count($a['reviews_due']);
            $out[] = ['reviews', ($n === 1 ? '1 skill is' : "{$n} skills are") . ' due for review: ' . implode(', ', $names) . ($n > 4 ? ' and more' : '') . '. Reviews keep a level once it is earned, so do these first.'];
        }
        foreach ($a['exercise_trends'] as $t) {
            $unit = $t['measure'] === 'bpm' ? ' BPM' : '%';
            $fmt = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
            if ($t['trend'] === 'falling') {
                $out[] = ['trend', "**{$t['exercise']}** went from {$fmt($t['first'])}{$unit} to {$fmt($t['latest'])}{$unit}. Before pushing again, play it a few times at a level where it is clean, then build back up."];
            } elseif ($t['reached_target']) {
                $out[] = ['trend', "**{$t['exercise']}** reached its target ({$fmt($t['best'])}{$unit}, target {$fmt((float) $t['target'])}{$unit}). Take the assessment on the [{$t['skill']}](/skills/{$t['code']}) page to move the skill up."];
            } elseif ($t['target'] !== null && $t['results'] >= 2) {
                $out[] = ['trend', $t['measure'] === 'bpm'
                    ? "**{$t['exercise']}**: best {$fmt($t['best'])} BPM, target {$fmt((float) $t['target'])} BPM ({$t['trend']}). Play it a little under your best until it is clean three times in a row, then raise the metronome by about 4 BPM."
                    : "**{$t['exercise']}**: best {$fmt($t['best'])}%, target {$fmt((float) $t['target'])}% ({$t['trend']}). Slow down until you are right almost every time, then speed up."];
            }
        }
        // An exercise result already says what to do for its skill (keep building, or take the assessment).
        $covered = array_column(array_filter($a['exercise_trends'], static fn (array $t): bool => $t['target'] !== null), 'code');
        foreach ($a['ready_for_assessment'] as $s) {
            if (!in_array($s['code'], $covered, true)) {
                $out[] = ['assess', "You have practised [{$s['skill']}](/skills/{$s['code']}) {$s['practised']} times at Practising. Try its assessment to reach Proficient."];
            }
        }
        $total = array_sum(array_column($a['focus_balance'], 'sessions'));
        if ($total >= 6) {
            foreach ($a['focus_balance'] as $b) {
                if ($b['expected'] - $b['sessions'] >= 1.5) {
                    $out[] = ['balance', "{$b['pillar']} was the main focus of {$b['sessions']} of your {$total} sessions ({$b['share_percent']}%); the plan gives it {$b['plan_percent']}%. Sessions you miss move to the days left in the week, so finishing a week's last days catches it up."];
                }
            }
        }
        foreach (array_slice(array_filter($a['ear_training'], static fn (array $e): bool => $e['correct_percent'] < 75), 0, 2) as $e) {
            $out[] = ['ear', "Ear training: you get **{$e['item']}** right {$e['correct_percent']}% of the time ({$e['answers']} answers). Sing it before you answer, and compare it with a song you know that uses it."];
        }
        foreach ($a['often_unfinished'] as $s) {
            $out[] = ['unfinished', "Items for [{$s['skill']}](/skills/{$s['code']}) were left unfinished {$s['unfinished']} of {$s['items']} times. If they are too long or too hard, play a shorter part slower, and write what got in the way in the session notes."];
        }
        if ($a['next_lessons'] !== []) {
            $l = $a['next_lessons'][0];
            $out[] = ['lesson', ($l['status'] === 'in_progress' ? 'Finish the lesson ' : 'Next lesson: ') . "[{$l['title']}]({$l['link']}) ({$l['pillar']})."];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $a
     * @return string[] Markdown
     */
    public static function suggestions(array $a): array
    {
        return array_column(self::taggedSuggestions($a), 1);
    }

    public static function earLabel(string $type, string $key): string
    {
        $parts = explode(':', $key);
        if ($type === 'interval' && isset($parts[1], EarQuiz::INTERVALS[$parts[1]])) {
            return EarQuiz::INTERVALS[$parts[1]][1] . (($parts[2] ?? '') === 'desc' ? ' (descending)' : (($parts[2] ?? '') === 'asc' ? ' (ascending)' : ''));
        }
        if ($type === 'chord_quality' && isset($parts[1])) {
            return EarQuiz::qualityName($parts[1]) . ' chords';
        }
        return str_replace('_', ' ', $type) . ' ' . implode(' ', array_slice($parts, 1));
    }
}
