<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase F: market intelligence snapshots. Aggregates over our own jobs table only; no external calls. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_snapshots', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('active_jobs');
            $t->json('payload');            // overview, skills demand and salary benchmarks, computed from real rows
            $t->timestamp('computed_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_snapshots');
    }
};
