<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_scan_logs', function (Blueprint $t) {
            $t->foreignId('company_career_page_id')->nullable()->after('source_id')->constrained('company_career_pages')->nullOnDelete();
            $t->unsignedInteger('failed_count')->default(0)->after('rejected_count');
        });
    }

    public function down(): void
    {
        Schema::table('source_scan_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('company_career_page_id');
            $t->dropColumn('failed_count');
        });
    }
};
