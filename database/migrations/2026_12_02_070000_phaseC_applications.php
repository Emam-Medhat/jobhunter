<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. Tracking is for the user's own records: nothing is ever submitted to an employer from here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('jobs')->nullOnDelete();
            $t->foreignId('cv_id')->nullable()->constrained('cvs')->nullOnDelete();
            $t->string('title', 190);
            $t->string('company_name', 190);
            $t->string('location', 190)->nullable();
            $t->string('url', 500)->nullable();
            $t->string('stage', 20)->default('wishlist');
            $t->date('applied_at')->nullable();
            $t->string('next_action', 255)->nullable();
            $t->date('next_action_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'stage']);
            $t->index(['user_id', 'next_action_at']);
            $t->unique(['user_id', 'job_id']);               // one tracked application per job per user
        });
        Schema::create('application_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('application_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);                          // created | stage_changed | note | updated
            $t->string('from_stage', 20)->nullable();
            $t->string('to_stage', 20)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['application_id', 'id']);
        });
    }

    public function down(): void { Schema::dropIfExists('application_events'); Schema::dropIfExists('applications'); }
};
