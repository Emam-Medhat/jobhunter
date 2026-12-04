<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase SRCH1: indexes behind people search. Additive only; no column changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $t) {
            $t->index('full_name', 'candidate_profiles_full_name_index');
            $t->index('current_city', 'candidate_profiles_current_city_index');
        });

        Schema::table('users', function (Blueprint $t) {
            $t->index('profile_public', 'users_profile_public_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) { $t->dropIndex('users_profile_public_index'); });
        Schema::table('candidate_profiles', function (Blueprint $t) {
            $t->dropIndex('candidate_profiles_current_city_index');
            $t->dropIndex('candidate_profiles_full_name_index');
        });
    }
};
