<?php

namespace App\Livewire\Admin;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Platform usage analytics and the operational report: real aggregates from the database. */
#[Layout('layouts.app')]
class Usage extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        $d14 = now()->subDays(13)->startOfDay();

        $series = fn (string $table, string $col = 'created_at') => DB::table($table)->where($col, '>=', $d14)
            ->groupByRaw("DATE($col)")->orderByRaw("DATE($col)")
            ->selectRaw("DATE($col) d, COUNT(*) n")->pluck('n', 'd');

        return view('livewire.admin.usage', [
            'totals' => [
                'users' => DB::table('users')->count(),
                'candidates' => DB::table('users')->join('model_has_roles', fn ($j) => $j->on('model_id', '=', 'users.id')->where('model_type', \App\Models\User::class))->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->where('roles.name', 'candidate')->count(),
                'jobs' => DB::table('jobs')->whereNull('deleted_at')->count(),
                'active_jobs' => DB::table('jobs')->where('status', 'active')->whereNull('deleted_at')->count(),
                'companies' => DB::table('companies')->count(),
                'applications' => DB::table('applications')->count(),
                'cvs' => DB::table('cvs')->count(),
                'notifications_sent' => DB::table('notifications')->count(),
                'ai_calls_30d' => DB::table('ai_usage_logs')->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'applicationsByStatus' => DB::table('applications')->groupBy('stage')->selectRaw('stage, COUNT(*) n')->pluck('n', 'stage'),
            'daily' => [
                'signups' => $series('users'),
                'jobs_ingested' => $series('jobs'),
                'applications' => $series('applications'),
                'notifications' => $series('notifications'),
                'ai_calls' => $series('ai_usage_logs'),
            ],
            'since' => $d14->toDateString(),
        ]);
    }
}
