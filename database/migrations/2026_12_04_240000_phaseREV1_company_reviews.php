<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase REV1: company reviews written by people who track the company or applied to one of its jobs. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('rating');          // 1..5, validated in the component
            $t->string('title', 150)->nullable();
            $t->text('body');
            $t->timestamps();
            $t->unique(['company_id', 'user_id'], 'company_reviews_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_reviews');
    }
};
