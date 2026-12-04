<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase P1: interview records per application. Additive only: one new table. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('application_interviews')) {
            Schema::create('application_interviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('scheduled_at');
                $table->string('kind', 20)->default('video');     // phone | video | onsite | take_home
                $table->string('where', 255)->nullable();         // address, phone number or meeting link
                $table->string('interviewer', 190)->nullable();
                $table->text('notes')->nullable();
                $table->string('outcome', 20)->nullable();        // pending | passed | failed | cancelled
                $table->timestamps();
                $table->index(['application_id', 'scheduled_at']);
                $table->index(['user_id', 'scheduled_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('application_interviews');
    }
};
