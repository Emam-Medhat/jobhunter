<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase J: Global Companies Directory. Additive only: new nullable columns, new indexes, one new provenance table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('careers_url', 500)->nullable()->after('website');
            $t->string('ch_number', 20)->nullable()->unique()->after('lei');     // Companies House registration number
            $t->string('sec_cik', 12)->nullable()->unique()->after('ch_number'); // SEC EDGAR CIK
            $t->timestamp('last_verified_at')->nullable()->after('gleif_enriched_at');
            $t->index(['country']);
            $t->index(['city']);
            $t->index(['industry']);
            $t->index(['employee_count']);
        });

        Schema::create('company_source_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('source_key', 20);                 // wikidata | gleif | companies_house | sec_edgar | job_ingest
            $t->string('external_id', 60)->nullable();    // qid, LEI, CH number, CIK ...
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'source_key', 'external_id'], 'company_source_links_unique');
            $t->index(['source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_source_links');
        Schema::table('companies', function (Blueprint $t) {
            $t->dropUnique(['ch_number']);
            $t->dropUnique(['sec_cik']);
            $t->dropIndex(['country']);
            $t->dropIndex(['city']);
            $t->dropIndex(['industry']);
            $t->dropIndex(['employee_count']);
            $t->dropColumn(['careers_url', 'ch_number', 'sec_cik', 'last_verified_at']);
        });
    }
};
