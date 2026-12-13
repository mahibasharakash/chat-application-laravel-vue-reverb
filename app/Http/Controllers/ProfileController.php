<?php

namespace App\Http\Controllers;

use App\Events\ProfileUpdated;
use App\Models\Friendship;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /** Update my name, email, about text and photo. */
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'about' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s.]{5,30}$/'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'apartment' => ['nullable', 'string', 'max:150'],
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], [
            'phone.regex' => 'Use only digits, spaces and + ( ) - . in the phone number.',
            'avatar.mimes' => 'Use a JPG, PNG or WebP image.',
            'avatar.max' => 'The photo must be smaller than 2 MB.',
            'avatar.uploaded' => 'The photo could not be uploaded. It may be too large.',
        ]);

        $oldPath = $user->avatar_path;

        $user->name = trim($data['name']);
        $user->email = trim($data['email']);
        foreach (['about', 'phone', 'country', 'city', 'apartment'] as $field) {
            $user->{$field} = isset($data[$field]) ? trim($data[$field]) : null; // empty = cleared
        }

        if ($request->hasFile('avatar')) {
            $user->avatar_path = $request->file('avatar')->store('avatars', 'local'); // private, random name
        } elseif ($request->boolean('remove_avatar')) {
            $user->avatar_path = null;
        }

        $user->save();

        // The old photo is deleted from storage as soon as it is replaced or removed.
        if ($oldPath && $oldPath !== $user->avatar_path) {
            Attachments::delete($oldPath);
        }

        $this->notifyPeopleWhoSeeMe($user);

        return response()->json($this->ownProfile($user));
    }

    /**
     * Another person's profile. Name, photo and about text are visible to everyone signed in;
     * email, phone and location only to that person's friends and to people who share a group with them.
     */
    public function show(Request $request, User $user)
    {
        $me = (int) $request->user()->id;
        $viewerMayLookCloser = $me === (int) $user->id
            || Friendship::areFriends($me, (int) $user->id)
            || $this->shareGroup($me, (int) $user->id);

        $profile = [
            'id' => $user->id,
            'name' => $user->name,
            'about' => $user->about,
            'avatar_url' => $user->avatar_url,
            'details_visible' => $viewerMayLookCloser,
        ];

        if ($viewerMayLookCloser) {
            $profile += [
                'email' => $user->email,
                'phone' => $user->phone,
                'country' => $user->country,
                'city' => $user->city,
                'apartment' => $user->apartment,
            ];
        }

        return response()->json($profile);
    }

    private function ownProfile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'about' => $user->about,
            'phone' => $user->phone,
            'country' => $user->country,
            'city' => $user->city,
            'apartment' => $user->apartment,
            'avatar_url' => $user->avatar_url,
        ];
    }

    private function shareGroup(int $a, int $b): bool
    {
        return DB::table('group_user as x')
            ->join('group_user as y', 'x.group_id', '=', 'y.group_id')
            ->where('x.user_id', $a)
            ->where('y.user_id', $b)
            ->exists();
    }

    /** Any signed-in user may view a profile photo (the People list shows everyone). */
    public function avatar(User $user)
    {
        $disk = Storage::disk('local');
        abort_unless($user->avatar_path && $disk->exists($user->avatar_path), 404);

        return response()->file($disk->path($user->avatar_path), [
            'Content-Type' => $disk->mimeType($user->avatar_path) ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    private function notifyPeopleWhoSeeMe(User $user): void
    {
        $me = (int) $user->id;

        $related = Friendship::where(fn ($q) => $q->where('requester_id', $me)->orWhere('addressee_id', $me))
            ->get()
            ->toBase() // see Friendship::friendIds(): an empty Eloquent collection cannot be merged with plain ids
            ->map(fn ($f) => (int) ($f->requester_id === $me ? $f->addressee_id : $f->requester_id));

        $groupMates = DB::table('group_user as a')
            ->join('group_user as b', 'a.group_id', '=', 'b.group_id')
            ->where('a.user_id', $me)
            ->where('b.user_id', '!=', $me)
            ->pluck('b.user_id')
            ->map(fn ($id) => (int) $id);

        $ids = $related->merge($groupMates)->unique()->values()->all();

        if ($ids) {
            broadcast(new ProfileUpdated($me, $ids));
        }
    }
}
