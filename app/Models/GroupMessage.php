<?php

namespace App\Models;

use App\Models\Concerns\HasAttachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupMessage extends Model
{
    use HasAttachment;

    protected $fillable = [
        'group_id', 'sender_id', 'body', 'edited_at',
        'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size',
    ];

    protected $casts = ['edited_at' => 'datetime'];

    protected $hidden = ['sender'];

    protected $appends = ['sender_name'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function getSenderNameAttribute(): ?string
    {
        return $this->sender?->name;
    }

    protected function attachmentUrl(): string
    {
        return "/api/group-messages/{$this->id}/file";
    }
}
