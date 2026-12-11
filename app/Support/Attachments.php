<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Validation, storage and delivery of chat attachments.
 * Files live on the private "local" disk and are only served through authorized routes.
 */
class Attachments
{
    public const MAX_KB = 51200; // 50 MB (videos are big); keep PHP/Nginx limits above this

    /** SVG and HTML are deliberately not allowed (they can run scripts). */
    public const TYPES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,mp4,m4v,mov,qt,webm';

    /** Shown/played directly in the browser; everything else is forced to download. */
    private const INLINE_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'video/mp4', 'video/webm', 'video/quicktime',
    ];

    public static function rules(): array
    {
        return ['nullable', 'file', 'max:' . self::MAX_KB, 'mimes:' . self::TYPES];
    }

    public static function messages(): array
    {
        return [
            'file.max' => 'Files can be up to 50 MB.',
            'file.mimes' => 'That file type isn’t allowed. Use images, videos (MP4, MOV, WebM), PDF, Office files, text or zip.',
            'file.uploaded' => 'The upload failed. The file may be larger than the server allows.',
        ];
    }

    /** @return array<string,mixed> columns to merge into the message being created */
    public static function store(?UploadedFile $file, string $directory): array
    {
        if (! $file) {
            return [];
        }

        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $file->getClientOriginalName()) ?: 'file';

        return [
            'attachment_path' => $file->store($directory, 'local'), // random name, extension from file content
            'attachment_name' => Str::limit($name, 150, ''),
            'attachment_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'attachment_size' => $file->getSize(),
        ];
    }

    /** Removes a stored file from every disk it could be on (private "local" and "public"). */
    public static function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        foreach (['local', 'public'] as $disk) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public static function deleteDirectory(string $directory): void
    {
        foreach (['local', 'public'] as $disk) {
            try {
                Storage::disk($disk)->deleteDirectory($directory);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public static function respond(string $path, string $name, ?string $mime)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $headers = [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ];

        $file = $disk->path($path);

        if (in_array($mime, self::INLINE_TYPES, true)) {
            // response()->file() supports Range requests, which video seeking needs.
            $fallback = str_replace(['%', '"'], '', Str::ascii($name)) ?: 'file';

            return response()->file($file, $headers)->setContentDisposition('inline', $name, $fallback);
        }

        return response()->download($file, $name, $headers);
    }
}
