<?php

declare(strict_types=1);

/**
 * Creates a user, or with --reset changes the password of an existing one.
 * Run on the server:  php bin/create-user.php   |   php bin/create-user.php --reset
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Db;

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

function askHidden(string $label): string
{
    if (!stream_isatty(STDIN) || PHP_OS_FAMILY === 'Windows') {
        fwrite(STDERR, "Hidden password input needs a Linux terminal. Run this on the server.\n");
        exit(1);
    }
    fwrite(STDOUT, $label);
    shell_exec('stty -echo');
    $line = fgets(STDIN);
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
    return $line === false ? '' : rtrim($line, "\r\n");
}

$reset = in_array('--reset', $argv, true);

$email = strtolower(ask('Email: '));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
    fwrite(STDERR, "That is not a valid email address.\n");
    exit(1);
}

$displayName = '';
if (!$reset) {
    $displayName = ask('Display name: ');
    if ($displayName === '' || mb_strlen($displayName) > 100) {
        fwrite(STDERR, "Display name is required (100 characters at most).\n");
        exit(1);
    }
}

$password = askHidden('Password (12 to 72 characters): ');
if (strlen($password) < 12) {
    fwrite(STDERR, "The password must be at least 12 characters.\n");
    exit(1);
}
if (strlen($password) > 72) {
    fwrite(STDERR, "The password must be at most 72 bytes (a bcrypt limit).\n");
    exit(1);
}
if (askHidden('Repeat password: ') !== $password) {
    fwrite(STDERR, "The passwords do not match.\n");
    exit(1);
}

$pdo = (new Db(Config::fromFile($root . '/.env')))->pdo();
$hash = password_hash($password, PASSWORD_DEFAULT);

$find = $pdo->prepare('SELECT id FROM users WHERE email = :email');
$find->execute(['email' => $email]);
$existing = $find->fetchColumn();

if ($reset) {
    if ($existing === false) {
        fwrite(STDERR, "No user with that email.\n");
        exit(1);
    }
    $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
        ->execute(['h' => $hash, 'id' => $existing]);
    fwrite(STDOUT, "Password changed for {$email}.\n");
    exit(0);
}

if ($existing !== false) {
    fwrite(STDERR, "A user with that email already exists. Use --reset to change the password.\n");
    exit(1);
}

$tuning = $pdo->query('SELECT id FROM tunings WHERE is_standard = 1 AND user_id IS NULL ORDER BY id LIMIT 1')
    ->fetchColumn();

$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, timezone, default_tuning_id)
     VALUES (:email, :hash, :name, :tz, :tuning)'
)->execute([
    'email' => $email,
    'hash' => $hash,
    'name' => $displayName,
    'tz' => 'Africa/Kigali',
    'tuning' => $tuning === false ? null : $tuning,
]);
fwrite(STDOUT, "User {$email} created.\n");
