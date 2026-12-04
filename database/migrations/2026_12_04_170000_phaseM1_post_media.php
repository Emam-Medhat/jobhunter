<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase M1: media attached to posts, plus the per-plan storage allowance it is measured against. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('post_media')) {
            Schema::create('post_media', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('kind', 10);
                $table->string('path', 255);
                $table->string('mime', 100);
                $table->unsignedBigInteger('size_bytes');
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
                $table->index(['user_id']);
            });
        }

        if (! Schema::hasColumn('plans', 'storage_mb')) {
            Schema::table('plans', function (Blueprint $table) {
                // Provisional allowances until the user sets real ones. Storage limits, not prices.
                $table->unsignedInteger('storage_mb')->default(100)->after('max_cvs');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_media');
        if (Schema::hasColumn('plans', 'storage_mb')) {
            Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('storage_mb'));
        }
    }
};
