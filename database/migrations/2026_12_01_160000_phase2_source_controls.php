<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->unsignedInteger('max_requests_per_day')->nullable();
            $t->string('limit_basis', 12)->default('internal');   // documented = stated by the provider, internal = our own conservative choice
            $t->string('limit_note', 500)->nullable();
            $t->string('credentials_status', 20)->default('not_required'); // not_required|missing|configured
            $t->timestamp('retry_after_until')->nullable();
            $t->text('last_error')->nullable();
        });
        Schema::table('source_scan_logs', function (Blueprint $t) {
            $t->unsignedInteger('retry_after_seconds')->nullable();
        });
        Schema::table('source_job_records', function (Blueprint $t) {
            $t->timestamp('separated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sources', fn (Blueprint $t) => $t->dropColumn(['max_requests_per_day', 'limit_basis', 'limit_note', 'credentials_status', 'retry_after_until', 'last_error']));
        Schema::table('source_scan_logs', fn (Blueprint $t) => $t->dropColumn('retry_after_seconds'));
        Schema::table('source_job_records', fn (Blueprint $t) => $t->dropColumn('separated_at'));
    }
};
