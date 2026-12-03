<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase P: identifier columns for the three keyless registries (additive only; no data touched). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('fr_siren', 9)->nullable()->unique()->after('sec_cik');    // France SIREN (annuaire-entreprises)
            $t->string('no_orgnr', 9)->nullable()->unique()->after('fr_siren');   // Norway organisasjonsnummer (Brønnøysund)
            $t->string('fi_ytunnus', 12)->nullable()->unique()->after('no_orgnr'); // Finland Business ID (PRH/YTJ)
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->dropUnique(['fr_siren']);
            $t->dropUnique(['no_orgnr']);
            $t->dropUnique(['fi_ytunnus']);
            $t->dropColumn(['fr_siren', 'no_orgnr', 'fi_ytunnus']);
        });
    }
};
