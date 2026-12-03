<?php

use Illuminate\Support\Facades\DB;

it('runs on the dedicated test account and database only', function () {
    $c = config('database.connections.mysql');
    expect($c['database'])->toBe('jobhunter_test')
        ->and($c['username'])->toBe('jh_test')
        ->and(in_array($c['host'], ['127.0.0.1', 'localhost'], true))->toBeTrue()
        ->and(DB::selectOne('select database() as d')->d)->toBe('jobhunter_test')
        ->and(DB::selectOne('select current_user() as u')->u)->toStartWith('jh_test@');
});

it('proves the test account cannot read or write the application database', function () {
    $c = config('database.connections.mysql');
    $pdo = fn (string $db) => new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$db}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    expect(fn () => $pdo('jobhunter'))->toThrow(PDOException::class, 'Access denied');

    // Even a fully-qualified cross-database statement over the legal connection is denied.
    foreach (['SELECT 1 FROM jobhunter.users LIMIT 1', 'CREATE TABLE jobhunter.isolation_probe (id INT)', 'DELETE FROM jobhunter.users'] as $sql) {
        expect(fn () => DB::statement($sql))->toThrow(\Illuminate\Database\QueryException::class);
    }
});
