<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase PF1: the profile sections that were missing - publications, awards and volunteer experience. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_publications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('publisher')->nullable();
            $t->string('url', 1000)->nullable();
            $t->date('published_on')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('issuer')->nullable();
            $t->date('awarded_on')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('candidate_volunteer_experiences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->string('organisation');
            $t->string('role')->nullable();
            $t->date('started_on')->nullable();
            $t->date('ended_on')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_volunteer_experiences');
        Schema::dropIfExists('candidate_awards');
        Schema::dropIfExists('candidate_publications');
    }
};
