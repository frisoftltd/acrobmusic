<?php

declare(strict_types=1);

/**
 * Check of the AI tutor against the real database: confirms migration 007 is applied, that an API key is set
 * (without printing it), that the theory tools spell known chords and scales correctly from the seeded tables,
 * that the learner profile tool can read a user's skills and plan, and shows this month's tutor spend.
 * With --ping it also sends one very small request to the Anthropic API (costs well under one US cent).
 * Usage: php bin/check-tutor.php <email or username> [--ping]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Modules\Tutor\AnthropicTutorClient;
use App\Modules\Tutor\PdoTutorRepository;
use App\Modules\Tutor\TheoryTools;
use App\Modules\Tutor\Toolbox;
use App\Modules\Tutor\TutorException;
use App\Modules\Tutor\UsageGuard;

$args = array_slice($argv, 1);
$ping = in_array('--ping', $args, true);
$who = strtolower(trim((string) (array_values(array_diff($args, ['--ping']))[0] ?? '')));
if ($who === '') {
    fwrite(STDERR, "Usage: php bin/check-tutor.php <email or username> [--ping]\n");
    exit(1);
}

$fail = 0;
$check = static function (bool $ok, string $what) use (&$fail): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fail += $ok ? 0 : 1;
};

try {
    $config = Config::fromFile($root . '/.env');
    $db = new Db($config);
    $pdo = $db->pdo();
    $st = $pdo->prepare('SELECT * FROM users WHERE email = :w OR username = :u');
    $st->execute(['w' => $who, 'u' => $who]);
    $user = $st->fetch();
    if ($user === false) {
        fwrite(STDERR, "No user with that email or username.\n");
        exit(1);
    }

    foreach (['tutor_conversations', 'tutor_messages', 'tutor_usage', 'tutor_drafts'] as $t) {
        $check((bool) $pdo->query("SHOW TABLES LIKE '{$t}'")->fetchColumn(), "table {$t} exists (migration 007)");
    }

    $key = (string) $config->get('ANTHROPIC_API_KEY', '');
    $check($key !== '', 'ANTHROPIC_API_KEY is set in .env (' . ($key === '' ? 'missing' : strlen($key) . ' characters, not shown') . ')');
    $model = trim((string) $config->get('ANTHROPIC_MODEL', '')) ?: 'claude-opus-5-5';
    echo "Model: {$model}, effort: " . ($config->get('TUTOR_EFFORT', 'medium') ?: 'medium') . "\n";

    $repo = new PdoTutorRepository($db);
    $theory = new TheoryTools($repo->catalog(), $repo->chordScaleOptions(), $repo->scaleInfo());
    $notes = static fn (array $r): string => implode(' ', array_column($r['tones'], 'note'));
    $check($notes($theory->chordNotes('D', 'm7')) === 'D F A C', 'Dm7 is D F A C');
    $check($notes($theory->chordNotes('Bb', '7')) === 'Bb D F Ab', 'Bb7 is Bb D F Ab');
    $check($notes($theory->chordNotes('F#', 'm7b5')) === 'F# A C E', 'F#m7b5 is F# A C E');
    $e = $theory->scaleNotes('E', 'dorian');
    $check(implode(' ', $e['notes']) === 'E F# G A B C# D', 'E Dorian is E F# G A B C# D');
    $check(str_contains((string) ($e['mode_of'] ?? ''), 'D Major'), 'E Dorian is a mode of D major');
    $check(($theory->chordNotes('D', 'm7')['scale_choices'] ?? []) !== [], 'Dm7 has scale choices from chord_scale_options');
    $p = $theory->analyzeProgression('C', 'major', ['Dm7', 'G7', 'Cmaj7']);
    $check(array_column($p['chords'], 'roman') === ['ii', 'V', 'I'], 'Dm7 G7 Cmaj7 in C is ii V I');

    $tools = new Toolbox($theory, $repo);
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    [$profile, $isError] = $tools->run('learner_profile', [], $user, null, $now);
    $check(!$isError && str_contains($profile, 'soloing'), 'learner_profile reads skills and plan for ' . $who);
    [$lessons, $isError] = $tools->run('find_lessons', ['pillar' => 'soloing'], $user, null, $now);
    $check(!$isError, 'find_lessons runs');

    $guard = UsageGuard::fromConfig($repo, $config);
    $s = $guard->summary($now);
    printf("Tutor spend this month (estimate, all users): $%.2f of $%.2f\n", $s['spent'], $s['budget']);

    if ($ping && $key !== '') {
        try {
            $r = (new AnthropicTutorClient($key, 60.0))->create([
                'model' => $model, 'max_tokens' => 64, 'effort' => 'low', 'tools' => [],
                'system' => [['type' => 'text', 'text' => 'Reply with one word.']],
                'messages' => [['role' => 'user', 'content' => 'Say ready.']],
            ]);
            $guard->record((int) $user['id'], $r['model'], $r['usage'], $now);
            $check(true, "API answered with {$r['model']} (stop: {$r['stop_reason']})");
        } catch (TutorException $ex) {
            $check(false, 'API call: ' . $ex->getMessage());
        }
    }
} catch (Throwable $ex) {
    fwrite(STDERR, 'Error: ' . $ex->getMessage() . "\n");
    exit(1);
}

echo $fail === 0 ? "All tutor checks passed.\n" : "{$fail} check(s) failed.\n";
exit($fail === 0 ? 0 : 1);
