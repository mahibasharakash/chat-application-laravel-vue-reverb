<?php

namespace App\Http\Controllers;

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
use Illuminate\Support\Facades\DB;

class GroupController extends Controller
{
    /** Groups the current user belongs to, newest activity first. */
    public function index(Request $request)
    {
        $me = $request->user()->id;

        $reads = DB::table('group_user')->where('user_id', $me)->pluck('last_read_id', 'group_id');

        $groups = Group::whereIn('id', $reads->keys()->all())
            ->with('members:id,name,avatar_path')
            ->get()
            ->map(fn ($g) => $this->present($g, $me, (int) $reads[$g->id]))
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

        return response()->json($this->present($group->load('members:id,name,avatar_path'), $me, 0), 201);
    }

    public function messages(Request $request, Group $group)
    {
        $me = $request->user()->id;
        $this->ensureMember($group, $me);

        $messages = GroupMessage::where('group_id', $group->id)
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

        $otherMembers = DB::table('group_user')->where('group_id', $group->id)->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === $me)
            ->values()->all();

        $groupId = (int) $group->id;
        $this->purgeGroup($group);

        if ($otherMembers) {
            broadcast(new GroupDeleted($groupId, $otherMembers));
        }

        return response()->noContent();
    }

    /**
     * Any member can leave. Their earlier messages stay in the chat.
     * The creator leaving hands the group to the member who joined first;
     * the last member leaving deletes the group and its files.
     */
    public function leave(Request $request, Group $group)
    {
        $me = (int) $request->user()->id;
        $this->ensureMember($group, $me);

        $others = DB::table('group_user')->where('group_id', $group->id)->where('user_id', '!=', $me)
            ->orderBy('id')->pluck('user_id')->map(fn ($id) => (int) $id);

        if ($others->isEmpty()) {
            $this->purgeGroup($group);

            return response()->noContent();
        }

        DB::transaction(function () use ($group, $me, $others) {
            DB::table('group_user')->where('group_id', $group->id)->where('user_id', $me)->delete();

            if ((int) $group->created_by === $me) {
                $group->update(['created_by' => $others->first()]);
            }
        });

        broadcast(new GroupMembersChanged((int) $group->id, $others->all()));

        return response()->noContent();
    }

    /** Deletes a group with all its messages and every file that was shared in it. */
    private function purgeGroup(Group $group): void
    {
        $groupId = (int) $group->id;

        $paths = GroupMessage::where('group_id', $groupId)->whereNotNull('attachment_path')->pluck('attachment_path');

        DB::transaction(function () use ($group, $groupId) {
            GroupMessage::where('group_id', $groupId)->delete(); // bulk delete: files are removed below
            DB::table('group_user')->where('group_id', $groupId)->delete();
            $group->delete();
        });

        $paths->each(fn ($path) => Attachments::delete($path));
        Attachments::deleteDirectory("chat/groups/{$groupId}");
        Cache::forget("group-call:{$groupId}");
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
        $this->ensureMember(Group::findOrFail($groupMessage->group_id), (int) $request->user()->id);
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

    private function present(Group $group, int $me, int $lastReadId): array
    {
        $last = GroupMessage::where('group_id', $group->id)->with('sender:id,name')->latest('id')->first();

        $unread = GroupMessage::where('group_id', $group->id)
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
