<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** SRC1: canonical URL per source record (cross-source de-duplication), a redistribution flag, and the Jobicy and Himalayas source rows. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_job_records', function (Blueprint $t) {
            $t->string('canonical_url', 500)->nullable()->after('original_url');
            $t->index('canonical_url', 'sjr_canonical_url_idx');
        });
        Schema::table('sources', function (Blueprint $t) {
            $t->boolean('redistributable')->default(true);   // false: the provider forbids passing its jobs on (feeds, API), so our own API hides them
        });
        $now = now();
        $rows = [
            ['key' => 'jobicy', 'name' => 'Jobicy', 'attribution_text' => 'Source: Jobicy (jobicy.com)', 'terms_url' => 'https://jobicy.com/jobs-rss-feed', 'max_requests_per_day' => 4, 'limit_basis' => 'internal',
                'limit_note' => 'Jobicy allows 30 requests per second per IP and asks for caching. 4 runs a day, one page at a time, is our own conservative choice. The API only returns jobs from the last 7 days.', 'redistributable' => true],
            ['key' => 'himalayas', 'name' => 'Himalayas', 'attribution_text' => 'Source: Himalayas (himalayas.app)', 'terms_url' => 'https://himalayas.app/api', 'max_requests_per_day' => 4, 'limit_basis' => 'internal',
                'limit_note' => 'Himalayas publishes no numeric limit for keyless use ("lower limits"). 4 runs a day of at most 10 pages is our own conservative choice. Apply links stay as supplied, jobs are shown only inside this app, and expired jobs are dropped.', 'redistributable' => false],
        ];
        foreach ($rows as $r) {
            if (! DB::table('sources')->where('key', $r['key'])->exists()) {
                DB::table('sources')->insert($r + ['status' => 'pending_credentials', 'enabled' => false, 'poll_interval_minutes' => 360, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('source_job_records', fn (Blueprint $t) => $t->dropIndex('sjr_canonical_url_idx'));
    }
};
