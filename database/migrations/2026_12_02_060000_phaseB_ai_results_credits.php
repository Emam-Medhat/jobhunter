<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('feature', 30);                       // ats_ai | skills_gap | interview_prep | application_assist | rerank
            $t->foreignId('cv_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('job_id')->nullable()->constrained('jobs')->nullOnDelete();
            $t->char('input_hash', 64);                      // what the answer is about: same input, same stored answer
            $t->string('status', 20)->default('queued');     // queued | running | ok | failed | not_configured
            $t->json('meta')->nullable();                    // the user's optional question, or the job ids sent for reranking
            $t->json('result')->nullable();
            $t->string('provider', 20)->nullable();
            $t->string('model', 80)->nullable();
            $t->unsignedInteger('tokens_in')->nullable();
            $t->unsignedInteger('tokens_out')->nullable();
            $t->decimal('est_cost_usd', 12, 6)->nullable();
            $t->unsignedSmallInteger('credits_charged')->default(0);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('error', 250)->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'feature', 'input_hash'], 'ai_results_reuse_idx');
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('ai_credit_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->integer('delta');                            // + grant, - charge
            $t->integer('balance_after');
            $t->string('reason', 120);
            $t->foreignId('ai_result_id')->nullable()->constrained('ai_results')->nullOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'id']);
            $t->unique('ai_result_id');                      // one charge per result, ever
        });
    }

    public function down(): void { Schema::dropIfExists('ai_credit_ledger'); Schema::dropIfExists('ai_results'); }
};
