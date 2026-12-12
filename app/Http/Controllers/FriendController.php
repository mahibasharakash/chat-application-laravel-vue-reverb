<?php

namespace App\Http\Controllers;

use App\Events\FriendshipChanged;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\Request;

class FriendController extends Controller
{
    /**
     * Everyone else with their relationship to me:
     * none | sent (I asked) | received (they asked me) | friends
     */
    public function people(Request $request)
    {
        $me = (int) $request->user()->id;

        $rows = Friendship::where(fn ($q) => $q->where('requester_id', $me)->orWhere('addressee_id', $me))
            ->get()
            ->keyBy(fn ($f) => (int) ($f->requester_id === $me ? $f->addressee_id : $f->requester_id));

        $people = User::where('id', '!=', $me)->orderBy('name')->get(['id', 'name', 'avatar_path'])
            ->map(function ($user) use ($rows, $me) {
                $f = $rows->get($user->id);

                $status = match (true) {
                    ! $f => 'none',
                    $f->status === 'accepted' => 'friends',
                    (int) $f->requester_id === $me => 'sent',
                    default => 'received',
                };

                return ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url, 'status' => $status];
            });

        return response()->json($people);
    }

    public function request(Request $request, User $user)
    {
        $me = (int) $request->user()->id;
        abort_if($user->id === $me, 422, 'You cannot add yourself.');

        $existing = Friendship::between($me, $user->id)->first();

        if (! $existing) {
            Friendship::create(['requester_id' => $me, 'addressee_id' => $user->id, 'status' => 'pending']);
        } elseif ($existing->status === 'pending' && (int) $existing->requester_id === (int) $user->id) {
            // They already asked me, so asking back simply accepts.
            $existing->update(['status' => 'accepted']);
        }

        broadcast(new FriendshipChanged($user->id));

        return response()->noContent();
    }

    public function accept(Request $request, User $user)
    {
        $me = (int) $request->user()->id;

        $friendship = Friendship::where('requester_id', $user->id)
            ->where('addressee_id', $me)
            ->where('status', 'pending')
            ->firstOrFail();

        $friendship->update(['status' => 'accepted']);

        broadcast(new FriendshipChanged($user->id));

        return response()->noContent();
    }

    /** Decline a request, cancel one I sent, or unfriend. */
    public function destroy(Request $request, User $user)
    {
        Friendship::between((int) $request->user()->id, $user->id)->delete();

        broadcast(new FriendshipChanged($user->id));

        return response()->noContent();
    }
}
