<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase P3: LinkedIn-style public profile.
// Additive only: new nullable columns on users plus one new table. No existing column, index or row is changed.
// Experience / education / certification sections reuse the candidate_experiences, candidate_educations and
// certifications tables that already back the profile editor, so there is one copy of that data.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('profile_slug', 64)->nullable()->unique()->after('email');
            $t->boolean('profile_public')->default(false)->after('profile_slug');
            $t->text('profile_about')->nullable()->after('profile_public');
            $t->string('avatar_path')->nullable()->after('profile_about');
            $t->string('cover_path')->nullable()->after('avatar_path');
        });

        Schema::create('candidate_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained('candidate_profiles')->cascadeOnDelete();
            $t->string('name');
            $t->string('url', 500)->nullable();
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->index(['candidate_profile_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_projects');
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['profile_slug']);
            $t->dropColumn(['profile_slug', 'profile_public', 'profile_about', 'avatar_path', 'cover_path']);
        });
    }
};
