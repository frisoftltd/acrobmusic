<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/**
 * Chooses what to practise in each session of a day. Pure functions, no database.
 *
 * A candidate skill is an array:
 *   id, code, name, kind, pillar (code), sort_order, level 0-4, practice_count, practice_days,
 *   last_practised (Y-m-d or null), next_review_at (Y-m-d or null),
 *   chord {code,symbol,formula} | scale {code,name,formula,chord} | progression {code,name,style,tonality,steps} (by kind),
 *   lesson {slug,title,status,order,backing} | null  (the lesson to practise it from, if any).
 *
 * Every chosen item carries the reason it was chosen, in words.
 */
final class Planner
{
    /** Kinds that take turns in a pillar's main block. */
    public const LANES = [
        // Every third soloing session works on lead technique (bends, slides, legato, picking...) in the main block.
        'soloing' => [['improvisation'], ['improvisation'], ['technique']],
        'harmony' => [['chord'], ['progression']],
        'scales_modes' => [['scale', 'mode'], ['arpeggio']],
    ];

    /** Backing tracks that suit a scale, by scale code. */
    private const SCALE_BACKING = [
        'dorian' => 'dorian-vamp', 'mixolydian' => 'mixolydian-vamp', 'minor_pentatonic' => 'blues-minor',
        'minor_blues' => 'blues-12-bar', 'major_blues' => 'blues-12-bar', 'major_pentatonic' => 'pop-i-v-vi-iv', 'major' => 'i-iv-v',
    ];

    /**
     * @param array<int,array<string,mixed>> $skills candidates
     * @param array<int,string> $focus slot => pillar code
     * @param array<string,int> $mainCounts pillar code => main-block items in earlier sessions (lane rotation)
     * @param array<int,array<string,mixed>> $progressions curated progressions {code,name,style,tonality,steps}
     * @return array<int,array{focus:string,items:array<int,array<string,mixed>>}>
     */
    public static function day(array $skills, array $focus, string $today, array $mainCounts, array $progressions): array
    {
        ksort($focus);
        $used = [];        // skill ids used today
        $usedLessons = []; // lesson slugs used in a main block today
        $out = [];
        foreach ($focus as $slot => $pillar) {
            $items = [];
            $warm = self::pick(array_filter($skills, static fn (array $s): bool => $s['kind'] === 'technique'), 'warmup', $today, $used);
            if ($warm !== null) {
                $items[] = $warm;
                $used[$warm['skill_id']] = true;
            }

            $main = self::main($skills, $pillar, $today, $used, $usedLessons, $mainCounts, $progressions);
            if ($main !== null) {
                $main['backing'] ??= self::backingFor($main['skill'], $progressions);
                $items[] = self::finish($main);
                $used[$main['skill_id']] = true;
                if ($main['lesson_slug'] !== null) {
                    $usedLessons[$main['lesson_slug']] = true;
                }
                $mainCounts[$pillar] = ($mainCounts[$pillar] ?? 0) + 1;
            }

            $apply = self::apply($skills, $main, $today, $used);
            if ($apply !== null) {
                $items[] = $apply;
                $used[$apply['skill_id']] = true;
            }

            $review = self::review($skills, (int) $slot, $today, $used);
            if ($review !== null) {
                $items[] = $review;
                $used[$review['skill_id']] = true;
            }
            $out[(int) $slot] = ['focus' => $pillar, 'items' => array_values($items)];
        }
        return $out;
    }

    /**
     * Priority and reason for a skill. Higher comes first.
     *
     * @return array{0:float,1:string}
     */
    public static function score(array $s, string $today): array
    {
        $level = (int) $s['level'];
        $count = (int) $s['practice_count'];
        $days = (int) $s['practice_days'];
        $lesson = $s['lesson'] ?? null;
        $status = is_array($lesson) ? ($lesson['status'] ?? null) : null;
        $since = $s['last_practised'] !== null ? self::daysBetween((string) $s['last_practised'], $today) : null;
        $rank = is_array($lesson) && isset($lesson['order']) ? (int) $lesson['order'] : Drills::rank($s);
        $tie = min($rank, 999) / 100;

        if ($level === 4 && $s['next_review_at'] !== null && (string) $s['next_review_at'] <= $today) {
            return [100.0, 'Review due: mastered skills come back for review 30 days after they are mastered.'];
        }
        if ($status === 'in_progress' && $level < 2) {
            return [95.0 - $tie, 'You started the lesson "' . $lesson['title'] . '"; this block carries it on.'];
        }
        if ($level < 2 && $count > 0) {
            return [90.0 - $tie, sprintf(
                'On its way to Practising: %d of 3 practice items, on %d of 2 different days.',
                min($count, 3),
                min($days, 2)
            )];
        }
        if ($level === 1) {
            return [85.0 - $tie, 'Introduced by its lesson. 3 practice items on 2 different days move it to Practising.'];
        }
        if ($level === 0 && is_array($lesson)) {
            return [70.0 - $tie, 'Next lesson for this pillar: "' . $lesson['title'] . '".'];
        }
        if ($level === 0) {
            return [60.0 - $tie, 'Next new skill in the curriculum order.'];
        }
        $ago = $since === null ? '' : ' Last practised ' . ($since === 0 ? 'today' : ($since === 1 ? 'yesterday' : $since . ' days ago')) . '.';
        if ($level === 2) {
            return [40.0 + min($since ?? 30, 30) / 2 - $tie / 10, 'Practising: keep it fresh until its mastery assessment.' . $ago];
        }
        if ($level === 3) {
            return [25.0 + min($since ?? 30, 30) / 2 - $tie / 10, 'Proficient: a short refresher keeps it there.' . $ago];
        }
        return [5.0 + min($since ?? 30, 30) / 10, 'Mastered: light upkeep.' . $ago];
    }

