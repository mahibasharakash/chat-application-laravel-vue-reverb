<?php

namespace App\Models\Concerns;

use App\Support\Attachments;

/** Adds an "attachment" field (name, mime, size, url, is_image) to a message model. */
trait HasAttachment
{
    /** The using model returns the authorized URL that serves its file. */
    abstract protected function attachmentUrl(): string;

    /** Whenever a message is deleted through Eloquent, its file is deleted from disk too. */
    protected static function bootHasAttachment(): void
    {
        static::deleted(fn ($model) => Attachments::delete($model->attachment_path));
    }

    public function initializeHasAttachment(): void
    {
        // Never expose the storage path; expose the computed "attachment" instead.
        $this->makeHidden(['attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size']);
        $this->append('attachment');
    }

    public function getAttachmentAttribute(): ?array
    {
        if (! $this->attachment_path) {
            return null;
        }

        return [
            'name' => $this->attachment_name,
            'mime' => $this->attachment_mime,
            'size' => (int) $this->attachment_size,
            'is_image' => str_starts_with((string) $this->attachment_mime, 'image/'),
            'is_video' => str_starts_with((string) $this->attachment_mime, 'video/'),
            'url' => $this->attachmentUrl(),
        ];
    }

    /** Text for chat-list previews: the message, or a label for attachment-only messages. */
    public function preview(): string
    {
        if ($this->body !== null && $this->body !== '') {
            return $this->body;
        }

        $a = $this->attachment;

        return $a ? ($a['is_image'] ? '📷 Photo' : ($a['is_video'] ? '🎬 Video' : '📎 ' . $a['name'])) : '';
    }
}
