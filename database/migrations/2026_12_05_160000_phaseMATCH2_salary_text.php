<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive: salary figures read from the posting TEXT, kept apart from the source's own salary_min/max/currency.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->unsignedInteger('salary_text_min')->nullable();
            $t->unsignedInteger('salary_text_max')->nullable();
            $t->char('salary_text_currency', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->dropColumn(['salary_text_min', 'salary_text_max', 'salary_text_currency']);
        });
    }
};
