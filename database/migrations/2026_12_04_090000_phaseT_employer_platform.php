<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase T: employer platform. Additive only - new nullable columns and one new table.
 * Nothing is dropped, and existing candidate data is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->unsignedBigInteger('owner_user_id')->nullable()->index()->after('id');
            $t->text('about')->nullable();
            $t->string('logo_path')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('claimed_at')->nullable();
        });

        Schema::table('jobs', function (Blueprint $t) {
            $t->unsignedBigInteger('posted_by_user_id')->nullable()->index();
        });

        Schema::create('employer_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('role', 20)->default('owner');   // owner | recruiter
            $t->timestamps();
            $t->unique(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // Reversible in a throwaway database only; production never runs down() on real data.
        Schema::dropIfExists('employer_members');
        Schema::table('jobs', fn (Blueprint $t) => $t->dropColumn('posted_by_user_id'));
        Schema::table('companies', function (Blueprint $t) {
            $t->dropColumn(['owner_user_id', 'about', 'logo_path', 'verified_at', 'claimed_at']);
        });
    }
};
