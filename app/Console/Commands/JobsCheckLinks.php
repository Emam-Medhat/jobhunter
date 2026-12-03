<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Read-only link check for stored job postings.
 *
 * Samples postings per source, requests each original posting URL once (HEAD, falling back
 * to GET when the host refuses HEAD), and prints honest per-source counts. It never writes to
 * the jobs tables and never edits a URL. Sampling is deliberate: thousands of requests at
 * employers' sites would be abusive, so the report says exactly how many were checked.
 */
class JobsCheckLinks extends Command
{
    protected $signature = 'jobs:check-links
        {--per-source=8 : how many postings to check per source}
        {--source= : only this source key}
        {--delay=400 : milliseconds between requests}
        {--timeout=10 : per-request timeout in seconds}
        {--json= : write the full result as JSON to this path}';

    protected $description = 'Sample stored job links per source and report HTTP status counts (read-only)';

    public function handle(): int
    {
        $per = max(1, (int) $this->option('per-source'));
        $delay = max(0, (int) $this->option('delay'));
        $timeout = max(3, (int) $this->option('timeout'));

        $sources = DB::table('sources')
            ->when($this->option('source'), fn ($q, $k) => $q->where('key', $k))
            ->orderBy('id')->get(['id', 'key', 'name']);

        $report = [];
        foreach ($sources as $source) {
            $rows = DB::table('source_job_records as r')
                ->join('jobs as j', 'j.id', '=', 'r.job_id')
                ->where('r.source_id', $source->id)
                ->whereNull('j.deleted_at')
                ->orderByDesc('j.id')
                ->limit($per)
                ->get(['j.id', 'j.title', 'r.original_url', 'j.application_url']);

            if ($rows->isEmpty()) {
                continue;
            }

            $counts = ['ok' => 0, 'redirect' => 0, 'blocked' => 0, 'gone' => 0, 'error' => 0, 'unreachable' => 0];
            $details = [];
            foreach ($rows as $i => $row) {
                if ($i > 0 && $delay > 0) {
                    usleep($delay * 1000);
                }
                $url = $row->original_url ?: $row->application_url;
                [$class, $status] = $this->probe($url, $timeout);
                $counts[$class]++;
                $details[] = ['job_id' => $row->id, 'title' => $row->title, 'url' => $url, 'status' => $status, 'class' => $class];
            }

            $report[] = ['source' => $source->key, 'name' => $source->name, 'checked' => count($details), 'counts' => $counts, 'links' => $details];

            $this->line(sprintf(
                '%-12s checked=%d ok=%d redirect=%d blocked=%d gone=%d error=%d unreachable=%d',
                $source->key, count($details), $counts['ok'], $counts['redirect'], $counts['blocked'], $counts['gone'], $counts['error'], $counts['unreachable']
            ));
        }

        if (! $report) {
            $this->warn('No stored postings to check.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->table(['source', 'checked', 'ok', 'redirect', 'blocked', 'gone', 'error', 'unreachable'], array_map(fn ($r) => [
            $r['source'], $r['checked'], $r['counts']['ok'], $r['counts']['redirect'], $r['counts']['blocked'],
            $r['counts']['gone'], $r['counts']['error'], $r['counts']['unreachable'],
        ], $report));

        $total = array_sum(array_column($report, 'checked'));
        $ok = array_sum(array_map(fn ($r) => $r['counts']['ok'] + $r['counts']['redirect'], $report));
        $this->info("Sampled {$total} postings across ".count($report)." sources: {$ok} answered normally, ".($total - $ok).' did not.');

        if ($path = $this->option('json')) {
            file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->line('Full result written to '.$path);
        }

        return self::SUCCESS;
    }

    /** @return array{0:string,1:int|null} */
    private function probe(string $url, int $timeout): array
    {
        $headers = ['User-Agent' => 'GlobalJobHunter/1.0 (link check; contact: site owner)', 'Accept' => 'text/html,*/*'];

        try {
            $res = Http::withHeaders($headers)->timeout($timeout)->withOptions(['allow_redirects' => ['max' => 5]])->head($url);
            if (in_array($res->status(), [403, 405, 501], true) || $res->status() === 0) {
                $res = Http::withHeaders($headers)->timeout($timeout)->withOptions(['allow_redirects' => ['max' => 5]])->get($url);
            }
            $status = $res->status();
        } catch (\Throwable $e) {
            return ['unreachable', null];
        }

        return [match (true) {
            $status >= 200 && $status < 300 => 'ok',
            $status >= 300 && $status < 400 => 'redirect',
            in_array($status, [401, 403, 429], true) => 'blocked',
            in_array($status, [404, 410], true) => 'gone',
            default => 'error',
        }, $status];
    }
}