    /**
     * Best candidate that has something to practise in the block.
     *
     * @param array<int|string,array<string,mixed>> $cands
     * @param array<int,bool> $used
     * @return array<string,mixed>|null item
     */
    private static function pick(array $cands, string $block, string $today, array $used, ?array $backing = null, ?callable $build = null): ?array
    {
        $best = null;
        foreach ($cands as $s) {
            if (isset($used[(int) $s['id']])) {
                continue;
            }
            $item = $build !== null ? $build($s) : Drills::build($s, $block, $backing);
            if ($item === null) {
                continue;
            }
            // A warm-up from an unopened lesson ranks like any new skill: the lesson itself is started in a main block.
            $fresh = $item['lesson_slug'] === null || ($block === 'warmup' && ($s['lesson']['status'] ?? null) === null);
            [$score, $reason] = self::score($fresh ? ['lesson' => null] + $s : $s, $today);
            $key = [$score, -Drills::rank($s), -(int) $s['id']];
            if ($best === null || $key > $best[0]) {
                $best = [$key, $item + ['reason' => $reason, 'skill' => $s]];
            }
        }
        return $best === null ? null : self::finish($best[1]);
    }

    private static function finish(array $item): array
    {
        $item['minutes'] = Drills::MINUTES[$item['block']];
        $item['position'] = array_search($item['block'], Drills::BLOCKS, true) + 1;
        return $item;
    }

    private static function main(array $skills, string $pillar, string $today, array $used, array $usedLessons, array $mainCounts, array $progressions): ?array
    {
        $inPillar = array_filter($skills, static fn (array $s): bool => $s['pillar'] === $pillar
            && !(is_array($s['lesson'] ?? null) && isset($usedLessons[$s['lesson']['slug']])));
        if ($pillar === 'styles') {
            $styled = array_filter($inPillar, static fn (array $s): bool => Drills::available($s, 'main'));
            if ($styled === []) {
                return self::styleFallback($skills, $today, $used);
            }
        }
        $lanes = self::LANES[$pillar] ?? null;
        if ($lanes !== null) {
            $n = count($lanes);
            $start = ($mainCounts[$pillar] ?? 0) % $n;
            for ($k = 0; $k < $n; $k++) {
                $kinds = $lanes[($start + $k) % $n];
                $pick = self::pick(array_filter($inPillar, static fn (array $s): bool => in_array($s['kind'], $kinds, true)), 'main', $today, $used);
                if ($pick !== null) {
                    return $pick;
                }
            }
        }
        return self::pick($inPillar, 'main', $today, $used);
    }

    /** With no style lessons yet: a groove on a style-tagged progression, chosen like any skill. */
    private static function styleFallback(array $skills, string $today, array $used): ?array
    {
        $cands = array_filter($skills, static fn (array $s): bool => $s['kind'] === 'progression'
            && isset(Drills::STYLE_FEEL[(string) ($s['progression']['style'] ?? '')]));
        $item = self::pick($cands, 'main', $today, $used, null, static fn (array $s): ?array => Drills::styleFallback($s));
        if ($item !== null) {
            $item['reason'] = 'Style practice on a ' . Drills::STYLE_NAMES[(string) $item['skill']['progression']['style']]
                . ' progression (style lessons take over here once they are published). ' . $item['reason'];
        }
        return $item;
    }

