<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase SEO2: a per-source switch for whether its postings may be shown to signed-out visitors.
 * Off by default and additive only, so nothing becomes public by accident.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->boolean('public_visible')->default(false)->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->dropColumn('public_visible');
        });
    }
};
