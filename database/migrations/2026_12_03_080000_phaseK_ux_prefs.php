<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase K: per-user UX preferences (theme + locale). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('theme', 10)->default('system')->after('remember_token');   // light | dark | system
            $t->string('locale', 5)->default('en')->after('theme');                // en | ar
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['theme', 'locale']);
        });
    }
};
