<?php

declare(strict_types=1);

/**
 * Writes the tests to the assessments table: a theory or ear test where the app can generate one, and a
 * playing check for every skill (AssessmentCatalog). Safe to run again: existing tests keep their ids and
 * attempts; only new ones are added and changed titles updated. Run it after adding skills.
 * Usage: php bin/sync-assessments.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Assessments\AssessmentCatalog;
use App\Modules\Assessments\PdoAssessmentsRepository;

$dry = in_array('--dry-run', $argv, true);
try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $repo = new PdoAssessmentsRepository($db);
    $rows = AssessmentCatalog::rows($repo->skills(0));
    $kinds = array_count_values(array_column($rows, 'kind'));
    printf("%d tests for %d skills: %d theory, %d ear, %d playing checks\n", count($rows), count($repo->skills(0)), $kinds['quiz'] ?? 0, $kinds['ear'] ?? 0, $kinds['performance'] ?? 0);
    if ($dry) {
        echo "Dry run: nothing written.\n";
        exit(0);
    }
    [$ins, $upd] = $repo->syncAssessments($rows);
    printf("Added %d, updated %d, unchanged %d.\n", $ins, $upd, count($rows) - $ins - $upd);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
