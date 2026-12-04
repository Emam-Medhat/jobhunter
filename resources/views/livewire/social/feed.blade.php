<div class="sf">
    <header class="page-head">
        <div>
            <h1>{{ __('Feed') }}</h1>
            <p class="muted">{{ __('Posts from you, your connections and the people you follow.') }}</p>
        </div>
        <a class="btn secondary" href="{{ route('connections') }}">{{ __('Connections') }}</a>
    </header>
    @if($message)<p class="ok" role="status" data-testid="feed-message">{{ $message }}</p>@endif

    <form class="sf-compose card" wire:submit="post" data-testid="post-form">
        <label class="sr-only" for="post-body">{{ __('Write a post') }}</label>
        <textarea id="post-body" wire:model="body" rows="3" placeholder="{{ __('Share an update, a question or something you learned...') }}" data-testid="post-body"></textarea>
        @error('body')<p class="err">{{ $message }}</p>@enderror
        <div class="sf-compose-actions">
            <label class="inline"><select wire:model="visibility" data-testid="post-visibility">
                <option value="connections">{{ __('Connections only') }}</option>
                <option value="public">{{ __('Anyone signed in') }}</option>
            </select></label>
            <label class="btn secondary sf-media-btn">{{ __('Add photos or video') }}
                <input type="file" class="sr-only" wire:model="media" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" data-testid="post-media-input">
            </label>
            <button class="btn" type="submit" data-testid="post-submit">{{ __('Post') }}</button>
        </div>
        @error('media')<p class="err" data-testid="post-media-error">{{ $message }}</p>@enderror
        @error('media.*')<p class="err" data-testid="post-media-error">{{ $message }}</p>@enderror
        @if($media)<p class="muted" data-testid="post-media-chosen">{{ trans_choice(':count file ready|:count files ready', count($media), ['count' => count($media)]) }}</p>@endif
    </form>

    @forelse($posts as $post)
        <article class="card sf-post" wire:key="post-{{ $post->id }}" data-testid="post-{{ $post->id }}">
            <header class="sf-post-head">
                <span class="pf-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($post->user->displayName(), 0, 1)) }}</span>
                <div>
                    <strong>
                        @if($post->user->profile_slug && $post->user->profileIsPublic())
                            <a href="{{ route('profile.public', ['slug' => $post->user->profile_slug]) }}">{{ $post->user->displayName() }}</a>
                        @else
                            {{ $post->user->displayName() }}
                        @endif
                    </strong>
                    <span class="muted">{{ $post->created_at->diffForHumans() }} &middot; {{ $post->visibility === 'public' ? __('Anyone signed in') : __('Connections only') }}</span>
                </div>
            </header>
            <p class="sf-body">{!! nl2br(e($post->body)) !!}</p>
            @if($post->media->isNotEmpty())
                <div class="sf-media" data-testid="post-media-{{ $post->id }}">
                    @foreach($post->media as $m)
                        @if($m->kind === 'video')
                            <video controls preload="metadata" src="{{ $m->url() }}" data-testid="post-video"></video>
                        @else
                            <img src="{{ $m->url() }}" alt="" loading="lazy" data-testid="post-image">
                        @endif
                    @endforeach
                </div>
            @endif
            <div class="sf-actions">
                <button type="button" class="link" wire:click="toggleReaction({{ $post->id }})" data-testid="like-{{ $post->id }}">
                    {{ in_array($post->id, $myReactions) ? __('Liked') : __('Like') }} ({{ $post->reactions_count }})
                </button>
                <span class="muted">{{ trans_choice(':count comment|:count comments', $post->comments_count, ['count' => $post->comments_count]) }}</span>
                @if((int) $post->user_id === (int) auth()->id())
                    <button type="button" class="link" wire:click="deletePost({{ $post->id }})" data-testid="delete-{{ $post->id }}">{{ __('Delete') }}</button>
                @else
                    <details class="sf-report" @if($errors->has('report.post-'.$post->id)) open @endif>
                        <summary class="link">{{ __('Report') }}</summary>
                        <div class="sf-report-box">
                            <input type="text" maxlength="500" wire:model="reportReason.post-{{ $post->id }}" aria-label="{{ __('Why are you reporting this post') }}" data-testid="report-reason-post-{{ $post->id }}" placeholder="{{ __('Why are you reporting this?') }}">
                            <button type="button" class="btn secondary" wire:click="report('post', {{ $post->id }})" data-testid="report-post-{{ $post->id }}">{{ __('Send report') }}</button>
                            @error('report.post-'.$post->id)<p class="err">{{ $message }}</p>@enderror
                        </div>
                    </details>
                @endif
            </div>
            @if($post->comments->isNotEmpty())
                <ul class="sf-comments">
                    @foreach($post->comments as $comment)
                        <li>
                            <strong>{{ $comment->user->displayName() }}</strong> <span class="muted">{{ $comment->created_at->diffForHumans() }}</span><br>{!! nl2br(e($comment->body)) !!}
                            @if((int) $comment->user_id !== (int) auth()->id())
                                <details class="sf-report" @if($errors->has('report.comment-'.$comment->id)) open @endif>
                                    <summary class="link">{{ __('Report') }}</summary>
                                    <div class="sf-report-box">
                                        <input type="text" maxlength="500" wire:model="reportReason.comment-{{ $comment->id }}" aria-label="{{ __('Why are you reporting this comment') }}" data-testid="report-reason-comment-{{ $comment->id }}" placeholder="{{ __('Why are you reporting this?') }}">
                                        <button type="button" class="btn secondary" wire:click="report('comment', {{ $comment->id }})" data-testid="report-comment-{{ $comment->id }}">{{ __('Send report') }}</button>
                                        @error('report.comment-'.$comment->id)<p class="err">{{ $message }}</p>@enderror
                                    </div>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <form class="sf-comment-form" wire:submit="comment({{ $post->id }})">
                <label class="sr-only" for="c-{{ $post->id }}">{{ __('Add a comment') }}</label>
                <input id="c-{{ $post->id }}" type="text" wire:model="comments.{{ $post->id }}" placeholder="{{ __('Add a comment...') }}" data-testid="comment-input-{{ $post->id }}">
                <button class="btn secondary" type="submit">{{ __('Comment') }}</button>
            </form>
        </article>
    @empty
        <div class="card" data-testid="feed-empty">
            <h2>{{ __('Nothing here yet') }}</h2>
            <p class="muted">{{ __('Posts from you and your connections show up here. Find people on the connections page to follow or connect with.') }}</p>
        </div>
    @endforelse
</div>
