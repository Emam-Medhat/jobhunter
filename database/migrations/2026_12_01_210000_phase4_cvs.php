<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cvs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('label', 120)->nullable();
            $t->string('original_name', 255);
            $t->string('storage_path', 255);          // private disk, random name, never the user's file name
            $t->string('mime', 120);
            $t->unsignedInteger('size_bytes');
            $t->char('sha256', 64);
            $t->boolean('is_default')->default(false);
            $t->string('extraction_status', 20)->default('pending'); // pending | ok | failed
            $t->longText('extracted_text')->nullable();
            $t->string('extraction_error', 255)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'version']);
            $t->index(['user_id', 'is_default']);
            $t->index(['user_id', 'sha256']);
        });
    }

    public function down(): void { Schema::dropIfExists('cvs'); }
};
