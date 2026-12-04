<?php

namespace App\Livewire\Social;

use App\Models\Connection;
use App\Models\Post;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\PostActivity;
use App\Models\PostComment;
use App\Models\PostReaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The feed: your posts, your connections' posts and the people you follow, plus public posts. */
#[Layout('layouts.app')]
class Feed extends Component
{
    use WithFileUploads;

    public string $body = '';
    public string $visibility = Post::CONNECTIONS;
    public array $comments = [];   // post id => draft text
    public array $media = [];      // uploaded images or one video
    public array $reportReason = [];   // 'post-{id}' / 'comment-{id}' => reason text
    public ?string $message = null;

    public function post(): void
    {
        \App\Support\Throttle::hit('post', Auth::id(), 10, 600, 'body');
        $this->validate([
            'body' => 'required|string|max:3000',
            'visibility' => ['required', Rule::in([Post::PUBLIC, Post::CONNECTIONS])],
        ]);

        $this->validate([
            'media' => 'array|max:4',
            'media.*' => 'file|max:25600',   // the real per-type limits are enforced in PostMediaStore
        ]);

        $post = Post::create([
            'user_id' => Auth::id(),
            'body' => trim($this->body),
            'visibility' => $this->visibility,
        ]);

        try {
            $count = \App\Services\Media\PostMediaStore::attach($post, Auth::user(), $this->media);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $post->delete();
            throw $e;
        }

        $this->reset('body', 'media');
        $this->message = $count > 0 ? trans_choice('Posted with :count attachment.|Posted with :count attachments.', $count, ['count' => $count]) : __('Posted.');
    }

    /** Resolves a post the current user is allowed to see; anything else is a plain 404. */
    private function visible(int $postId): Post
    {
        $post = Post::findOrFail($postId);
        abort_unless($post->visibleTo(Auth::user()), 404);

        return $post;
    }

    public function toggleReaction(int $postId): void
    {
        $post = $this->visible($postId);
        $existing = PostReaction::where('post_id', $post->id)->where('user_id', Auth::id())->first();

        if ($existing) {
            $existing->delete();
        } else {
            PostReaction::create(['post_id' => $post->id, 'user_id' => Auth::id(), 'type' => 'like']);
            $this->notifyAuthor($post, 'like');
        }

        $post->forceFill(['reactions_count' => PostReaction::where('post_id', $post->id)->count()])->save();
    }

    public function comment(int $postId): void
    {
        \App\Support\Throttle::hit('comment', Auth::id(), 30, 600, "comments.$postId");
        $post = $this->visible($postId);
        $text = trim((string) ($this->comments[$postId] ?? ''));
        if ($text === '') {
            return;
        }
        $this->validate(["comments.$postId" => 'required|string|max:1000']);

        PostComment::create(['post_id' => $post->id, 'user_id' => Auth::id(), 'body' => $text]);
        $this->notifyAuthor($post, 'comment');
        $post->forceFill(['comments_count' => PostComment::where('post_id', $post->id)->count()])->save();
        unset($this->comments[$postId]);
    }

    /** Tells the post's author about a like or comment. Never notifies you about your own post. */
    private function notifyAuthor(Post $post, string $action): void
    {
        if ((int) $post->user_id === (int) Auth::id()) {
            return;
        }
        if (UserBlock::between((int) Auth::id(), (int) $post->user_id)) {
            return;   // a blocked pair does not notify each other.
        }
        $author = User::find($post->user_id);
        $author?->notify(new PostActivity(Auth::user()->displayName(), $action, mb_substr($post->body, 0, 120), url('/feed')));
    }

    /** Phase MOD1: report a post or a comment for a moderator to look at. */
    public function report(string $type, int $id): void
    {
        $key = $type.'-'.$id;
        try {
            \App\Services\Moderation\Moderation::report(Auth::user(), $type, $id, (string) ($this->reportReason[$key] ?? ''));
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('report.'.$key, $e->validator->errors()->first());

            return;
        }
        unset($this->reportReason[$key]);
        $this->message = __('Reported. A moderator will look at it.');
    }

    public function deletePost(int $postId): void
    {
        $post = Post::findOrFail($postId);
        abort_unless((int) $post->user_id === (int) Auth::id(), 403);
        \App\Services\Media\PostMediaStore::purge($post);   // files first, then the row
        $post->delete();
        $this->message = __('Post deleted.');
    }

    public function render()
    {
        $me = (int) Auth::id();
        $connectionIds = Connection::idsFor($me);
        // Phase BLK1: posts and comments from people who blocked you, or whom you blocked, leave the feed.
        $hidden = UserBlock::relatedIds($me);

        // Same rule as Post::visibleTo(): your own posts, your connections' posts, and public posts.
        $posts = Post::with(['user.candidateProfile', 'reactions', 'media',
                    'comments' => fn ($q) => $q->whereNull('hidden_at')->whereNotIn('user_id', $hidden),
                    'comments.user.candidateProfile'])
                ->whereNull('company_id')   // company posts live on the company page
                ->whereNull('hidden_at')    // a hidden post leaves the feed, it is not deleted
                ->whereNotIn('user_id', $hidden)
                ->where(function ($q) use ($me, $connectionIds) {
                    $q->where('user_id', $me)
                        ->orWhereIn('user_id', $connectionIds)
                        ->orWhere('visibility', Post::PUBLIC);
                })
                ->latest()->limit(30)->get();

        return view('livewire.social.feed', [
            'posts' => $posts,
            'myReactions' => PostReaction::where('user_id', $me)->whereIn('post_id', $posts->pluck('id'))->pluck('post_id')->all(),
        ]);
    }
}
