<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive only: new nullable columns on jobs. Source data and existing columns are untouched. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->string('remote_eligibility', 20)->nullable();          // confirmed_target | location_only | other_regions | unknown; NULL = not a remote job
            $t->string('remote_eligibility_reason', 160)->nullable();
            $t->timestamp('remote_eligibility_at')->nullable();
            $t->unsignedTinyInteger('quality_score')->nullable();      // 0-100 content completeness heuristic
            $t->json('quality_details')->nullable();
            $t->timestamp('quality_scored_at')->nullable();
            $t->string('salary_period', 10)->nullable();               // hour | month | year
            $t->string('salary_period_basis', 10)->nullable();         // stated | assumed
            $t->unsignedInteger('salary_min_usd_year')->nullable();    // ESTIMATE from a fixed rate table
            $t->unsignedInteger('salary_max_usd_year')->nullable();
            $t->timestamp('salary_normalized_at')->nullable();
            $t->index(['remote_eligibility', 'country'], 'jobs_remote_elig_country_idx');
            $t->index('quality_score', 'jobs_quality_idx');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->dropIndex('jobs_remote_elig_country_idx'); $t->dropIndex('jobs_quality_idx');
            $t->dropColumn(['remote_eligibility', 'remote_eligibility_reason', 'remote_eligibility_at', 'quality_score', 'quality_details', 'quality_scored_at', 'salary_period', 'salary_period_basis', 'salary_min_usd_year', 'salary_max_usd_year', 'salary_normalized_at']);
        });
    }
};
