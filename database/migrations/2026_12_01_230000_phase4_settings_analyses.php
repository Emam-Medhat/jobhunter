<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $t) {
            $t->string('key', 100)->primary();
            $t->json('value');
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('cv_analyses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('queued');      // queued | running | ok | failed | not_configured
            $t->string('provider', 30)->nullable();
            $t->string('model', 80)->nullable();
            $t->char('input_hash', 64);                        // hash of the (corrected) CV data + prompt version: same input is never analysed twice
            $t->json('result')->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedInteger('tokens_in')->nullable();
            $t->unsignedInteger('tokens_out')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['cv_id', 'created_at']);
            $t->index(['user_id', 'created_at']);
            $t->index(['cv_id', 'input_hash', 'status']);
        });
    }

    public function down(): void { Schema::dropIfExists('cv_analyses'); Schema::dropIfExists('app_settings'); }
};