    private static function apply(array $skills, ?array $main, string $today, array $used): ?array
    {
        $backing = $main['backing'] ?? null;
        if ($main !== null && $main['skill']['kind'] === 'improvisation') {
            $item = Drills::build($main['skill'], 'apply', $backing);
            if ($item !== null) {
                return self::finish($item + ['reason' => 'Use what the main block practised, in music.', 'skill' => $main['skill']]);
            }
        }
        // Lesson-based soloing skills only once the lesson has been opened: the block applies what it taught.
        $cands = array_filter($skills, static fn (array $s): bool => $s['kind'] === 'improvisation'
            && (!is_array($s['lesson'] ?? null) || ($s['lesson']['status'] ?? null) !== null));
        $item = self::pick($cands, 'apply', $today, $used, $backing);
        if ($item !== null && $backing !== null) {
            $item['reason'] .= ' The backing comes from the main block, so you solo over what you just practised.';
        }
        return $item;
    }

    private static function review(array $skills, int $slot, string $today, array $used): ?array
    {
        $due = array_filter($skills, static fn (array $s): bool => (int) $s['level'] === 4 && $s['next_review_at'] !== null && (string) $s['next_review_at'] <= $today);
        $item = self::pick($due, 'review', $today, $used);
        if ($item !== null) {
            return $item;
        }
        $quiz = array_filter($skills, static fn (array $s): bool => $s['kind'] === 'ear' && Drills::quiz((string) $s['code']) !== null);
        if ($slot % 2 === 1) {
            $item = self::pick($quiz, 'review', $today, $used) ?? self::pick($quiz, 'review', $today, []);
            if ($item !== null) {
                $item['reason'] = 'Ear training every other session. ' . $item['reason'];
                return $item;
            }
        }
        // Spaced review: the skill in progress that has gone longest without practice (3+ days).
        $best = null;
        foreach ($skills as $s) {
            $level = (int) $s['level'];
            if ($level < 1 || $level > 3 || isset($used[(int) $s['id']]) || $s['last_practised'] === null) {
                continue;
            }
            $since = self::daysBetween((string) $s['last_practised'], $today);
            if ($since < 3 || !Drills::available($s, 'review')) {
                continue;
            }
            if ($best === null || [$since, -$level] > $best[0]) {
                $best = [[$since, -$level], $s];
            }
        }
        if ($best !== null) {
            $item = Drills::build($best[1], 'review');
            if ($item !== null) {
                return self::finish($item + ['skill' => $best[1], 'reason' => 'Spaced review: last practised ' . $best[0][0] . ' days ago.']);
            }
        }
        // A quiz may come back later the same day: short ear drills gain from repetition.
        $item = self::pick($quiz, 'review', $today, $used) ?? self::pick($quiz, 'review', $today, []);
        if ($item !== null) {
            $item['reason'] = 'Ear training. ' . $item['reason'];
        }
        return $item;
    }

    /**
     * A backing for a main item that has none: a progression that uses the chord, a progression that
     * suits the scale, or a one-chord vamp on the scale's own chord.
     *
     * @param array<int,array<string,mixed>> $progressions
     * @return array<string,mixed>|null
     */
    public static function backingFor(array $s, array $progressions): ?array
    {
        $kind = (string) $s['kind'];
        if (in_array($kind, ['chord', 'arpeggio'], true) && is_array($s['chord'] ?? null)) {
            $code = (string) $s['chord']['code'];
            $byOrder = [];
            foreach ($progressions as $p) {
                foreach ($p['steps'] as $step) {
                    if ((string) $step['q'] === $code) {
                        $i = array_search($p['code'], Drills::ORDER['progression'], true);
                        $byOrder[$i === false ? 999 : $i] = (string) $p['code'];
                        break;
                    }
                }
            }
            if ($byOrder !== []) {
                ksort($byOrder);
                return ['progression' => reset($byOrder), 'key' => '{key}', 'tempo' => 80];
            }
            return ['vamp' => $code, 'key' => '{key}', 'tempo' => 80];
        }
        if (in_array($kind, ['scale', 'mode'], true) && is_array($s['scale'] ?? null)) {
            $code = (string) $s['scale']['code'];
            if (isset(self::SCALE_BACKING[$code])) {
                return ['progression' => self::SCALE_BACKING[$code], 'key' => '{key}', 'tempo' => 80];
            }
            $chord = $s['scale']['chord'] ?? null;
            return is_string($chord) && $chord !== ''
                ? ['vamp' => $chord, 'key' => '{key}', 'tempo' => 80, 'scale_name' => (string) $s['scale']['name']]
                : null;
        }
        return null;
    }

    public static function daysBetween(string $from, string $to): int
    {
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($from, 0, 10), new \DateTimeZone('UTC'));
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($to, 0, 10), new \DateTimeZone('UTC'));
        if ($a === false || $b === false) {
            return 0;
        }
        return (int) round(($b->getTimestamp() - $a->getTimestamp()) / 86400);
    }
}
