<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase N: company watchlists. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_watches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('company_id')->constrained('companies');
            $t->timestamp('last_sent_at')->nullable();   // watermark: alerts list only jobs created after this
            $t->timestamps();
            $t->unique(['user_id', 'company_id']);
            $t->index(['company_id', 'last_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_watches');
    }
};
