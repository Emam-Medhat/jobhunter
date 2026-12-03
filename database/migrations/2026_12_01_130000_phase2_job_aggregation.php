<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->string('key', 50)->unique();            // remotive, remoteok, greenhouse, lever, usajobs, jooble
            $t->string('name');
            $t->string('status', 30)->default('pending_credentials')->index(); // working|pending_credentials|approval_required|unavailable
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('poll_interval_minutes')->default(360);
            $t->unsignedInteger('min_request_gap_seconds')->default(30);
            $t->string('attribution_text')->nullable();
            $t->string('terms_url', 500)->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('last_attempt_at')->nullable();
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('normalized_name')->unique();
            $t->string('website', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('company_career_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->string('board_slug', 120);
            $t->string('api_host', 120)->nullable();    // e.g. api.eu.lever.co
            $t->boolean('approved')->default(false);    // discovery only after user approval
            $t->boolean('enabled')->default(false);
            $t->timestamp('last_fetched_at')->nullable();
            $t->timestamps();
            $t->unique(['source_id', 'board_slug']);
        });

        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('normalized_title')->index();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('company_name');
            $t->string('location')->nullable();
            $t->string('country', 100)->nullable()->index();
            $t->string('workplace_type', 20)->nullable();   // remote|hybrid|onsite
            $t->string('employment_type', 30)->nullable();
            $t->unsignedInteger('salary_min')->nullable();
            $t->unsignedInteger('salary_max')->nullable();
            $t->char('salary_currency', 3)->nullable();
            $t->string('experience_level', 30)->nullable();
            $t->longText('description')->nullable();
            $t->string('application_url', 1000);
            $t->char('fingerprint', 64)->unique();          // sha256 of normalized title+company+location
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamp('first_discovered_at');
            $t->timestamp('last_seen_at')->index();
            $t->string('status', 20)->default('active')->index();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['company_id', 'normalized_title']);
            $t->fullText(['title', 'description']);
        });

        Schema::create('source_job_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 191);
            $t->string('original_url', 1000);
            $t->string('application_url', 1000)->nullable();
            $t->json('raw_payload')->nullable();
            $t->timestamp('source_published_at')->nullable();
            $t->timestamp('source_updated_at')->nullable();
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->timestamps();
            $t->unique(['source_id', 'external_id']);
        });

        Schema::create('source_scan_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->string('correlation_id', 64)->nullable();
            $t->string('outcome', 20);                       // success|failure|skipped
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->unsignedInteger('fetched_count')->default(0);
            $t->unsignedInteger('created_count')->default(0);
            $t->unsignedInteger('updated_count')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->index(['source_id', 'started_at']);
        });

        Schema::create('duplicate_detection_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $t->foreignId('source_job_record_id')->nullable()->constrained('source_job_records')->nullOnDelete();
            $t->string('decision', 20);                      // merged|new|reversed
            $t->string('reason', 100);
            $t->decimal('score', 5, 2)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['duplicate_detection_logs', 'source_scan_logs', 'source_job_records', 'jobs', 'company_career_pages', 'companies', 'sources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
