<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cv_parsed', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cv_id')->unique()->constrained('cvs')->cascadeOnDelete();
            $t->json('data');                       // validated structure, see CvData
            $t->string('parser_version', 20);
            $t->boolean('user_corrected')->default(false);
            $t->timestamp('corrected_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('cv_parsed'); }
};
