<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('candidate_preferences', function (Blueprint $t) {
            $t->json('target_titles')->nullable()->after('preferred_employment_types');
            $t->unsignedTinyInteger('target_seniority')->nullable()->after('target_titles');
            $t->string('salary_floor_period', 10)->nullable()->after('target_seniority');
        });
        Schema::table('job_matches', function (Blueprint $t) {
            $t->unsignedBigInteger('match_version')->default(1)->after('input_hash');
            $t->json('gate')->nullable()->after('match_version');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_preferences', fn (Blueprint $t) => $t->dropColumn(['target_titles', 'target_seniority', 'salary_floor_period']));
        Schema::table('job_matches', fn (Blueprint $t) => $t->dropColumn(['match_version', 'gate']));
    }
};
