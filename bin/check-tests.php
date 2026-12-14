<?php

declare(strict_types=1);

/**
 * Read-only check of the tests against the real database: every skill has its tests in the assessments
 * table, and every theory and ear test generates sound questions from the database's theory data
 * (10 questions, 3 or 4 distinct options, one answer, no repeats) for 25 different seeds each.
 * With a user, it also builds that user's /tests overview and one test page without saving anything.
 * Usage: php bin/check-tests.php [email or username]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Assessments\AssessmentCatalog;
use App\Modules\Assessments\AssessmentsService;
use App\Modules\Assessments\PdoAssessmentsRepository;
use App\Modules\Assessments\QuestionBank;

$who = strtolower(trim($argv[1] ?? ''));
$fail = 0;
$check = static function (bool $ok, string $what) use (&$fail): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fail += $ok ? 0 : 1;
};

try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $repo = new PdoAssessmentsRepository($db);
    $skills = $repo->skills(0);
    $want = AssessmentCatalog::rows($skills);
    $have = [];
    foreach ($repo->assessments() as $a) {
        $have[$a['code']] = $a;
    }
    $missing = array_values(array_filter(array_column($want, 'code'), static fn (string $c): bool => !isset($have[$c])));
    $check($missing === [], count($want) . ' tests in the assessments table' . ($missing === [] ? '' : ' (missing ' . count($missing) . ', e.g. ' . $missing[0] . '; run php bin/sync-assessments.php)'));

    $bank = new QuestionBank($repo->reference());
    $tested = 0;
    $bad = [];
    $questions = 0;
    foreach ($skills as $s) {
        if (QuestionBank::testKind($s) === null) {
            continue;
        }
        $tested++;
        for ($seed = 1; $seed <= 25; $seed++) {
            try {
                $qs = $bank->generate($s, $seed * 7919);
                $problems = QuestionBank::problems($qs);
            } catch (Throwable $e) {
                $problems = [$e->getMessage()];
                $qs = [];
            }
            $questions += count($qs);
            if ($problems !== []) {
                $bad[] = "{$s['code']} seed {$seed}: " . implode('; ', $problems);
                break;
            }
        }
    }
    $check($bad === [], "{$tested} theory and ear tests generate sound questions ({$questions} questions checked)");
    foreach (array_slice($bad, 0, 10) as $b) {
        echo "     {$b}\n";
    }

    if ($who !== '') {
        $st = $db->pdo()->prepare('SELECT id, email, display_name, timezone FROM users WHERE email = :w OR username = :u');
        $st->execute(['w' => $who, 'u' => $who]);
        $user = $st->fetch();
        if ($user === false) {
            fwrite(STDERR, "No user with that email or username.\n");
            exit(1);
        }
        $service = new AssessmentsService($repo);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $hub = $service->hub($user, $now);
        $check(count($hub['pillars']) === 6, '/tests overview lists ' . count($hub['pillars']) . ' pillars, ' . $hub['counts']['passedTests'] . ' tests passed so far');
        $page = $service->testPage($user, AssessmentCatalog::QUIZ_PREFIX . 'chord-maj7', $now);
        $check($page !== null, 'test page for ' . AssessmentCatalog::QUIZ_PREFIX . 'chord-maj7 builds');
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}

echo $fail === 0 ? "All checks passed.\n" : "{$fail} check(s) failed.\n";
exit($fail === 0 ? 0 : 1);
