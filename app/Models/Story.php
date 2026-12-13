<?php

namespace App\Models;

use App\Support\Attachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Story extends Model
{
    /** A story disappears this many hours after it is posted. */
    public const LIFETIME_HOURS = 24;

    protected $fillable = ['user_id', 'media_path', 'media_mime', 'caption', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(StoryView::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    public function isVideo(): bool
    {
        return str_starts_with((string) $this->media_mime, 'video/');
    }

    protected static function booted(): void
    {
        // Deleting a story (by its owner or by expiry) always removes its photo/video file from disk too.
        static::deleting(fn (Story $story) => $story->views()->delete());
        static::deleted(fn (Story $story) => Attachments::delete($story->media_path));
    }

    /** Deletes every expired story together with its file. Returns how many were removed. */
    public static function pruneExpired(): int
    {
        $count = 0;

        static::where('expires_at', '<=', now())->chunkById(100, function ($stories) use (&$count) {
            foreach ($stories as $story) {
                $story->delete();
                $count++;
            }
        });

        return $count;
    }
}
