<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase A2: indexes behind the admin analytics aggregates. Additive; each index is added only if it is missing. */
return new class extends Migration
{
    private array $wanted = [
        ['users', 'users_created_at_index', ['created_at']],
        ['users', 'users_email_verified_at_index', ['email_verified_at']],
        ['jobs', 'jobs_created_at_index', ['created_at']],
        ['applications', 'applications_stage_index', ['stage']],
        ['source_job_records', 'source_job_records_source_id_separated_index', ['source_id', 'separated_at']],
    ];

    public function up(): void
    {
        foreach ($this->wanted as [$table, $name, $columns]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
                continue;
            }
            Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
        }
    }

    public function down(): void
    {
        foreach ($this->wanted as [$table, $name]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
