<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase D: company directory enrichment fields (Wikidata and GLEIF, both CC0). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('country', 120)->nullable()->after('website');
            $t->string('city', 120)->nullable();
            $t->string('industry', 190)->nullable();
            $t->text('description')->nullable();
            $t->unsignedInteger('employee_count')->nullable();
            $t->unsignedSmallInteger('founded_year')->nullable();
            $t->string('legal_name', 300)->nullable();
            $t->string('entity_status', 60)->nullable();
            $t->string('wikidata_qid', 20)->nullable()->unique();
            $t->timestamp('wikidata_enriched_at')->nullable();
            $t->string('lei', 20)->nullable()->unique();
            $t->timestamp('gleif_enriched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->dropUnique(['wikidata_qid']);
            $t->dropUnique(['lei']);
            $t->dropColumn(['country', 'city', 'industry', 'description', 'employee_count', 'founded_year', 'legal_name', 'entity_status', 'wikidata_qid', 'wikidata_enriched_at', 'lei', 'gleif_enriched_at']);
        });
    }
};
