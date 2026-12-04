<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public job pages: which sources may be shown to a logged-out visitor, and which may carry JobPosting structured data.
 * Read from each source's own terms on 2026-12-04 (see STATUS.md, SRC-TERMS). Structured data stays off everywhere until
 * Remote OK's and Jobicy's terms have been read for a clause about structured data, Google Jobs or feeds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            if (! Schema::hasColumn('sources', 'structured_data_allowed')) {
                $t->boolean('structured_data_allowed')->default(false)->after('redistributable');
            }
        });
        DB::table('sources')->whereIn('key', ['remotive', 'remoteok', 'himalayas', 'jobicy'])->update(['public_visible' => true]);
        DB::table('sources')->whereNotIn('key', ['remotive', 'remoteok', 'himalayas', 'jobicy'])->update(['public_visible' => false]);
        DB::table('sources')->update(['structured_data_allowed' => false]);
    }

    public function down(): void
    {
        DB::table('sources')->update(['public_visible' => false]);
        Schema::table('sources', function (Blueprint $t) { $t->dropColumn('structured_data_allowed'); });
    }
};
