<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ChatMedia
{
    public static function store(UploadedFile $file, string $folder, ?string $type): string
    {
        $disk = config('filesystems.media');
        if ($disk === 'cloudinary' && in_array($type, ['voice', 'video'], true)) {
            // The adapter strips known video extensions but retains some audio extensions.
            $path = $file->storeAs($folder, \Str::uuid().'.mp4', ['disk' => $disk, 'resource_type' => 'video']);
        } else {
            $path = $file->store($folder, $disk);
        }
        abort_unless($path, 502, 'Media storage unavailable.');

        return $path;
    }

    public static function url(?string $path, ?string $type): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = config('filesystems.media');
        if ($disk === 'cloudinary' && in_array($type, ['voice', 'video'], true)) {
            $cloud = config('filesystems.disks.cloudinary.cloud') ?: parse_url(config('filesystems.disks.cloudinary.url') ?? '', PHP_URL_HOST);
            $id = Storage::disk($disk)->getAdapter()->preparePublicId($path);
            $encoded = implode('/', array_map('rawurlencode', explode('/', $id)));

            return 'https://res.cloudinary.com/'.rawurlencode($cloud).'/video/upload/'.$encoded.($type === 'voice' ? '.mp3' : '.mp4');
        }

        return Storage::disk($disk)->url($path);
    }
}
