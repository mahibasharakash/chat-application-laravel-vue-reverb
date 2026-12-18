<?php

namespace App\Http\Controllers;

use App\Events\CallEvent;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Video calls. The video itself travels directly between browsers (WebRTC).
 * This controller only does the "signalling": who is calling whom, and passing the
 * connection details (offer / answer / ICE) from one browser to the other through Reverb.
 *
 * A call lives in the cache while it is running:
 *   call:{id} => [id, type user|group, context_id, group_id, initiator, participants[], invited[]]
 */
class CallController extends Controller
{
    private const TTL_MINUTES = 120;

    /** Start a call. In a group that already has a call running, this joins it instead. */
    public function start(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:user,group'],
            'id' => ['required', 'integer'],
        ]);

        $me = $request->user();
        $meId = (int) $me->id;

        if ($data['type'] === 'user') {
            $other = User::findOrFail($data['id']);
            abort_unless(Friendship::areFriends($meId, (int) $other->id), 403, 'You can only call friends.');

            $recipients = [(int) $other->id];
            $groupId = null;
            $context = ['type' => 'user', 'id' => $meId, 'name' => $me->name]; // what the other person sees
        } else {
            $group = Group::findOrFail($data['id']);
            $this->ensureMember((int) $group->id, $meId);

            $runningId = Cache::get("group-call:{$group->id}");
            if ($runningId && Cache::has("call:{$runningId}")) {
                return $this->joinCall($me, $runningId, 'joiner');
            }

            $recipients = $this->memberIds((int) $group->id, $meId);
            $groupId = (int) $group->id;
            $context = ['type' => 'group', 'id' => $groupId, 'name' => $group->name];
        }

        $callId = (string) Str::uuid();

        $this->store([
            'id' => $callId,
            'type' => $data['type'],
            'context_id' => (int) $data['id'], // user call: the person being called; group call: the group
            'group_id' => $groupId,
            'initiator' => $meId,
            'participants' => [$meId],
            'invited' => $recipients,
        ]);

        if ($groupId) {
            Cache::put("group-call:{$groupId}", $callId, now()->addMinutes(self::TTL_MINUTES));
        }

        foreach ($recipients as $id) {
            broadcast(new CallEvent($id, 'incoming', [
                'call_id' => $callId,
                'from' => $this->person($me),
                'context' => $context,
            ]));
        }

        return response()->json([
            'call_id' => $callId,
            'role' => 'caller',
            'participants' => [],
            'ice_servers' => $this->iceServers(),
        ]);
    }

    public function join(Request $request, string $callId)
    {
        return $this->joinCall($request->user(), $callId, 'joiner');
    }

    /** "No thanks." For a one-to-one call this ends it; in a group it just stops the ringing. */
    public function decline(Request $request, string $callId)
    {
        $me = $request->user();
        $meId = (int) $me->id;

        $call = Cache::get("call:{$callId}");
        if (! $call || ! in_array($meId, $call['invited'], true)) {
            return response()->noContent();
        }

        if ($call['type'] === 'user') {
            $this->forget($call);
            broadcast(new CallEvent((int) $call['initiator'], 'declined', [
                'call_id' => $callId,
                'from' => $this->person($me),
                'reason' => $request->input('reason') === 'busy' ? 'busy' : 'declined',
            ]));
        } else {
            $this->mutate($callId, function (array $c) use ($meId) {
                $c['invited'] = array_values(array_diff($c['invited'], [$meId]));

                return $c;
            });
        }

        return response()->noContent();
    }

    /** Hang up. When the last person leaves, the call is over for everyone. */
    public function leave(Request $request, string $callId)
    {
        $me = $request->user();
        $meId = (int) $me->id;

        if (! Cache::has("call:{$callId}")) {
            return response()->noContent();
        }

        $call = $this->mutate($callId, function (array $c) use ($meId) {
            $c['participants'] = array_values(array_diff($c['participants'], [$meId]));
            $c['invited'] = array_values(array_diff($c['invited'], [$meId]));

            return $c;
        });

        if (empty($call['participants'])) {
            $this->forget($call);

            $notify = $call['type'] === 'group'
                ? $this->memberIds((int) $call['group_id'], $meId)
                : $call['invited'];

            foreach (array_unique($notify) as $id) {
                broadcast(new CallEvent((int) $id, 'ended', ['call_id' => $callId, 'group_id' => $call['group_id']]));
            }
        } else {
            foreach ($call['participants'] as $id) {
                broadcast(new CallEvent((int) $id, 'left', ['call_id' => $callId, 'from' => $this->person($me)]));
            }
        }

        return response()->noContent();
    }

    /** Relays a WebRTC offer / answer / ICE candidate to another person in the same call. */
    public function signal(Request $request, string $callId)
    {
        $data = $request->validate([
            'to' => ['required', 'integer'],
            'signal_type' => ['required', 'in:offer,answer,ice'],
            'data' => ['required', 'array'],
        ]);

        abort_if(strlen(json_encode($data['data'])) > 60000, 422, 'That signal is too large.');

        $meId = (int) $request->user()->id;
        $to = (int) $data['to'];

        $call = Cache::get("call:{$callId}");
        abort_unless($call, 404, 'This call has ended.');
        abort_unless(
            in_array($meId, $call['participants'], true) && in_array($to, $call['participants'], true),
            403,
            'You are not in this call.'
        );

        broadcast(new CallEvent($to, 'signal', [
            'call_id' => $callId,
            'from' => ['id' => $meId],
            'signal_type' => $data['signal_type'],
            'data' => $data['data'],
        ]));

        return response()->noContent();
    }

    /** Group calls that are running right now in groups I belong to (so the "Join call" button can show). */
    public function active(Request $request)
    {
        $groupIds = DB::table('group_user')->where('user_id', $request->user()->id)->pluck('group_id');

        $running = [];
        foreach ($groupIds as $groupId) {
            $callId = Cache::get("group-call:{$groupId}");
            if ($callId && Cache::has("call:{$callId}")) {
                $running[(int) $groupId] = $callId;
            }
        }

        return response()->json((object) $running);
    }

    /* ------------------------------------------------------------------ */

    private function joinCall(User $me, string $callId, string $role)
    {
        $meId = (int) $me->id;
        $existing = [];

        $this->mutate($callId, function (array $c) use ($meId, &$existing) {
            abort_unless($this->mayJoin($c, $meId), 403, 'You can’t join this call.');

            $existing = array_values(array_diff($c['participants'], [$meId]));
            if (! in_array($meId, $c['participants'], true)) {
                $c['participants'][] = $meId;
            }
            $c['invited'] = array_values(array_diff($c['invited'], [$meId]));

            return $c;
        });

        // People already in the call expect an offer from the newcomer.
        foreach ($existing as $id) {
            broadcast(new CallEvent((int) $id, 'joined', ['call_id' => $callId, 'from' => $this->person($me)]));
        }

        return response()->json([
            'call_id' => $callId,
            'role' => $role,
            'participants' => $this->people($existing),
            'ice_servers' => $this->iceServers(),
        ]);
    }

    private function mayJoin(array $call, int $meId): bool
    {
        if ($call['type'] === 'user') {
            return $meId === (int) $call['context_id'] && Friendship::areFriends($meId, (int) $call['initiator']);
        }

        return DB::table('group_user')->where('group_id', $call['group_id'])->where('user_id', $meId)->exists();
    }

    /** Read-modify-write under a lock, so two people joining at the same moment cannot overwrite each other. */
    private function mutate(string $callId, callable $change): array
    {
        return Cache::lock("call-lock:{$callId}", 5)->block(3, function () use ($callId, $change) {
            $call = Cache::get("call:{$callId}");
            abort_unless($call, 404, 'This call has ended.');

            $call = $change($call);
            $this->store($call);

            return $call;
        });
    }

    private function store(array $call): void
    {
        Cache::put("call:{$call['id']}", $call, now()->addMinutes(self::TTL_MINUTES));
    }

    private function forget(array $call): void
    {
        Cache::forget("call:{$call['id']}");

        if (! empty($call['group_id'])) {
            Cache::forget("group-call:{$call['group_id']}");
        }
    }

    private function ensureMember(int $groupId, int $userId): void
    {
        abort_unless(
            DB::table('group_user')->where('group_id', $groupId)->where('user_id', $userId)->exists(),
            403,
            'You are not a member of this group.'
        );
    }

    /** @return int[] */
    private function memberIds(int $groupId, int $exceptUserId): array
    {
        return DB::table('group_user')->where('group_id', $groupId)->where('user_id', '!=', $exceptUserId)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    private function person(User $user): array
    {
        return ['id' => (int) $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url];
    }

    /** @param int[] $ids */
    private function people(array $ids): array
    {
        return User::whereIn('id', $ids)->get(['id', 'name', 'avatar_path'])
            ->map(fn (User $u) => $this->person($u))->values()->all();
    }

    private function iceServers(): array
    {
        $servers = [['urls' => config('webrtc.stun')]];

        if (config('webrtc.turn_url')) {
            $servers[] = [
                'urls' => config('webrtc.turn_url'),
                'username' => config('webrtc.turn_username'),
                'credential' => config('webrtc.turn_credential'),
            ];
        }

        return $servers;
    }
}
