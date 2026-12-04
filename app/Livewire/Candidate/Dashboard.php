<?php

namespace App\Livewire\Candidate;

use App\Models\Application;
use App\Models\ApplicationInterview;
use App\Models\Cv;
use App\Models\CvAnalysis;
use App\Models\JobMatch;
use App\Models\JobUserState;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render()
    {
        $user = Auth::user();
        $profile = $user->candidateProfile;
        $uid = $user->id;
        $cvs = Cv::where('user_id', $uid)->orderByDesc('is_default')->orderByDesc('id')->limit(10)->get();
        $default = $cvs->firstWhere('is_default', true) ?? $cvs->first();
        $history = CvAnalysis::where('user_id', $uid)->orderByDesc('id')->limit(10)->get();
        $latest = $history->firstWhere('status', 'ok');
        $matches = JobMatch::where('user_id', $uid)->with('job:id,title,company_name,location')->orderByDesc('score')->limit(5)->get();
        $missing = JobMatch::where('user_id', $uid)->where('score', '>=', 40)->orderByDesc('score')->limit(50)->pluck('missing_skills')
            ->flatten()->countBy()->sortDesc()->take(8);

        $interviews = ApplicationInterview::where('user_id', $uid)
            ->where('scheduled_at', '>=', now())
            ->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', 'pending'))
            ->with('application')->orderBy('scheduled_at')->limit(3)->get();

        $applications = Application::where('user_id', $uid)->whereNull('archived_at')->orderByDesc('updated_at')->limit(4)->get();
        $counts = [
            'applications' => Application::where('user_id', $uid)->whereNull('archived_at')->count(),
            'active' => Application::where('user_id', $uid)->whereNull('archived_at')->whereIn('stage', ['applied', 'screening', 'interview', 'offer'])->count(),
            'matches' => JobMatch::where('user_id', $uid)->count(),
            'saved' => JobUserState::where('user_id', $uid)->where('saved', true)->count(),
            'unread' => $user->visibleUnreadCount(),
        ];

        // First-run checklist: only what is still missing, each a real check against the database.
        $todo = [];
        if (blank($profile?->headline)) { $todo[] = ['key' => 'headline', 'label' => __('Add a headline to your profile'), 'route' => route('profile')]; }
        if (! Cv::where('user_id', $uid)->exists()) { $todo[] = ['key' => 'cv', 'label' => __('Upload your CV'), 'route' => route('cvs')]; }
        if (! \App\Models\SavedSearch::where('user_id', $uid)->exists()) { $todo[] = ['key' => 'search', 'label' => __('Save one search'), 'route' => route('saved-searches')]; }

        if ($counts['matches'] === 0) {   // first visit with nothing scored yet: score now (inline when small, no queue worker needed)
            \App\Services\Matching\MatchService::refreshQuietly($user);
            $counts['matches'] = JobMatch::where('user_id', $uid)->count();
        }

        return view('livewire.candidate.dashboard', [
            'setupTodo' => $todo,
            'applications' => $applications, 'counts' => $counts, 'interviews' => $interviews,
            'profile' => $profile, 'completion' => $profile?->calculateCompletion() ?? 0,
            'cvs' => $cvs, 'default' => $default, 'history' => $history, 'latest' => $latest, 'matches' => $matches, 'missing' => $missing,
            'versions' => $cvs->count(),
        ]);
    }
}
