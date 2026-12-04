<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: what ffprobe read from an uploaded video. Null for images and for videos stored before the probe existed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_media', function (Blueprint $table) {
            if (! Schema::hasColumn('post_media', 'duration_ms')) { $table->unsignedInteger('duration_ms')->nullable()->after('size_bytes'); }
            if (! Schema::hasColumn('post_media', 'width')) { $table->unsignedSmallInteger('width')->nullable()->after('duration_ms'); }
            if (! Schema::hasColumn('post_media', 'height')) { $table->unsignedSmallInteger('height')->nullable()->after('width'); }
        });
    }

    public function down(): void
    {
        Schema::table('post_media', function (Blueprint $table) {
            foreach (['duration_ms', 'width', 'height'] as $c) { if (Schema::hasColumn('post_media', $c)) { $table->dropColumn($c); } }
        });
    }
};
