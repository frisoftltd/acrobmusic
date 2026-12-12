<?php

declare(strict_types=1);

/**
 * Read-only check: runs every dashboard query, the query behind every pillar page and the
 * queries behind the skill pages (one sample per kind printed, every skill built) for one user
 * against the real database.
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
use App\Modules\Library\LibraryService;
use App\Modules\Library\PdoLibraryRepository;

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
    $library = new PdoLibraryRepository($db);
    $model = (new DashboardService($repo, $library))->build($user, $now);
    $report('DashboardService::build', count($model['pillars']) . ' pillars in the view model');

    // Pillar pages: every pillar.
    $service = new LibraryService($library);
    foreach ($repo->pillars() as $p) {
        $page = $service->pillarPage($uid, (string) $p['code']);
        if ($page === null) {
            throw new RuntimeException("Pillar page for {$p['code']} returned nothing");
        }
        $groups = [];
        foreach ($page['groups'] as $g) {
            $groups[] = $g['kind'] . ' ' . count($g['skills']);
        }
        $report('pillarPage ' . $p['code'], $page['skillTotal'] . ' skills; ' . ($groups === [] ? 'no groups' : implode(', ', $groups)));
    }

    // Skill pages: build every skill, so one bad row (for example a progression with an odd
    // beat count) shows up here and not in the browser; print one sample per kind.
    $skills = $db->pdo()->query('SELECT code, kind FROM skills ORDER BY kind, sort_order, code')->fetchAll();
    $samples = [];
    $built = 0;
    foreach ($skills as $sk) {
        $page = $service->skillPage($uid, (string) $sk['code']);
        if ($page === null) {
            throw new RuntimeException("Skill page for {$sk['code']} returned nothing");
        }
        $built++;
        $kind = (string) $sk['kind'];
        if (isset($samples[$kind])) {
            continue;
        }
        $d = $page['detail'];
        $extra = match ($d['type']) {
            'chord' => count($d['chips'] ?? []) . ' tones, ' . count($d['scales'] ?? []) . ' scales that fit',
            'scale' => 'steps ' . implode(' ', (array) $d['steps']) . '; ' . count($d['modes']) . ' related modes; '
                . count($d['chords']) . ' chords that fit',
            'progression' => 'numerals ' . implode(' ', array_column($d['timeline'], 'roman')) . '; ' . $d['length'],
            default => 'concept page',
        };
        $samples[$kind] = true;
        $report('skillPage ' . $sk['code'], $kind . ': ' . $extra . '; ' . count($page['lessons']) . ' lessons');
    }
    $report('skillPage (all)', "{$built} skill pages built without error");

    fwrite(STDOUT, "All {$n} checks passed for {$email}.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
