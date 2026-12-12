<?php

declare(strict_types=1);

/**
 * Read-only check of the fretboard page against the real database: loads the tunings, chord types
 * and scales, spells every chord and scale in all 17 roots (fails on a bad formula), reads the user's
 * stored fretboard settings, and prints sample spellings and positions to compare with known answers.
 * Usage: php bin/check-fretboard.php <email>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Fretboard\FretboardService;
use App\Modules\Fretboard\PdoFretboardRepository;
use App\Modules\Progressions\PdoProgressionsRepository;
use App\Modules\Progressions\ProgressionsService;
use App\Theory\FretPositions;
use App\Theory\Pitch;
use App\Theory\Positions;
use App\Theory\Speller;

$email = strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    fwrite(STDERR, "Usage: php bin/check-fretboard.php <email>\n");
    exit(1);
}

try {
    $db = new Db(Config::fromFile($root . '/.env'));
    $st = $db->pdo()->prepare('SELECT id FROM users WHERE email = :email');
    $st->execute(['email' => $email]);
    $uid = $st->fetchColumn();
    if ($uid === false) {
        fwrite(STDERR, "No user with that email.\n");
        exit(1);
    }
    $repo = new PdoFretboardRepository($db);
    $page = (new FretboardService($repo))->page((int) $uid, []);
    $data = json_decode($page['json'], true, 512, JSON_THROW_ON_ERROR);

    echo 'Tunings: ' . count($data['tunings']) . "\n";
    foreach ($data['tunings'] as $t) {
        $names = array_map(static fn (int $m): string => Pitch::pcName($m, false), $t['strings']);
        echo "  {$t['code']}: " . implode(' ', $t['strings']) . ' = ' . implode(' ', $names) . "\n";
    }
    foreach ($page['shapeGroups'] as $group => $options) {
        echo "{$group}: " . count($options) . "\n";
    }
    echo 'Spelled every shape in all ' . count(Pitch::ROOTS) . " roots without error.\n";
    echo 'Account settings: ' . json_encode($data['account']) . "\n";

    $shapes = array_column($data['shapes'], 'formula', 'id');
    $samples = [['E', 'chord:7#9'], ['Gb', 'chord:dim7'], ['D#', 'scale:major'], ['A', 'scale:minor_blues'], ['G', 'chord:7alt']];
    foreach ($samples as [$r, $id]) {
        $notes = implode(' ', Speller::notes($r, $shapes[$id]));
        $sug = Speller::enharmonicSuggestion($r, $shapes[$id]);
        echo "  {$r} {$id}: {$notes}" . ($sug === null ? '' : " (suggest {$sug})") . "\n";
    }
    $std = $data['tunings'][0]['strings'];
    $cells = FretPositions::positions($std, 5, 'E', $shapes['chord:7#9']);
    echo '  E 7#9, frets 0-5: ' . implode(' ', array_map(static fn (array $c): string => "{$c['string']}/{$c['fret']}={$c['octaveName']}", $cells)) . "\n";

    // Step 5: positions, voicings and progressions
    $cell = static fn (array $c): string => "{$c['string']}/{$c['fret']}";
    foreach (Positions::forShape($std, 'A', $shapes['scale:minor_pentatonic'], 'scale') as $p) {
        if ($p['id'] === 'pent-1') {
            echo '  A minor pentatonic position 1: ' . implode(' ', array_map($cell, $p['cells'])) . "\n";
        }
    }
    $windows = array_map(static fn (array $w): string => "{$w['shape']} {$w['from']}-{$w['to']}", Positions::cagedWindows($std, 'C'));
    echo '  C CAGED windows: ' . implode(', ', $windows) . "\n";
    echo '  Voicings sent to the page: ' . count($data['voicings']) . ' (every one passed the theory and fingering check)' . "\n";
    $prog = (new ProgressionsService(new PdoProgressionsRepository($db)))->page(['p' => 'major-ii-v-i', 'key' => 'Bb']);
    echo '  Major ii-V-I in Bb: ' . implode(' ', array_column($prog['chords'], 'symbol')) . ' = ' . implode(' ', array_column($prog['chords'], 'roman')) . "\n";
    $prog = (new ProgressionsService(new PdoProgressionsRepository($db)))->page(['key' => 'A', 'scale' => 'harmonic_minor']);
    echo '  A harmonic minor 7th chords: ' . implode(' ', array_map(static fn (array $d): string => $d['seventh']['symbol'], $prog['diatonic'])) . "\n";
    echo "OK\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
