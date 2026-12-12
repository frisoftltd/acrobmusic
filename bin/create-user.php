<?php

declare(strict_types=1);

/**
 * Creates a user, changes a password, or sets a username. Run on the server:
 *   php bin/create-user.php                       create a user
 *   php bin/create-user.php --reset               change the password of an existing email
 *   php bin/create-user.php --set-username <email>  set or change the username of an existing user
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;
use App\Core\Username;

const MAX_PASSWORD_TRIES = 3;

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

function askHidden(string $label): string
{
    fwrite(STDOUT, $label);
    shell_exec('stty -echo');
    $line = fgets(STDIN);
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
    return $line === false ? '' : rtrim($line, "\r\n");
}

/** Asks for a new password twice. Re-asks up to three times, then gives up. */
function askNewPassword(): string
{
    for ($try = 1; $try <= MAX_PASSWORD_TRIES; $try++) {
        $password = askHidden('Password, 12 to 72 characters (input is hidden): ');
        if (strlen($password) < 12) {
            fwrite(STDERR, "That password is too short: use at least 12 characters.\n");
            continue;
        }
        if (strlen($password) > 72) {
            fwrite(STDERR, "That password is too long: use at most 72 bytes (a bcrypt limit).\n");
            continue;
        }
        if (askHidden('Repeat password (input is hidden): ') !== $password) {
            fwrite(STDERR, "The passwords do not match.\n");
            continue;
        }
        return $password;
    }
    fail('Too many failed attempts. Nothing was changed.');
}

function askEmail(): string
{
    $email = strtolower(ask('Email: '));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
        fail('That is not a valid email address.');
    }
    return $email;
}

/** Checks the rules and that nobody else has the name. Returns the normalised name. */
function checkedUsername(PDO $pdo, string $typed, ?int $ownerId): string
{
    $name = Username::normalise($typed);
    if (!Username::isValid($name)) {
        fail('Invalid username. ' . Username::RULES);
    }
    $st = $pdo->prepare('SELECT id FROM users WHERE username = :u');
    $st->execute(['u' => $name]);
    $other = $st->fetchColumn();
    if ($other !== false && (int) $other !== $ownerId) {
        fail("The username \"{$name}\" is already taken.");
    }
    return $name;
}

if (!stream_isatty(STDIN) || PHP_OS_FAMILY === 'Windows') {
    fail('This script needs an interactive Linux terminal (the password prompt is hidden). Run it on the server.');
}

$reset = in_array('--reset', $argv, true);
$setIdx = array_search('--set-username', $argv, true);
$setUsername = $setIdx !== false;

$pdo = (new Db(Config::fromFile($root . '/.env')))->pdo();

function findUserId(PDO $pdo, string $email): int|false
{
    $st = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $st->execute(['email' => $email]);
    $id = $st->fetchColumn();
    return $id === false ? false : (int) $id;
}

// --- set or change the username of an existing user
if ($setUsername) {
    $email = strtolower(trim((string) ($argv[$setIdx + 1] ?? '')));
    if ($email === '' || str_starts_with($email, '--')) {
        fail('Usage: php bin/create-user.php --set-username <email>');
    }
    $id = findUserId($pdo, $email);
    if ($id === false) {
        fail('No user with that email.');
    }
    $name = checkedUsername($pdo, ask('New username: '), $id);
    $pdo->prepare('UPDATE users SET username = :u WHERE id = :id')->execute(['u' => $name, 'id' => $id]);
    fwrite(STDOUT, "Username for {$email} is now \"{$name}\".\n");
    exit(0);
}

// --- change a password
if ($reset) {
    $email = askEmail();
    $id = findUserId($pdo, $email);
    if ($id === false) {
        fail('No user with that email.');
    }
    $hash = password_hash(askNewPassword(), PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')->execute(['h' => $hash, 'id' => $id]);
    fwrite(STDOUT, "Password changed for {$email}.\n");
    exit(0);
}

// --- create a user
$email = askEmail();
if (findUserId($pdo, $email) !== false) {
    fail('A user with that email already exists. Use --reset to change the password.');
}

$displayName = ask('Display name: ');
if ($displayName === '' || mb_strlen($displayName) > 100) {
    fail('Display name is required (100 characters at most).');
}

$typedName = ask('Username (optional, press Enter to skip): ');
$username = $typedName === '' ? null : checkedUsername($pdo, $typedName, null);

$hash = password_hash(askNewPassword(), PASSWORD_DEFAULT);

$tuning = $pdo->query('SELECT id FROM tunings WHERE is_standard = 1 AND user_id IS NULL ORDER BY id LIMIT 1')
    ->fetchColumn();

$pdo->prepare(
    'INSERT INTO users (email, username, password_hash, display_name, timezone, default_tuning_id)
     VALUES (:email, :username, :hash, :name, :tz, :tuning)'
)->execute([
    'email' => $email,
    'username' => $username,
    'hash' => $hash,
    'name' => $displayName,
    'tz' => 'Africa/Kigali',
    'tuning' => $tuning === false ? null : $tuning,
]);
fwrite(STDOUT, "User {$email} created" . ($username === null ? '' : " (username \"{$username}\")") . ".\n");
