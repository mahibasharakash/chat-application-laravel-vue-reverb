<?php

namespace App\Models;

use App\Models\Concerns\HasAttachment;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasAttachment;

    protected $fillable = [
        'sender_id', 'receiver_id', 'body', 'read_at', 'edited_at',
        'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size',
    ];

    protected $casts = ['read_at' => 'datetime', 'edited_at' => 'datetime'];

    /** All messages exchanged between two users, in either direction. */
    public function scopeBetween($query, int $a, int $b)
    {
        return $query->where(function ($q) use ($a, $b) {
            $q->where(fn ($w) => $w->where('sender_id', $a)->where('receiver_id', $b))
              ->orWhere(fn ($w) => $w->where('sender_id', $b)->where('receiver_id', $a));
        });
    }

    protected function attachmentUrl(): string
    {
        return "/api/messages/{$this->id}/file";
    }
}
