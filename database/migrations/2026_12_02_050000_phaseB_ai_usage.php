<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only. Stores counts and timings, never prompts, CV text or keys. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('feature', 40);                       // cv_analysis | cv_optimize | check | ...
            $t->string('provider', 20);
            $t->string('model', 80)->nullable();
            $t->string('outcome', 20);                       // ok | failed
            $t->string('error_kind', 20)->nullable();        // rate_limited | transient | permanent | invalid_output | not_configured
            $t->unsignedTinyInteger('attempt')->default(1);  // position in the fallback chain
            $t->boolean('fallback')->default(false);         // true when an earlier provider in the chain failed first
            $t->unsignedInteger('tokens_in')->nullable();
            $t->unsignedInteger('tokens_out')->nullable();
            $t->unsignedInteger('latency_ms')->nullable();
            $t->decimal('est_cost_usd', 12, 6)->nullable();  // null when no price is set for the provider
            $t->timestamp('created_at')->useCurrent();
            $t->index(['created_at', 'provider']);
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void { Schema::dropIfExists('ai_usage_logs'); }
};
