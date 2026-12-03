<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->string('city', 120)->nullable();
            $t->index('city');
            $t->index('workplace_type');
            $t->index('employment_type');
            $t->index('experience_level');
            $t->index('salary_max');
            $t->index('company_name');
            $t->index(['status', 'published_at'], 'jobs_status_published_idx');
            $t->index(['status', 'country', 'published_at'], 'jobs_status_country_published_idx');
            $t->index('company_id');
        });
        Schema::table('source_job_records', function (Blueprint $t) {
            $t->index(['source_id', 'job_id'], 'sjr_source_job_idx');
        });

        // One row per candidate and job. "applied" is only ever set by the candidate: the platform never submits applications.
        Schema::create('job_user_states', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $t->boolean('saved')->default(false);
            $t->boolean('favorite')->default(false);
            $t->timestamp('applied_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'job_id']);
            $t->index(['user_id', 'saved']);
            $t->index(['user_id', 'favorite']);
            $t->index(['user_id', 'applied_at']);
        });

        // Encrypted provider credentials entered by an admin. Values are never displayed back.
        Schema::create('source_credentials', function (Blueprint $t) {
            $t->id();
            $t->string('source_key', 50);
            $t->string('name', 50);
            $t->text('value');                       // encrypted with the application key
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['source_key', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_credentials');
        Schema::dropIfExists('job_user_states');
        Schema::table('source_job_records', fn (Blueprint $t) => $t->dropIndex('sjr_source_job_idx'));
        Schema::table('jobs', function (Blueprint $t) {
            $t->dropIndex('jobs_status_country_published_idx');
            $t->dropIndex('jobs_status_published_idx');
            foreach (['city', 'workplace_type', 'employment_type', 'experience_level', 'salary_max', 'company_name', 'company_id'] as $c) { $t->dropIndex([$c]); }
            $t->dropColumn('city');
        });
    }
};
