<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase L: saved searches with job alerts. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('name', 80);
            $t->json('filters');                      // raw JobSearch input (q, country, city, remote, gulf_only, employment_type, experience_level, salary_min, company, source, sort)
            $t->string('frequency', 10)->default('daily');  // off | daily | weekly
            $t->timestamp('last_sent_at')->nullable();      // watermark: alerts list only jobs created after this
            $t->timestamps();
            $t->index(['user_id', 'frequency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
