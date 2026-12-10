<?php

namespace App\Http\Controllers;

use App\Events\GroupCreated;
use App\Events\GroupMessageSent;
use App\Models\Group;
use App\Models\GroupMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GroupController extends Controller
{
    /** Groups the current user belongs to, newest activity first. */
    public function index(Request $request)
    {
        $me = $request->user()->id;

        $reads = DB::table('group_user')->where('user_id', $me)->pluck('last_read_id', 'group_id');

        $groups = Group::whereIn('id', $reads->keys()->all())
            ->with('members:id,name')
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

        $group = Group::create(['name' => trim($data['name']), 'created_by' => $me]);

        $ids = collect($data['members'])->push($me)->unique()->values();
        $group->members()->attach($ids->all(), ['last_read_id' => 0]);

        // Let the other members know so the group appears in their list right away.
        broadcast(new GroupCreated($group->id, $ids->reject(fn ($id) => $id === $me)->values()->all()));

        return response()->json($this->present($group->load('members:id,name'), $me, 0), 201);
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

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $message = GroupMessage::create([
            'group_id' => $group->id,
            'sender_id' => $me,
            'body' => trim($data['body']),
        ])->load('sender:id,name');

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
            'members' => $group->members->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'unread' => $unread,
            'last_message' => $last ? $last->sender_name . ': ' . $last->body : null,
            'last_at' => ($last?->created_at ?? $group->created_at)->toISOString(),
        ];
    }
}
