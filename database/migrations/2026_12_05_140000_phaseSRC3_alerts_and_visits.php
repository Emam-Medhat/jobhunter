<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $t) {
            $t->boolean('saved_search_matches')->default(true);
        });
        Schema::table('saved_searches', function (Blueprint $t) {
            $t->timestamp('last_import_alert_at')->nullable();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('jobs_last_visit_at')->nullable();
            $t->timestamp('jobs_prev_visit_at')->nullable();
        });
    }

    public function down(): void {}
};
