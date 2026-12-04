<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\ProfileRecommendation;
use App\Models\Skill;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Notifications\ProfileRecommendationReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Things other people do on someone's public profile: write a recommendation and endorse a skill.
 * Both only work on a profile the owner made public, and never on your own profile.
 */
class ProfileInteractionController extends Controller
{
    /** The profile a visitor may interact with: public, and belonging to someone else. */
    private function targetProfile(string $slug): CandidateProfile
    {
        $user = User::query()->where('profile_slug', $slug)->where('profile_public', true)->first();
        abort_unless($user, 404);   // 404, not 403: a private profile must not reveal that it exists.
        abort_unless($user->candidateProfile, 404);
        abort_if($user->id === auth()->id(), 403);   // you cannot recommend or endorse yourself.

        return $user->candidateProfile;
    }

    public function recommend(Request $request, string $slug)
    {
        $profile = $this->targetProfile($slug);

        $data = $request->validate([
            'relationship' => 'nullable|string|max:100',
            'body' => 'required|string|min:20|max:2000',
        ]);

        // One recommendation per person per profile. An existing one is not overwritten, and a hidden
        // one stays hidden: rewriting must never put it back in front of the owner.
        $existing = ProfileRecommendation::where('candidate_profile_id', $profile->id)
            ->where('author_id', auth()->id())->exists();

        if ($existing) {
            return back()->with('error', __('You already wrote a recommendation for this person.'));
        }

        ProfileRecommendation::create([
            'candidate_profile_id' => $profile->id,
            'author_id' => auth()->id(),
            'relationship' => $data['relationship'] ?? null,
            'body' => $data['body'],
            'status' => ProfileRecommendation::PENDING,
        ]);

        $profile->user?->notify(new ProfileRecommendationReceived(
            (string) auth()->user()->name,
            Str::limit($data['body'], 140)
        ));

        return back()->with('ok', __('Recommendation sent. It appears on the profile once the owner accepts it.'));
    }

    public function endorse(string $slug, Skill $skill)
    {
        $profile = $this->targetProfile($slug);

        // Only skills the person actually lists can be endorsed.
        abort_unless($profile->skills()->whereKey($skill->id)->exists(), 404);

        SkillEndorsement::firstOrCreate([
            'candidate_profile_id' => $profile->id,
            'skill_id' => $skill->id,
            'endorser_id' => auth()->id(),
        ]);

        return back()->with('ok', __('Endorsed').' '.$skill->name);
    }
}
