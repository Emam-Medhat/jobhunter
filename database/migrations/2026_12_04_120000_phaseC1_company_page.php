<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase C1: LinkedIn-style company page. Additive only: three nullable columns on companies.
// Followers reuse company_watches (Phase N): one follow relation, not two.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('tagline', 190)->nullable()->after('name');
            $t->json('specialties')->nullable()->after('about');
            $t->string('cover_path')->nullable()->after('logo_path');
        });

        // People and industry lookups on the company page read these two columns.
        Schema::table('candidate_experiences', function (Blueprint $t) {
            $t->index('company', 'candidate_experiences_company_index');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_experiences', function (Blueprint $t) {
            $t->dropIndex('candidate_experiences_company_index');
        });
        Schema::table('companies', function (Blueprint $t) {
            $t->dropColumn(['tagline', 'specialties', 'cover_path']);
        });
    }
};
