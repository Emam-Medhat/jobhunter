<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublicProfileController extends Controller
{
    /**
     * The public profile page. Anything not opted in stays invisible: the query only finds users who
     * turned visibility on, and the view is handed an explicit whitelist of fields. Phone, email, salary,
     * visa status and work authorization never reach this view.
     */
    public function show(string $slug)
    {
        $user = User::query()
            ->where('profile_slug', $slug)
            ->where('profile_public', true)
            ->first();

        // 404 rather than 403: a private or unknown profile must not reveal that it exists.
        abort_unless($user, 404);

        $profile = $user->candidateProfile?->load(['experiences', 'educations', 'certifications', 'projects', 'skills', 'languages']);

        $links = collect([
            'Portfolio' => $profile?->portfolio_url,
            'GitHub' => $profile?->github_url,
            'LinkedIn' => $profile?->linkedin_url,
        ])->filter(fn ($url) => self::safeUrl($url));

        $skills = $profile?->skills->pluck('name')->filter()->values() ?? collect();
        $languages = $profile?->languages
            ->map(fn ($l) => ['name' => $l->name, 'level' => $l->pivot->proficiency])
            ->filter(fn ($l) => filled($l['name']))->values() ?? collect();

        return view('profile.public', [
            'user' => $user,
            // The professional name the person edits on their profile wins over the account name.
            'displayName' => $profile?->full_name ?: $user->name,
            'profile' => $profile,
            'headline' => $profile?->headline,
            'about' => $user->profile_about,
            'location' => collect([$profile?->current_city, $profile?->current_country])->filter()->implode(', '),
            'avatarUrl' => $user->avatar_path ? Storage::disk('public')->url($user->avatar_path) : null,
            'coverUrl' => $user->cover_path ? Storage::disk('public')->url($user->cover_path) : null,
            'links' => $links,
            'skills' => $skills,
            'languages' => $languages,
            'experiences' => $profile?->experiences ?? collect(),
            'educations' => $profile?->educations ?? collect(),
            'certifications' => $profile?->certifications ?? collect(),
            'projects' => $profile?->projects ?? collect(),
            'isOwner' => auth()->id() === $user->id,
            'memberSince' => $user->created_at,
        ]);
    }

    /** Only http(s) links are rendered: a stored javascript: or data: URL must never become a clickable link. */
    public static function safeUrl(?string $url): ?string
    {
        if (! filled($url)) {
            return null;
        }
        $url = trim($url);
        if (! Str::startsWith(Str::lower($url), ['http://', 'https://'])) {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
