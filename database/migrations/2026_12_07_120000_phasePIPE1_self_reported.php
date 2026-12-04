<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: when the candidate pressed "Mark as applied" on this job. NULL means they never did. It is the candidate's own report, never a receipt. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'marked_applied_at')) { $table->timestamp('marked_applied_at')->nullable(); }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'marked_applied_at')) { $table->dropColumn('marked_applied_at'); }
        });
    }
};
