<?php

/*
 * Runs before the application boots. Refuses to start the test run unless the
 * environment points at the dedicated test database with the dedicated test account.
 * The app database ("jobhunter") and its account are never allowed here.
 */
require __DIR__.'/../vendor/autoload.php';

$env = [];
$file = __DIR__.'/../.env.testing';
if (is_file($file)) {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(ltrim($line), '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim($v, " \"'");
    }
}
// phpunit.xml <env force="true"> values win over .env.testing for the database name.
$db = getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? ($env['DB_DATABASE'] ?? null));
$user = $env['DB_USERNAME'] ?? getenv('DB_USERNAME');
$host = $env['DB_HOST'] ?? getenv('DB_HOST');
$driver = getenv('DB_CONNECTION') ?: ($env['DB_CONNECTION'] ?? null);

$problems = [];
if (! in_array($driver, ['mysql', 'mariadb'], true)) { $problems[] = 'DB_CONNECTION must be mysql or mariadb'; }
if ($db !== 'jobhunter_test') { $problems[] = 'DB_DATABASE must be exactly jobhunter_test'; }
if ($user !== 'jh_test') { $problems[] = 'DB_USERNAME must be jh_test'; }
if (! in_array($host, ['127.0.0.1', 'localhost'], true)) { $problems[] = 'DB_HOST must be local'; }

if ($problems) {
    fwrite(STDERR, "Refusing to run tests: ".implode('; ', $problems).PHP_EOL);
    exit(1);
}
