<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable()->after('remember_token');
            $t->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            $t->timestamp('last_login_at')->nullable();
            $t->string('status', 20)->default('active')->index();
            $t->softDeletes();
        });

        Schema::create('user_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('phone')->nullable();
            $t->string('locale', 10)->default('en');
            $t->string('timezone', 64)->default('UTC');
            $t->timestamps();
        });

        Schema::create('skills', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('slug')->unique();
            $t->string('category', 80)->nullable()->index();
            $t->timestamps();
        });

        Schema::create('languages', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('candidate_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('full_name')->nullable();
            $t->string('email')->nullable();
            $t->text('phone')->nullable();                // encrypted
            $t->string('current_country', 100)->nullable()->index();
            $t->string('current_city', 100)->nullable();
            $t->string('nationality', 100)->nullable();
            $t->string('headline')->nullable();
            $t->unsignedTinyInteger('years_of_experience')->nullable();
            $t->string('current_position')->nullable();
            $t->unsignedInteger('expected_salary')->nullable();
            $t->char('salary_currency', 3)->nullable();
            $t->string('remote_preference', 20)->nullable();   // remote|hybrid|onsite|any
            $t->string('relocation_preference', 20)->nullable(); // yes|no|maybe
            $t->text('work_authorization')->nullable();   // encrypted
            $t->boolean('requires_visa_sponsorship')->default(false);
            $t->string('english_proficiency', 20)->nullable();
            $t->string('portfolio_url', 500)->nullable();
            $t->string('github_url', 500)->nullable();
            $t->string('linkedin_url', 500)->nullable();
            $t->unsignedTinyInteger('completion_percent')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('candidate_preferences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->unique()->constrained()->cascadeOnDelete();
            $t->json('preferred_countries')->nullable();
            $t->json('preferred_cities')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_experiences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('company');
            $t->string('location')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('is_current')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['candidate_profile_id', 'start_date']);
        });

        Schema::create('candidate_educations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('institution');
            $t->string('degree')->nullable();
            $t->string('field_of_study')->nullable();
            $t->unsignedSmallInteger('start_year')->nullable();
            $t->unsignedSmallInteger('end_year')->nullable();
            $t->timestamps();
        });

        Schema::create('certifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('issuer')->nullable();
            $t->date('issued_on')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('credential_url', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_skills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $t->string('level', 20)->nullable();
            $t->unsignedTinyInteger('years')->nullable();
            $t->timestamps();
            $t->unique(['candidate_profile_id', 'skill_id']);
        });

        Schema::create('candidate_languages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('language_id')->constrained()->cascadeOnDelete();
            $t->string('proficiency', 20)->nullable();
            $t->timestamps();
            $t->unique(['candidate_profile_id', 'language_id']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 100)->index();
            $t->string('subject_type', 100)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('metadata')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('correlation_id', 64)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs','candidate_languages','candidate_skills','certifications','candidate_educations','candidate_experiences','candidate_preferences','candidate_profiles','languages','skills','user_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['two_factor_secret','two_factor_confirmed_at','last_login_at','status','deleted_at']);
        });
    }
};
