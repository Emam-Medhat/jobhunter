<?php

use Illuminate\Support\Facades\DB;

/*
 * Guards the two settings the schema depends on across engines. MySQL 8 and MariaDB 10.6+ both pass the
 * full suite; these two checks catch the silent breakages: MariaDB's old timestamp default rules, and a
 * missing FULLTEXT index that would turn job search into a LIKE scan without any error.
 */
it('sets the timestamp compatibility session variable on the connection', function () {
    $conn = config('database.connections.'.config('database.default'));
    $init = $conn['options'][PDO::MYSQL_ATTR_INIT_COMMAND] ?? null;

    expect($init)->toBe('SET SESSION explicit_defaults_for_timestamp=1');
    expect((int) DB::selectOne('select @@session.explicit_defaults_for_timestamp as v')->v)->toBe(1);
});

it('keeps the FULLTEXT index the job search matches against', function () {
    // Aliased on purpose: MySQL 8 returns information_schema column names in upper case, MariaDB in lower case.
    $rows = DB::select("select index_type as kind from information_schema.statistics where table_schema = database() and table_name = 'jobs' and index_name = 'jobs_title_description_fulltext'");

    expect($rows)->toHaveCount(2)
        ->and(strtoupper($rows[0]->kind))->toBe('FULLTEXT');
});
