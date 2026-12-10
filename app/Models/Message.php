<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = ['sender_id', 'receiver_id', 'body', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    /** All messages exchanged between two users, in either direction. */
    public function scopeBetween($query, int $a, int $b)
    {
        return $query->where(function ($q) use ($a, $b) {
            $q->where('sender_id', $a)->where('receiver_id', $b);
        })->orWhere(function ($q) use ($a, $b) {
            $q->where('sender_id', $b)->where('receiver_id', $a);
        });
    }
}
