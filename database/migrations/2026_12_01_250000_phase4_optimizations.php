<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $t) {
            $t->foreignId('derived_from_cv_id')->nullable()->constrained('cvs')->nullOnDelete();
        });
        Schema::create('cv_optimizations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();   // the untouched original
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('jobs')->nullOnDelete();
            $t->string('status', 20)->default('queued');   // queued | running | ready | failed | not_configured | approved | rejected
            $t->string('provider', 30)->nullable();
            $t->string('model', 80)->nullable();
            $t->json('changes')->nullable();               // [{id, field, index, before, after, reason, warnings[], accepted}]
            $t->json('suggested_keywords')->nullable();   // suggestions only; added to a CV only when the user confirms they have the skill
            $t->string('error', 255)->nullable();
            $t->foreignId('result_cv_id')->nullable()->constrained('cvs')->nullOnDelete();
            $t->timestamps();
            $t->index(['cv_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_optimizations');
        Schema::table('cvs', function (Blueprint $t) { $t->dropConstrainedForeignId('derived_from_cv_id'); });
    }
};
