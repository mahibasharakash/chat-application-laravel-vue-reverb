<?php

namespace App\Http\Controllers;

use App\Events\CallEvent;
use App\Events\GroupCreated;
use App\Events\GroupDeleted;
use App\Events\GroupMembersChanged;
use App\Events\GroupMessageDeleted;
use App\Events\GroupMessageUpdated;
use App\Events\GroupMessageSent;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\GroupMessage;
use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GroupController extends Controller
{
    /** Groups the current user belongs to, newest activity first. */
    public function index(Request $request)
    {
        $me = (int) $request->user()->id;

        $memberships = DB::table('group_user')->where('user_id', $me)
            ->get(['group_id', 'last_read_id', 'created_at'])->keyBy('group_id');

        $groups = Group::whereIn('id', $memberships->keys()->all())
            ->with('members:id,name,avatar_path')
            ->get()
            ->map(fn ($g) => $this->present($g, $me, (int) $memberships[$g->id]->last_read_id, (string) $memberships[$g->id]->created_at))
            ->sortByDesc('last_at')
            ->values();

        return response()->json($groups);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'members' => ['required', 'array', 'min:1'],
            'members.*' => ['integer', 'exists:users,id'],
        ]);

        $me = $request->user()->id;

        // Only friends can be added to a group.
        $friendIds = Friendship::friendIds((int) $me);
        abort_unless(
            collect($data['members'])->every(fn ($id) => $friendIds->contains((int) $id)),
            422,
            'You can only add friends to a group.'
        );

        $group = Group::create(['name' => trim($data['name']), 'created_by' => $me]);

        $ids = collect($data['members'])->push($me)->unique()->values();
        $group->members()->attach($ids->all(), ['last_read_id' => 0]);

        // Let the other members know so the group appears in their list right away.
        broadcast(new GroupCreated($group->id, $ids->reject(fn ($id) => $id === $me)->values()->all()));

        return response()->json($this->present($group->load('members:id,name,avatar_path'), (int) $me, 0, (string) $group->created_at), 201);
    }

    public function messages(Request $request, Group $group)
    {
        $me = $request->user()->id;
        $this->ensureMember($group, $me);

        $messages = GroupMessage::where('group_id', $group->id)
            ->where('created_at', '>=', $this->joinedAt($group, (int) $me))
            ->with('sender:id,name')
            ->latest('id')->limit(100)->get()
            ->reverse()->values();

        $this->markRead($group, $me);

        return response()->json($messages);
    }

    public function send(Request $request, Group $group)
    {
        $me = $request->user()->id;
        $this->ensureMember($group, $me);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => Attachments::rules(),
        ], Attachments::messages());

        $message = GroupMessage::create([
            'group_id' => $group->id,
            'sender_id' => $me,
            'body' => trim($data['body'] ?? ''),
        ] + Attachments::store($request->file('file'), 'chat/groups/' . $group->id))->load('sender:id,name');

        broadcast(new GroupMessageSent($message))->toOthers();

        return response()->json($message, 201);
    }

    public function read(Request $request, Group $group)
    {
        $me = $request->user()->id;
        $this->ensureMember($group, $me);
        $this->markRead($group, $me);

        return response()->noContent();
    }

    /** Only the creator can delete a group; every message and file in it is removed. */
    public function destroy(Request $request, Group $group)
    {
        $me = (int) $request->user()->id;
        abort_unless((int) $group->created_by === $me, 403, 'Only the creator can delete this group.');

        return $this->deleteForEveryone($group, $me);
    }

    /**
     * A member leaves; their earlier messages stay for the others.
     * When the CREATOR leaves, the group ends: it is permanently deleted for everyone
     * together with all its messages and every file that was shared in it.
     */
    public function leave(Request $request, Group $group)
    {
        $me = (int) $request->user()->id;
        $this->ensureMember($group, $me);

        if ((int) $group->created_by === $me) {
            return $this->deleteForEveryone($group, $me);
        }

        DB::table('group_user')->where('group_id', $group->id)->where('user_id', $me)->delete();

        $remaining = DB::table('group_user')->where('group_id', $group->id)->pluck('user_id')
            ->map(fn ($id) => (int) $id)->all();

        if ($remaining) {
            broadcast(new GroupMembersChanged((int) $group->id, $remaining));
        }

        return response()->noContent();
    }

    /** The creator adds more of their own accepted friends to the group. */
    public function addMembers(Request $request, Group $group)
    {
        $me = (int) $request->user()->id;
        abort_unless((int) $group->created_by === $me, 403, 'Only the creator can add people to this group.');

        $data = $request->validate([
            'members' => ['required', 'array', 'min:1', 'max:50'],
            'members.*' => ['integer', 'exists:users,id'],
        ]);

        $friendIds = Friendship::friendIds($me);
        $wanted = collect($data['members'])->map(fn ($id) => (int) $id)->unique()->values();

        abort_unless(
            $wanted->every(fn ($id) => $friendIds->contains($id)),
            422,
            'You can only add people who are your friends.'
        );

        $already = DB::table('group_user')->where('group_id', $group->id)->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        $newIds = $wanted->reject(fn ($id) => $already->contains($id))->values();

        if ($newIds->isEmpty()) {
            return response()->json(['added' => 0]);
        }

        // Older messages are not unread for someone who has just arrived.
        $latest = (int) GroupMessage::where('group_id', $group->id)->max('id');
        $group->members()->attach($newIds->all(), ['last_read_id' => $latest]);

        broadcast(new GroupCreated((int) $group->id, $newIds->all())); // the group appears in their list
        broadcast(new GroupMembersChanged((int) $group->id, $already->all())); // others see the new member list

        return response()->json(['added' => $newIds->count()]);
    }

    private function deleteForEveryone(Group $group, int $me)
    {
        $groupId = (int) $group->id;

        $otherMembers = DB::table('group_user')->where('group_id', $groupId)->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === $me)
            ->values()->all();

        $this->purgeGroup($group);

        if ($otherMembers) {
            broadcast(new GroupDeleted($groupId, $otherMembers));
        }

        return response()->noContent();
    }

    /** Deletes a group with all its messages and every file that was shared in it. */
    private function purgeGroup(Group $group): void
    {
        $groupId = (int) $group->id;

        $memberIds = DB::table('group_user')->where('group_id', $groupId)->pluck('user_id')
            ->map(fn ($id) => (int) $id)->all();

        $paths = GroupMessage::where('group_id', $groupId)->whereNotNull('attachment_path')->pluck('attachment_path');

        DB::transaction(function () use ($group, $groupId) {
            GroupMessage::where('group_id', $groupId)->delete(); // bulk delete: files are removed below
            DB::table('group_user')->where('group_id', $groupId)->delete();
            $group->delete();
        });

        $paths->each(fn ($path) => Attachments::delete($path));
        Attachments::deleteDirectory("chat/groups/{$groupId}");

        // A video call running in the group ends with it.
        $callId = Cache::pull("group-call:{$groupId}");
        if ($callId) {
            Cache::forget("call:{$callId}");
            foreach ($memberIds as $id) {
                broadcast(new CallEvent($id, 'ended', ['call_id' => $callId, 'group_id' => $groupId]));
            }
        }
    }

    /** When this person became a member. Messages from before that moment stay hidden from them. */
    private function joinedAt(Group $group, int $userId): string
    {
        $joined = DB::table('group_user')->where('group_id', $group->id)->where('user_id', $userId)->value('created_at');

        return (string) ($joined ?? '1970-01-01 00:00:00');
    }

    /** A member can edit only their own group messages. Attachments are untouched; only the text changes. */
    public function updateMessage(Request $request, GroupMessage $groupMessage)
    {
        $me = (int) $request->user()->id;
        $this->ensureMember(Group::findOrFail($groupMessage->group_id), $me);
        abort_unless((int) $groupMessage->sender_id === $me, 403, 'You can only edit your own messages.');

        $data = $request->validate([
            'body' => [$groupMessage->attachment_path ? 'nullable' : 'required', 'string', 'max:2000'],
        ]);
        $body = trim($data['body'] ?? '');

        if ($body !== (string) $groupMessage->body) {
            $groupMessage->update(['body' => $body, 'edited_at' => now()]);
            broadcast(new GroupMessageUpdated($groupMessage->load('sender:id,name')))->toOthers();
        }

        return response()->json($groupMessage->load('sender:id,name'));
    }

    /** A member can delete only their own group messages; any attached file is deleted from storage. */
    public function destroyMessage(Request $request, GroupMessage $groupMessage)
    {
        $me = (int) $request->user()->id;
        $this->ensureMember(Group::findOrFail($groupMessage->group_id), $me);
        abort_unless((int) $groupMessage->sender_id === $me, 403, 'You can only delete your own messages.');

        $messageId = (int) $groupMessage->id;
        $groupId = (int) $groupMessage->group_id;

        $groupMessage->delete(); // the model event removes the file

        broadcast(new GroupMessageDeleted($messageId, $groupId))->toOthers();

        return response()->noContent();
    }

    /** Serves a group message's attachment, only to members of that group. */
    public function file(Request $request, GroupMessage $groupMessage)
    {
        $group = Group::findOrFail($groupMessage->group_id);
        $me = (int) $request->user()->id;

        $this->ensureMember($group, $me);
        abort_if($groupMessage->created_at->lt(Carbon::parse($this->joinedAt($group, $me))), 403, 'This was sent before you joined.');
        abort_unless($groupMessage->attachment_path, 404);

        return Attachments::respond($groupMessage->attachment_path, $groupMessage->attachment_name, $groupMessage->attachment_mime);
    }

    private function ensureMember(Group $group, int $userId): void
    {
        abort_unless(
            DB::table('group_user')->where('group_id', $group->id)->where('user_id', $userId)->exists(),
            403,
            'You are not a member of this group.'
        );
    }

    private function markRead(Group $group, int $userId): void
    {
        $latest = (int) GroupMessage::where('group_id', $group->id)->max('id');

        DB::table('group_user')
            ->where('group_id', $group->id)->where('user_id', $userId)
            ->update(['last_read_id' => $latest]);
    }

    private function present(Group $group, int $me, int $lastReadId, string $joinedAt): array
    {
        $last = GroupMessage::where('group_id', $group->id)->where('created_at', '>=', $joinedAt)
            ->with('sender:id,name')->latest('id')->first();

        $unread = GroupMessage::where('group_id', $group->id)
            ->where('created_at', '>=', $joinedAt)
            ->where('sender_id', '!=', $me)
            ->where('id', '>', $lastReadId)
            ->count();

        return [
            'id' => $group->id,
            'name' => $group->name,
            'created_by' => (int) $group->created_by,
            'members' => $group->members->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url])->values(),
            'unread' => $unread,
            'last_message' => $last ? $last->sender_name . ': ' . $last->preview() : null,
            'last_at' => ($last?->created_at ?? $group->created_at)->toISOString(),
        ];
    }
}
