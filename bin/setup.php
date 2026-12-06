<?php

declare(strict_types=1);

/*
 * First-time setup: creates the database, default categories and the owner account.
 *
 *   php bin/setup.php --email=you@example.com
 *   php bin/setup.php --email=you@example.com --reset-password
 *
 * The password is read from the terminal without echo, or from STDIN when piped:
 *   printf '%s' "$PASSWORD" | php bin/setup.php --email=you@example.com --password-stdin
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

use Gallery\ActivityLog;
use Gallery\Config;
use Gallery\Database;
use Gallery\Security\Auth;
use Gallery\Security\Throttle;

$options = getopt('', ['email:', 'password-stdin', 'reset-password', 'help']);
if (isset($options['help']) || !isset($options['email'])) {
    fwrite(STDOUT, "Usage: php bin/setup.php --email=you@example.com [--password-stdin] [--reset-password]\n");
    exit(isset($options['help']) ? 0 : 1);
}

$email = trim((string) $options['email']);
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "That email address does not look valid.\n");
    exit(1);
}

$readPassword = static function (string $prompt) use ($options): string {
    if (isset($options['password-stdin'])) {
        return rtrim((string) stream_get_contents(STDIN), "\r\n");
    }
    fwrite(STDOUT, $prompt);
    $hidden = stripos(PHP_OS_FAMILY, 'Windows') === false && posix_isatty_safe();
    if ($hidden) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($hidden) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return $value;
};

function posix_isatty_safe(): bool
{
    return function_exists('posix_isatty') ? posix_isatty(STDIN) : stream_isatty(STDIN);
}

$config = Config::load($root);
if (!is_file($root . '/config.php')) {
    copy($root . '/config.example.php', $root . '/config.php');
    fwrite(STDOUT, "Created config.php from config.example.php. Review site_url and mail_from.\n");
    $config = Config::load($root);
}

foreach ([$config['storage_path'], $config['originals_path'], $config['media_path']] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        fwrite(STDERR, "Could not create {$dir}\n");
        exit(1);
    }
}

$db = Database::connect($config['database_path']);
Database::migrate($db);
Database::seed($db);

$session = [];
$auth = new Auth($db, new Throttle($db), new ActivityLog($db), $session);

$existing = $db->prepare('SELECT id FROM users WHERE email = ?');
$existing->execute([$email]);
$userId = $existing->fetchColumn();
if ($userId !== false && !isset($options['reset-password'])) {
    fwrite(STDOUT, "The database is ready. An account for {$email} already exists (use --reset-password to change it).\n");
    exit(0);
}
$others = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userId === false && $others > 0) {
    fwrite(STDERR, "An owner account already exists. V1 supports one owner.\n");
    exit(1);
}

$password = $readPassword('Password (at least ' . Auth::MIN_PASSWORD_LENGTH . ' characters): ');
if (mb_strlen($password) < Auth::MIN_PASSWORD_LENGTH) {
    fwrite(STDERR, 'Use at least ' . Auth::MIN_PASSWORD_LENGTH . " characters.\n");
    exit(1);
}
if (!isset($options['password-stdin'])) {
    $repeat = $readPassword('Repeat password: ');
    if (!hash_equals($password, $repeat)) {
        fwrite(STDERR, "The passwords do not match.\n");
        exit(1);
    }
}

if ($userId === false) {
    $auth->createUser($email, $password);
    fwrite(STDOUT, "Owner account created for {$email}. Sign in at /admin.\n");
    $settings = new Gallery\Settings($db);
    if ($settings->get('contact_email') === '') {
        $settings->save(['contact_email' => $email]);
        fwrite(STDOUT, "Contact email set to {$email}. It is shown on the public site; change it in Admin → Settings → Contact.\n");
    }
} else {
    $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([Auth::hash($password), $userId]);
    $db->prepare('DELETE FROM devices WHERE user_id = ?')->execute([$userId]);
    fwrite(STDOUT, "Password reset for {$email}. All devices were signed out.\n");
}
