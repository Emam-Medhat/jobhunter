<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_health_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('runs')->default(0);
            $t->unsignedInteger('successes')->default(0);
            $t->unsignedInteger('failures')->default(0);
            $t->unsignedInteger('rate_limited')->default(0);
            $t->unsignedInteger('fetched')->default(0);
            $t->unsignedInteger('created')->default(0);
            $t->unsignedInteger('rejected')->default(0);
            $t->timestamps();
            $t->unique(['source_id', 'day']);
        });
    }

    public function down(): void { Schema::dropIfExists('source_health_metrics'); }
};
