<?php

namespace App\Livewire\Admin;

use App\Models\Source;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Sources extends Component
{
    public ?string $message = null;

    public function toggle(int $id): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $source = Source::findOrFail($id);
        if (! $source->enabled) {
            if ($blocker = $source->enableBlocker()) {
                $this->message = "{$source->name} cannot be enabled: {$blocker}";

                return;
            }
        }
        $source->forceFill(['enabled' => ! $source->enabled])->save();
        AuditLogger::log($source->enabled ? 'source.enabled' : 'source.disabled', $source, ['key' => $source->key]);
        $this->message = $source->name.($source->enabled ? ' enabled.' : ' disabled.');
    }

    /** Manual run: one real fetch under the same lock, limits and 429 handling as the scheduler. It never enables the source. */
    public function runNow(int $id, \App\Services\Sources\SourceDispatcher $dispatcher, \App\Services\Sources\SourceRunner $runner): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $source = Source::findOrFail($id);
        if ($source->status === 'approval_required') { $this->message = __(':name needs written approval or official access first.', ['name' => $source->name]); return; }
        if ($source->credentials_status === 'missing') { $this->message = __(':name cannot run: credentials are missing.', ['name' => $source->name]); return; }
        $adapter = $dispatcher->adapterFor($source);
        if (! $adapter) { $this->message = __(':name has nothing to run yet (no approved board or no adapter).', ['name' => $source->name]); return; }
        if ($source->retry_after_until?->isFuture()) { $this->message = __(':name asked us to wait until :time.', ['name' => $source->name, 'time' => $source->retry_after_until->toDateTimeString()]); return; }
        if ($source->max_requests_per_day && \DB::table('source_scan_logs')->where('source_id', $source->id)->whereIn('outcome', ['success', 'failure'])->where('started_at', '>=', now()->subDay())->count() >= $source->max_requests_per_day) {
            $this->message = trans_choice(':name has reached its limit of :count run in 24 hours.|:name has reached its limit of :count runs in 24 hours.', (int) $source->max_requests_per_day, ['name' => $source->name, 'count' => $source->max_requests_per_day]); return;
        }
        $logId = $runner->run($source, $adapter, true);
        $log = $logId ? \DB::table('source_scan_logs')->find($logId) : null;
        AuditLogger::log('source.run_manual', $source, ['key' => $source->key, 'outcome' => $log->outcome ?? 'skipped']);
        if (! $log || $log->outcome === 'skipped') { $this->message = __(':name is already running or was skipped.', ['name' => $source->name]); return; }
        if ($log->outcome === 'success' && $log->fetched_count > 0 && ($log->created_count + $log->merged_count + $log->updated_count) > 0 && $source->status !== 'working') {
            $source->forceFill(['status' => 'working'])->save();   // a real fetch and a real database write
        }
        $this->message = $log->outcome === 'success'
            ? __(':name: fetched :f, added :c, duplicates :d, refreshed :u, rejected :r.', ['name' => $source->name, 'f' => $log->fetched_count, 'c' => $log->created_count, 'd' => $log->merged_count, 'u' => $log->updated_count, 'r' => $log->rejected_count])
            : __(':name run ended as :o: :e', ['name' => $source->name, 'o' => $log->outcome, 'e' => mb_substr((string) $log->error, 0, 160)]);
    }

    /** Queues one capped backfill run (Himalayas). Progress is saved after every page, so the next run continues from there. */
    public function backfill(int $id, bool $restart = false): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $source = Source::findOrFail($id);
        if ($source->key !== 'himalayas') { return; }
        if ($restart) { $source->forceFill(['backfill_state' => null])->save(); }
        if ($source->retry_after_until?->isFuture()) { $this->message = __(':name asked us to wait until :time.', ['name' => $source->name, 'time' => $source->retry_after_until->toDateTimeString()]); return; }
        AuditLogger::log('source.backfill_started', $source, ['key' => $source->key, 'restart' => $restart]);
        \App\Jobs\RunSourceBackfill::dispatch($source->id, 50);
        $this->message = __('Backfill queued: up to 50 pages, one second apart. It continues from the saved position.');
    }

    public function render()
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);

        // Credential status reflects whether the server environment actually holds the key (the key itself is never read into the page).
        foreach (['usajobs' => \App\Services\Sources\Adapters\UsaJobsAdapter::configured(), 'jooble' => \App\Services\Sources\Adapters\JoobleAdapter::configured()] as $k => $ok) {
            Source::where('key', $k)->update(['credentials_status' => $ok ? 'configured' : 'missing']);
        }

        $sources = Source::orderBy('id')->get();
        $last = [];
        $errors = [];
        foreach ($sources as $s) {
            $last[$s->id] = \DB::table('source_scan_logs')->where('source_id', $s->id)->where('outcome', '!=', 'skipped')->orderByDesc('id')->first();
            $errors[$s->id] = \DB::table('source_scan_logs')->where('source_id', $s->id)->whereIn('outcome', ['failure', 'rate_limited'])->where('started_at', '>=', now()->subDays(7))->count();
        }

        return view('livewire.admin.sources', ['sources' => $sources, 'last' => $last, 'errors' => $errors]);
    }
}
