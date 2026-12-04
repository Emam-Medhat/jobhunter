<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase BLK1: one person blocking another. Stored one row per direction; the effect is mutual. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $t->string('reason', 200)->nullable();
            $t->timestamps();
            $t->unique(['blocker_id', 'blocked_id'], 'user_blocks_pair_unique');
            $t->index('blocked_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
    }
};
