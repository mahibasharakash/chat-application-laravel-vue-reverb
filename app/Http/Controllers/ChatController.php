<?php

namespace App\Http\Controllers;

use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Events\MessageUpdated;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    /** Accepted friends only, with last message and unread count, newest conversation first. */
    public function contacts(Request $request)
    {
        $me = (int) $request->user()->id;

        $unread = Message::where('receiver_id', $me)
            ->whereNull('read_at')
            ->selectRaw('sender_id, count(*) as total')
            ->groupBy('sender_id')
            ->pluck('total', 'sender_id');

        $contacts = User::whereIn('id', Friendship::friendIds($me)->all())
            ->orderBy('name')->get(['id', 'name', 'avatar_path'])
            ->map(function ($user) use ($me, $unread) {
                $last = Message::between($me, $user->id)->latest('id')->first();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar_url' => $user->avatar_url,
                    'unread' => (int) ($unread[$user->id] ?? 0),
                    'last_message' => $last?->preview(),
                    'last_at' => $last?->created_at?->toISOString(),
                ];
            })
            ->sortByDesc(fn ($c) => $c['last_at'] ?? '')
            ->values();

        return response()->json($contacts);
    }

    public function messages(Request $request, User $user)
    {
        $me = (int) $request->user()->id;
        $this->ensureFriends($me, $user);

        Message::where('sender_id', $user->id)
            ->where('receiver_id', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = Message::between($me, $user->id)->latest('id')->limit(100)->get()->reverse()->values();

        return response()->json($messages);
    }

    public function send(Request $request, User $user)
    {
        $me = (int) $request->user()->id;
        $this->ensureFriends($me, $user);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => Attachments::rules(),
        ], Attachments::messages());

        $message = Message::create([
            'sender_id' => $me,
            'receiver_id' => $user->id,
            'body' => trim($data['body'] ?? ''),
        ] + Attachments::store($request->file('file'), 'chat/messages'));

        broadcast(new MessageSent($message))->toOthers();

        return response()->json($message, 201);
    }

    public function markRead(Request $request, User $user)
    {
        $me = (int) $request->user()->id;
        $this->ensureFriends($me, $user);

        Message::where('sender_id', $user->id)
            ->where('receiver_id', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** A user can edit only their own messages. Attachments are untouched; only the text changes. */
    public function updateMessage(Request $request, Message $message)
    {
        $me = (int) $request->user()->id;
        $other = (int) $message->receiver_id;

        abort_unless((int) $message->sender_id === $me, 403, 'You can only edit your own messages.');
        abort_unless(Friendship::areFriends($me, $other), 403, 'You can only chat with friends.');

        // A message with a file may have its caption cleared; a text-only message may not be empty.
        $data = $request->validate([
            'body' => [$message->attachment_path ? 'nullable' : 'required', 'string', 'max:2000'],
        ]);
        $body = trim($data['body'] ?? '');

        if ($body !== (string) $message->body) {
            $message->update(['body' => $body, 'edited_at' => now()]);
            broadcast(new MessageUpdated($message))->toOthers();
        }

        return response()->json($message);
    }

    /** A user can delete only their own messages; any attached file is deleted from storage. */
    public function destroyMessage(Request $request, Message $message)
    {
        $me = (int) $request->user()->id;
        abort_unless((int) $message->sender_id === $me, 403, 'You can only delete your own messages.');

        $messageId = (int) $message->id;
        $receiverId = (int) $message->receiver_id;

        $message->delete(); // the model event removes the file

        broadcast(new MessageDeleted($messageId, $me, $receiverId));

        return response()->noContent();
    }

    /** Serves a message's attachment, only to the two people in that chat. */
    public function file(Request $request, Message $message)
    {
        $me = (int) $request->user()->id;
        $other = (int) ($me === (int) $message->sender_id ? $message->receiver_id : $message->sender_id);

        abort_unless(in_array($me, [(int) $message->sender_id, (int) $message->receiver_id], true), 403);
        abort_unless(Friendship::areFriends($me, $other), 403);
        abort_unless($message->attachment_path, 404);

        return Attachments::respond($message->attachment_path, $message->attachment_name, $message->attachment_mime);
    }

    private function ensureFriends(int $me, User $other): void
    {
        abort_unless(Friendship::areFriends($me, $other->id), 403, 'You can only chat with friends.');
    }
}
