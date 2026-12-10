<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupMessage extends Model
{
    protected $fillable = ['group_id', 'sender_id', 'body'];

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
}
