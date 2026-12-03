<?php

namespace App\Livewire\Candidate;

use App\Models\Cv;
use App\Models\CvAnalysis;
use App\Models\JobMatch;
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

        return view('livewire.candidate.dashboard', [
            'profile' => $profile, 'completion' => $profile?->calculateCompletion() ?? 0,
            'cvs' => $cvs, 'default' => $default, 'history' => $history, 'latest' => $latest, 'matches' => $matches, 'missing' => $missing,
            'versions' => $cvs->count(),
        ]);
    }
}
