<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase MOD1: user reports and admin moderation. Additive only: one new table and a hidden_at column per content type. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_reports')) {
            Schema::create('content_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
                $table->string('type', 16);
                $table->unsignedBigInteger('target_id');
                $table->string('reason', 500);
                $table->string('status', 16)->default('open');
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('handled_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();
                $table->index(['status', 'id']);
                $table->index(['type', 'target_id']);
            });
        }

        foreach (['posts', 'post_comments', 'messages'] as $table) {
            if (! Schema::hasColumn($table, 'hidden_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->timestamp('hidden_at')->nullable());
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        foreach (['posts', 'post_comments', 'messages'] as $table) {
            if (Schema::hasColumn($table, 'hidden_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('hidden_at'));
            }
        }
    }
};
