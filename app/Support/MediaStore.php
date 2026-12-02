<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

/**
 * Saving files in the database. Pictures are made small first (a photo on
 * an ID card needs a few hundred pixels), so a school's photos stay a few
 * megabytes in all.
 */
class MediaStore
{
    /** A picture, scaled down to fit $maxSide pixels; PNG stays PNG (logos keep their transparency) */
    public static function image(UploadedFile $file, string $kind, int $maxSide): Media
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $png   = $file->getMimeType() === 'image/png';
        try {
            $image = ImageManager::gd()->read($bytes)->scaleDown($maxSide, $maxSide);
            $bytes = (string) ($png ? $image->toPng() : $image->toJpeg(82));
            $mime  = $png ? 'image/png' : 'image/jpeg';
        } catch (\Throwable) {
            // No image library on this server: keep the upload as it is
            $mime = $file->getMimeType() ?: 'application/octet-stream';
        }

        return self::put($bytes, $kind, $file->getClientOriginalName(), $mime);
    }

    /** Any file, as it is (notice attachments) */
    public static function file(UploadedFile $file, string $kind): Media
    {
        return self::put((string) file_get_contents($file->getRealPath()), $kind, $file->getClientOriginalName(), $file->getMimeType() ?: 'application/octet-stream');
    }

    public static function put(string $bytes, string $kind, string $fileName, string $mime): Media
    {
        return DB::transaction(function () use ($bytes, $kind, $fileName, $mime) {
            $media = Media::create([
                'token'     => Str::random(40),
                'kind'      => $kind,
                'file_name' => mb_substr($fileName ?: $kind, 0, 200),
                'mime'      => $mime,
                'size'      => strlen($bytes),
            ]);
            BinaryContent::put('media_contents', 'media_id', $media->id, $bytes);

            return $media;
        });
    }

    /** A person's photo (also on their ID and admit cards); the old one is removed */
    public static function setAvatar(\App\Models\User $user, UploadedFile $file): void
    {
        $old = self::fromReference($user->avatar);
        $new = self::image($file, 'avatar', 480);
        $user->update(['avatar' => 'media:' . $new->token]);
        self::delete($old);
    }

    /** "media:<token>" as kept in users.avatar */
    public static function fromReference(?string $reference): ?Media
    {
        if (! $reference || ! str_starts_with($reference, 'media:')) {
            return null;
        }

        return Media::where('token', substr($reference, 6))->first();
    }

    public static function delete(?Media $media): void
    {
        $media?->delete();
    }
}
