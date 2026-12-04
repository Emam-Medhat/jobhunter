<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase PF2: recommendations written by other people, and skill endorsements. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_recommendations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $t->string('relationship', 100)->nullable();
            $t->text('body');
            // pending: written but not approved by the owner. accepted: shown on the public profile. hidden: removed by the owner.
            $t->string('status', 10)->default('pending');
            $t->timestamps();
            $t->unique(['candidate_profile_id', 'author_id']);
        });

        Schema::create('skill_endorsements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $t->foreignId('endorser_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            // Explicit short name: the generated one exceeds MySQL's 64-character identifier limit.
            $t->unique(['candidate_profile_id', 'skill_id', 'endorser_id'], 'skill_endorsements_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_endorsements');
        Schema::dropIfExists('profile_recommendations');
    }
};
