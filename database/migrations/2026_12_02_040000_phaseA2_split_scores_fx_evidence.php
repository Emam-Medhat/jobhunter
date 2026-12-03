<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive only. quality_score keeps its column but is recomputed with the new documented criteria by jobs:backfill-intelligence --all. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->unsignedTinyInteger('completeness_score')->nullable();
            $t->json('completeness_details')->nullable();
            $t->string('remote_eligibility_evidence', 300)->nullable();
            $t->decimal('salary_fx_rate', 14, 6)->nullable();
            $t->string('salary_fx_source', 120)->nullable();
            $t->date('salary_fx_date')->nullable();
            $t->index('completeness_score', 'jobs_completeness_idx');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->dropIndex('jobs_completeness_idx');
            $t->dropColumn(['completeness_score', 'completeness_details', 'remote_eligibility_evidence', 'salary_fx_rate', 'salary_fx_source', 'salary_fx_date']);
        });
    }
};
