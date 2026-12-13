<?php

namespace App\Http\Controllers;

use App\Events\StoriesChanged;
use App\Events\StoryViewed;
use App\Models\Friendship;
use App\Models\Story;
use App\Models\StoryView;
use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class StoryController extends Controller
{
    /** Active stories of me and my accepted friends, grouped per person. */
    public function index(Request $request)
    {
        $me = (int) $request->user()->id;

        $this->pruneNowAndThen();

        $authorIds = Friendship::friendIds($me)->push($me)->unique()->values()->all();

        $stories = Story::active()
            ->whereIn('user_id', $authorIds)
            ->with('user:id,name,avatar_path')
            ->orderBy('created_at')
            ->get();

        $seen = StoryView::where('viewer_id', $me)
            ->whereIn('story_id', $stories->pluck('id'))
            ->pluck('story_id')
            ->flip();

        $viewCounts = StoryView::whereIn('story_id', $stories->where('user_id', $me)->pluck('id'))
            ->selectRaw('story_id, count(*) as total')
            ->groupBy('story_id')
            ->pluck('total', 'story_id');

        $groups = $stories->groupBy('user_id')->map(function ($items, $userId) use ($me, $seen, $viewCounts) {
            $isMe = (int) $userId === $me;
            $author = $items->first()->user;

            $list = $items->map(fn (Story $s) => [
                'id' => $s->id,
                'type' => $s->isVideo() ? 'video' : 'image',
                'url' => "/api/stories/{$s->id}/media",
                'caption' => $s->caption,
                'created_at' => $s->created_at->toISOString(),
                'expires_at' => $s->expires_at->toISOString(),
                'seen' => $isMe || $seen->has($s->id),
                'views_count' => $isMe ? (int) ($viewCounts[$s->id] ?? 0) : null,
            ])->values();

            return [
                'user' => ['id' => $author->id, 'name' => $author->name, 'avatar_url' => $author->avatar_url],
                'is_me' => $isMe,
                'has_unseen' => $list->contains(fn ($s) => ! $s['seen']),
                'latest_at' => $items->last()->created_at->toISOString(),
                'stories' => $list,
            ];
        });

        // Me first, then friends with something new, then the rest, newest first.
        $sorted = $groups->sort(function ($a, $b) {
            if ($a['is_me'] !== $b['is_me']) {
                return $a['is_me'] ? -1 : 1;
            }
            if ($a['has_unseen'] !== $b['has_unseen']) {
                return $a['has_unseen'] ? -1 : 1;
            }

            return strcmp($b['latest_at'], $a['latest_at']);
        })->values();

        return response()->json($sorted);
    }

    public function store(Request $request)
    {
        $me = (int) $request->user()->id;

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,mp4,m4v,mov,qt,webm', 'max:51200'],
            'caption' => ['nullable', 'string', 'max:200'],
        ], [
            'file.mimes' => 'Use a JPG, PNG, WebP or GIF photo, or an MP4, MOV or WebM video.',
            'file.max' => 'Stories can be up to 50 MB.',
            'file.uploaded' => 'The upload failed. The file may be larger than the server allows.',
        ]);

        $file = $request->file('file');
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        if (str_starts_with($mime, 'image/') && $file->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'Photos can be up to 10 MB.']);
        }

        $story = Story::create([
            'user_id' => $me,
            'media_path' => $file->store("stories/{$me}", 'local'), // private disk, random file name
            'media_mime' => $mime,
            'caption' => isset($data['caption']) ? trim($data['caption']) : null,
            'expires_at' => now()->addHours(Story::LIFETIME_HOURS),
        ]);

        $this->notifyFriends($me);

        return response()->json(['id' => $story->id], 201);
    }

    /** The photo or video itself: only for the owner and the owner's accepted friends. */
    public function media(Request $request, Story $story)
    {
        abort_unless($this->canView((int) $request->user()->id, $story), 403);
        abort_if($story->expires_at->isPast(), 404);

        return Attachments::respond($story->media_path, 'story', $story->media_mime);
    }

    /** A friend opened this story: remember it so the ring turns grey and the owner can see who watched. */
    public function view(Request $request, Story $story)
    {
        $me = (int) $request->user()->id;
        abort_unless($this->canView($me, $story), 403);
        abort_if($story->expires_at->isPast(), 404);

        if ((int) $story->user_id !== $me) {
            $view = StoryView::firstOrCreate(['story_id' => $story->id, 'viewer_id' => $me]);

            // Only a first-time view changes the total. Tell the owner right away so their count is live.
            if ($view->wasRecentlyCreated) {
                broadcast(new StoryViewed(
                    (int) $story->user_id,
                    (int) $story->id,
                    StoryView::where('story_id', $story->id)->count()
                ));
            }
        }

        return response()->noContent();
    }

    /** Who watched my story. */
    public function viewers(Request $request, Story $story)
    {
        abort_unless((int) $story->user_id === (int) $request->user()->id, 403, 'Only the owner can see who watched.');

        $viewers = StoryView::where('story_id', $story->id)
            ->with('viewer:id,name,avatar_path')
            ->latest()
            ->get()
            ->map(fn ($v) => [
                'id' => $v->viewer->id,
                'name' => $v->viewer->name,
                'avatar_url' => $v->viewer->avatar_url,
                'viewed_at' => $v->created_at->toISOString(),
            ]);

        return response()->json($viewers);
    }

    /** Delete my story; its photo/video file is deleted from storage as well. */
    public function destroy(Request $request, Story $story)
    {
        $me = (int) $request->user()->id;
        abort_unless((int) $story->user_id === $me, 403, 'You can only delete your own stories.');

        $story->delete(); // the model event removes the file

        $this->notifyFriends($me);

        return response()->noContent();
    }

    private function canView(int $me, Story $story): bool
    {
        return (int) $story->user_id === $me || Friendship::areFriends($me, (int) $story->user_id);
    }

    private function notifyFriends(int $me): void
    {
        $friends = Friendship::friendIds($me)->all();

        if ($friends) {
            broadcast(new StoriesChanged($me, $friends));
        }
    }

    /** Safety net in case the scheduler is not running: clean up expired stories at most every 10 minutes. */
    private function pruneNowAndThen(): void
    {
        if (Cache::add('stories:last-prune', true, now()->addMinutes(10))) {
            Story::pruneExpired();
        }
    }
}
