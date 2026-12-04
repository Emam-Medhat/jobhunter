<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SRC2: resumable backfill state per source, and page and expired counts per scan. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->text('backfill_cursor')->nullable();
            $t->string('backfill_state', 20)->nullable();          // in_progress | complete
            $t->unsignedInteger('backfill_pages')->default(0);
            $t->unsignedInteger('backfill_added')->default(0);
            $t->unsignedInteger('backfill_merged')->default(0);
            $t->unsignedInteger('backfill_expired')->default(0);
            $t->timestamp('backfill_started_at')->nullable();
            $t->timestamp('backfill_updated_at')->nullable();
        });
        Schema::table('source_scan_logs', function (Blueprint $t) {
            $t->unsignedInteger('pages_count')->default(0);
            $t->unsignedInteger('expired_count')->default(0);
            $t->string('mode', 20)->nullable();                     // null = normal, backfill
        });
    }

    public function down(): void
    {
        Schema::table('source_scan_logs', fn (Blueprint $t) => $t->dropColumn(['pages_count', 'expired_count', 'mode']));
        Schema::table('sources', fn (Blueprint $t) => $t->dropColumn(['backfill_cursor', 'backfill_state', 'backfill_pages', 'backfill_added', 'backfill_merged', 'backfill_expired', 'backfill_started_at', 'backfill_updated_at']));
    }
};
