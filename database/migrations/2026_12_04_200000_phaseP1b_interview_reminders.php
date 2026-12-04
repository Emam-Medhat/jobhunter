<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase P1b: track which interviews have already had their reminder, so nobody is told twice. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_interviews', function (Blueprint $t) {
            $t->timestamp('reminded_at')->nullable()->after('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('application_interviews', function (Blueprint $t) {
            $t->dropColumn('reminded_at');
        });
    }
};
