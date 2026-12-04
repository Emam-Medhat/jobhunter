<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase N1: one more preference column for likes, comments and connection requests. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table) {
            if (! Schema::hasColumn('notification_preferences', 'social_activity')) {
                $table->boolean('social_activity')->default(true)->after('followup_reminders');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table) {
            if (Schema::hasColumn('notification_preferences', 'social_activity')) {
                $table->dropColumn('social_activity');
            }
        });
    }
};
