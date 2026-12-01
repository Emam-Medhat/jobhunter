<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('job_matches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $t->foreignId('cv_id')->nullable()->constrained('cvs')->nullOnDelete();
            $t->unsignedTinyInteger('score');
            $t->json('components');                 // per-criterion score (0-100 or null when not applicable) and the weight used
            $t->json('matching_skills');
            $t->json('missing_skills');
            $t->json('strengths');
            $t->json('weaknesses');
            $t->text('explanation');
            $t->char('input_hash', 64);             // candidate data + weights that produced this row
            $t->timestamp('job_updated_at')->nullable();
            $t->timestamp('computed_at');
            $t->timestamps();
            $t->unique(['user_id', 'job_id']);
            $t->index(['user_id', 'score']);
        });
        Schema::table('candidate_preferences', function (Blueprint $t) {
            $t->json('preferred_employment_types')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidate_preferences', fn (Blueprint $t) => $t->dropColumn('preferred_employment_types'));
        Schema::dropIfExists('job_matches');
    }
};
