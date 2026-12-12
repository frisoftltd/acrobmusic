<?php

declare(strict_types=1);

/**
 * Imports the lessons in content/ (see docs/ARCHITECTURE.md, "Lesson engine").
 * Every file is checked first: front matter, the eight sections, skill codes, and every widget
 * against the theory engine. If any file has an error, nothing is written.
 *
 * Usage: php bin/import-content.php            check and import
 *        php bin/import-content.php --dry-run  check only
 *        php bin/import-content.php --force    rewrite lessons even when their file is unchanged
 * Exit code 1 when the content has errors.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Lessons\Catalog;
use App\Modules\Lessons\LessonImporter;

$args = array_slice($argv, 1);
$dry = in_array('--dry-run', $args, true);
$force = in_array('--force', $args, true);

try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $importer = new LessonImporter($db->pdo(), Catalog::fromDb($db), $root . '/content');
    $ok = $importer->run($dry, $force);
} catch (Throwable $e) {
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
foreach ($importer->errors as $e) {
    fwrite(STDERR, 'ERROR ' . $e . PHP_EOL);
}
foreach ($importer->log as $line) {
    echo $line, PHP_EOL;
}
echo $ok ? 'OK' : 'FAILED', PHP_EOL;
exit($ok ? 0 : 1);
