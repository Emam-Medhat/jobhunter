<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only. Real scheduler run history, written by the ScheduledTask* event listeners. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_task_runs', function (Blueprint $t) {
            $t->id();
            $t->string('command', 190);
            $t->string('status', 20);                // finished | failed | skipped
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->integer('exit_code')->nullable();
            $t->string('error', 500)->nullable();    // trimmed exception message on failure
            $t->timestamp('created_at')->useCurrent();
            $t->index(['command', 'id']);
        });
    }

    public function down(): void { Schema::dropIfExists('scheduled_task_runs'); }
};
