<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_scan_logs', function (Blueprint $t) {
            $t->unsignedInteger('merged_count')->default(0)->after('created_count');
            $t->unsignedInteger('rejected_count')->default(0)->after('updated_count');
        });
        Schema::table('jobs', function (Blueprint $t) {
            $t->timestamp('expired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('source_scan_logs', fn (Blueprint $t) => $t->dropColumn(['merged_count', 'rejected_count']));
        Schema::table('jobs', fn (Blueprint $t) => $t->dropColumn('expired_at'));
    }
};
