<?php

declare(strict_types=1);

/**
 * Read-only check of the practice planner against the real database: confirms migrations 004 and 006 are applied,
 * builds the planner's candidates for a user (skills, levels, lessons, practice so far), plans a sample
 * practice day without saving it, and spells every backing track in all twelve keys of the day.
 * Usage: php bin/check-practice.php <email or username>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Practice\Backing;
use App\Modules\Practice\Drills;
use App\Modules\Practice\PdoPracticeRepository;
use App\Modules\Practice\Planner;
use App\Modules\Practice\PracticeService;
use App\Modules\Practice\WeekPlan;

$who = strtolower(trim($argv[1] ?? ''));
if ($who === '') {
    fwrite(STDERR, "Usage: php bin/check-practice.php <email or username>\n");
    exit(1);
}

$fail = 0;
$check = static function (bool $ok, string $what) use (&$fail): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fail += $ok ? 0 : 1;
};

try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $pdo = $db->pdo();
    $st = $pdo->prepare('SELECT id FROM users WHERE email = :w OR username = :u');
    $st->execute(['w' => $who, 'u' => $who]);
    $uid = $st->fetchColumn();
    if ($uid === false) {
        fwrite(STDERR, "No user with that email or username.\n");
        exit(1);
    }
    $uid = (int) $uid;

    $check((bool) $pdo->query("SHOW TABLES LIKE 'practice_plans'")->fetchColumn(), 'table practice_plans exists (migration 004)');
    $check((bool) $pdo->query("SHOW TABLES LIKE 'practice_weeks'")->fetchColumn(), 'table practice_weeks exists (migration 006)');
    $cols = array_column($pdo->query('SHOW COLUMNS FROM practice_sessions')->fetchAll(), 'Field');
    $check(array_diff(['slot', 'focus_pillar_id', 'key_root'], $cols) === [], 'practice_sessions has slot, focus_pillar_id, key_root');

    $repo = new PdoPracticeRepository($db);
    $service = new PracticeService($repo);
    $plan = $repo->plan($uid);
    echo 'Plan: ' . ($plan === null ? 'none yet (default Mon, Wed, Fri shown)' : implode(', ', array_map(
        static fn (int $d): string => WeekPlan::DAY_NAMES[$d],
        WeekPlan::days($plan['days_mask'])
    ))) . "\n";

    $progressions = $repo->progressions();
    $candidates = $service->candidates($uid, $progressions);
    $withLesson = count(array_filter($candidates, static fn (array $s): bool => $s['lesson'] !== null));
    $practisable = count(array_filter($candidates, static fn (array $s): bool => Drills::available($s, $s['kind'] === 'technique' ? 'warmup' : 'main')));
    echo 'Skills: ' . count($candidates) . ", with a lesson: {$withLesson}, practisable now: {$practisable}\n";
    $check($practisable > 100, 'more than 100 skills have something to practise');

    $mask = $plan['days_mask'] ?? WeekPlan::DEFAULT_MASK;
    $pillars = array_column($repo->pillars(), 'code');
    $layout = WeekPlan::layout($mask, $pillars);
    $firstDay = array_key_first($layout);
    $today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
    $day = Planner::day($candidates, $layout[$firstDay], $today, $repo->focusCounts($uid), $progressions);
    $key = Backing::keyOfDay($repo->plannedDaysBefore($uid, $today));
    $chordTypes = $repo->chordTypes();
    $progs = array_column($progressions, null, 'code');
    echo "Sample day (not saved), key of the day {$key}:\n";
    foreach ($day as $slot => $s) {
        $check(array_sum(array_column($s['items'], 'minutes')) === 30, "session {$slot} ({$s['focus']}) fills 30 minutes");
        foreach ($s['items'] as $it) {
            $b = $it['backing'] === null ? null : Backing::build($it['backing'], $key, $chordTypes, $progs);
            echo '     ' . str_pad($it['block'], 7) . ' ' . PracticeService::fill($it['title'], $key)
                . ($b !== null ? '  [' . $b['title'] . ']' : '') . "\n";
            if ($it['backing'] !== null) {
                $check($b !== null, '     backing builds');
            }
        }
    }

    $bad = [];
    foreach (Backing::KEYS as $k) {
        foreach ($progs as $code => $p) {
            if (Backing::build(['progression' => $code, 'key' => '{key}'], $k, $chordTypes, $progs) === null) {
                $bad[] = "{$code} in {$k}";
            }
        }
    }
    $check($bad === [], 'every progression spells in all 12 keys of the day' . ($bad === [] ? '' : ': ' . implode(', ', $bad)));

    $n = (int) $pdo->query("SELECT COUNT(*) FROM practice_sessions WHERE user_id = {$uid} AND status = 'done'")->fetchColumn();
    echo "Logged sessions so far: {$n}\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
echo $fail === 0 ? "All practice checks passed.\n" : "{$fail} check(s) failed.\n";
exit($fail === 0 ? 0 : 1);
