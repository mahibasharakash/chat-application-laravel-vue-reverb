<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    /** Everyone else, with their last message and unread count, newest conversation first. */
    public function contacts(Request $request)
    {
        $me = $request->user()->id;

        $unread = Message::where('receiver_id', $me)
            ->whereNull('read_at')
            ->selectRaw('sender_id, count(*) as total')
            ->groupBy('sender_id')
            ->pluck('total', 'sender_id');

        $contacts = User::where('id', '!=', $me)->orderBy('name')->get(['id', 'name'])
            ->map(function ($user) use ($me, $unread) {
                $last = Message::between($me, $user->id)->latest('id')->first();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'unread' => (int) ($unread[$user->id] ?? 0),
                    'last_message' => $last?->body,
                    'last_at' => $last?->created_at?->toISOString(),
                ];
            })
            ->sortByDesc(fn ($c) => $c['last_at'] ?? '')
            ->values();

        return response()->json($contacts);
    }

    /** The 100 most recent messages with one user; marks theirs as read. */
    public function messages(Request $request, User $user)
    {
        $me = $request->user()->id;

        Message::where('sender_id', $user->id)
            ->where('receiver_id', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = Message::between($me, $user->id)->latest('id')->limit(100)->get()->reverse()->values();

        return response()->json($messages);
    }

    public function send(Request $request, User $user)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $message = Message::create([
            'sender_id' => $request->user()->id,
            'receiver_id' => $user->id,
            'body' => trim($data['body']),
        ]);

        broadcast(new MessageSent($message))->toOthers();

        return response()->json($message, 201);
    }

    public function markRead(Request $request, User $user)
    {
        Message::where('sender_id', $user->id)
            ->where('receiver_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->noContent();
    }
}
