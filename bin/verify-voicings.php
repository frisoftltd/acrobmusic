<?php

declare(strict_types=1);

/**
 * Checks every stored chord voicing against its chord formula and for a playable fingering
 * (App\Theory\Voicing), then records the result: verified_at = now for rows that pass, NULL for
 * rows that fail. The pages run the same check before drawing, so a failing row is never shown.
 * Usage: php bin/verify-voicings.php        (exit code 1 when any row fails)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Theory\FretPositions;
use App\Theory\Voicing;

try {
    $pdo = (new Db(Config::fromFile($root . '/.env')))->pdo();
    $rows = $pdo->query(
        'SELECT v.id, c.code AS chord_code, c.formula, c.essential_tones, t.strings, v.code, v.voicing_system,
                v.inversion, v.root_string, v.is_movable, v.fixed_root, v.frets, v.fingers
         FROM chord_voicings v JOIN chord_types c ON c.id = v.chord_type_id JOIN tunings t ON t.id = v.tuning_id
         ORDER BY c.sort_order, v.id'
    )->fetchAll(PDO::FETCH_ASSOC);
    $ok = $pdo->prepare('UPDATE chord_voicings SET verified_at = UTC_TIMESTAMP() WHERE id = :id');
    $bad = $pdo->prepare('UPDATE chord_voicings SET verified_at = NULL WHERE id = :id');
    $failed = 0;
    $chords = [];
    foreach ($rows as $r) {
        try {
            $errors = Voicing::fromRow($r)->check((string) $r['formula'], (string) $r['essential_tones'], FretPositions::parseTuning((string) $r['strings']));
        } catch (InvalidArgumentException $e) {
            $errors = [$e->getMessage()];
        }
        if ($errors === []) {
            $ok->execute(['id' => $r['id']]);
            $chords[$r['chord_code']] = true;
        } else {
            $bad->execute(['id' => $r['id']]);
            $failed++;
            echo "FAIL {$r['chord_code']} {$r['code']}: " . implode('; ', $errors) . "\n";
        }
    }
    $types = (int) $pdo->query('SELECT COUNT(*) FROM chord_types')->fetchColumn();
    echo 'Voicings: ' . count($rows) . ' stored, ' . (count($rows) - $failed) . " pass, {$failed} fail.\n";
    echo 'Chord types with at least one verified voicing: ' . count($chords) . " of {$types}.\n";
    echo $failed === 0 ? "OK\n" : "FAILED\n";
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
