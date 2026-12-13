<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Friendship extends Model
{
    protected $fillable = ['requester_id', 'addressee_id', 'status'];

    /** The friendship row between two users, whichever of them sent the request. */
    public function scopeBetween($query, int $a, int $b)
    {
        return $query->where(function ($outer) use ($a, $b) {
            $outer->where(fn ($q) => $q->where('requester_id', $a)->where('addressee_id', $b))
                  ->orWhere(fn ($q) => $q->where('requester_id', $b)->where('addressee_id', $a));
        });
    }

    public static function areFriends(int $a, int $b): bool
    {
        return static::between($a, $b)->where('status', 'accepted')->exists();
    }

    /** @return \Illuminate\Support\Collection<int,int> ids of everyone who accepted a friendship with $userId */
    public static function friendIds(int $userId)
    {
        return static::where('status', 'accepted')
            ->where(fn ($q) => $q->where('requester_id', $userId)->orWhere('addressee_id', $userId))
            ->get()
            ->toBase() // a plain collection: an EMPTY Eloquent collection breaks push()/unique() when they hold plain ids
            ->map(fn ($f) => (int) ($f->requester_id === $userId ? $f->addressee_id : $f->requester_id))
            ->values();
    }
}
