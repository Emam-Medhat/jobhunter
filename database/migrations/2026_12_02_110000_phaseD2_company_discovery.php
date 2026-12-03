<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase D follow-up: company discovery provenance + enrichment review queue. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('discovery_source', 20)->nullable()->after('gleif_enriched_at');  // wikidata | gleif; null = came from job ingestion
            $t->timestamp('discovered_at')->nullable();
        });

        Schema::create('company_enrichment_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('source', 20);                 // wikidata | gleif
            $t->string('reason');
            $t->json('candidates');                   // the entities that share the name, with what we know about each
            $t->string('status', 20)->default('pending');  // pending | resolved | dismissed
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_enrichment_reviews');
        Schema::table('companies', function (Blueprint $t) {
            $t->dropColumn(['discovery_source', 'discovered_at']);
        });
    }
};
