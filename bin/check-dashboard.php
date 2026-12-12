<?php

declare(strict_types=1);

/**
 * Read-only check: runs every dashboard query for one user against the real database.
 * Usage: php bin/check-dashboard.php <email>
 * Exit code 0 when every query ran, 1 with the SQL error otherwise.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Dashboard\DashboardService;
use App\Modules\Dashboard\PdoDashboardRepository;

$email = strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    fwrite(STDERR, "Usage: php bin/check-dashboard.php <email>\n");
    exit(1);
}

try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $st = $db->pdo()->prepare('SELECT id, display_name, timezone FROM users WHERE email = :email');
    $st->execute(['email' => $email]);
    $user = $st->fetch();
    if ($user === false) {
        fwrite(STDERR, "No user with that email.\n");
        exit(1);
    }
    $uid = (int) $user['id'];
    $tz = DashboardService::timezone((string) $user['timezone']);
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('now', $utc);
    $today = $now->setTimezone($tz)->format('Y-m-d');
    $since = (new DateTimeImmutable($today, $utc))->modify('-400 days')->format('Y-m-d');
    $from = (new DateTimeImmutable($today, $utc))->modify('-6 days')->format('Y-m-d');
    $earSince = $now->modify('-30 days')->format('Y-m-d H:i:s');

    $repo = new PdoDashboardRepository($db);
    $n = 0;
    $report = static function (string $name, string $summary) use (&$n): void {
        $n++;
        printf("%2d. %-28s %s\n", $n, $name, $summary);
    };

    $rows = $repo->pillars();
    $report('pillars', count($rows) . ' rows: ' . implode(', ', array_column($rows, 'code')));

    $rows = $repo->skillLevelCounts($uid);
    $report('skillLevelCounts', count($rows) . ' rows, ' . array_sum(array_column($rows, 'n')) . ' skills');

    $rows = $repo->publishedLessonsPerPillar();
    $report('publishedLessonsPerPillar', count($rows) . ' rows, ' . array_sum(array_column($rows, 'n')) . ' lessons');

    $rows = $repo->completedLessonsPerPillar($uid);
    $report('completedLessonsPerPillar', count($rows) . ' rows, ' . array_sum(array_column($rows, 'n')) . ' lessons');

    $rows = $repo->lessonsInProgress($uid);
    $report('lessonsInProgress', count($rows) . ' rows');

    $days = $repo->practiceDays($uid, $since);
    $report('practiceDays', count($days) . ' days' . ($days === [] ? '' : ', latest ' . $days[0]));

    $t = $repo->practiceTotals($uid, $from, $today);
    $report('practiceTotals (7 days)', "{$t['sessions']} sessions, {$t['minutes']} minutes");

    $rows = $repo->reviewsDue($uid, $today);
    $report('reviewsDue', count($rows) . ' rows');

    $rows = $repo->recentAssessments($uid);
    $report('recentAssessments', count($rows) . ' rows');

    $rows = $repo->earTraining($uid, $earSince);
    $report('earTraining (30 days)', count($rows) . ' rows, ' . array_sum(array_column($rows, 'answered')) . ' answers');

    $c = $repo->referenceCounts();
    $report('referenceCounts', "{$c['chord_types']} chord types, {$c['scale_types']} scales, {$c['progressions']} progressions, {$c['tunings']} tunings");

    // Finally build the whole page model, so the service code is exercised too.
    $model = (new DashboardService($repo))->build($user, $now);
    $report('DashboardService::build', count($model['pillars']) . ' pillars in the view model');

    fwrite(STDOUT, "All {$n} checks passed for {$email}.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
