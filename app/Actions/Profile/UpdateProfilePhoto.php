<?php

namespace App\Actions\Profile;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores and removes a user's profile photo. The upload is re-encoded with
 * GD to a square JPEG, which also drops EXIF/GPS metadata, and kept on the
 * private disk under a random name.
 */
class UpdateProfilePhoto
{
    public const SIZE = 256;

    /**
     * @throws RuntimeException when the file cannot be decoded as an image
     */
    public function store(User $user, UploadedFile $file): void
    {
        $path = 'avatars/'.Str::random(40).'.jpg';

        Storage::disk('local')->put($path, $this->squareJpeg($file->getRealPath()));

        $this->deleteStoredFile($user);

        $user->forceFill(['avatar_path' => $path, 'avatar_updated_at' => now()])->save();

        activity()
            ->causedBy($user)
            ->performedOn($user)
            ->log('profile photo uploaded');
    }

    public function remove(User $user): void
    {
        if ($user->avatar_path === null) {
            return;
        }

        $this->deleteStoredFile($user);

        $user->forceFill(['avatar_path' => null, 'avatar_updated_at' => null])->save();

        activity()
            ->causedBy($user)
            ->performedOn($user)
            ->log('profile photo removed');
    }

    private function deleteStoredFile(User $user): void
    {
        if ($user->avatar_path !== null) {
            Storage::disk('local')->delete($user->avatar_path);
        }
    }

    private function squareJpeg(string $realPath): string
    {
        $source = $this->decode($realPath);
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        $canvas = imagecreatetruecolor(self::SIZE, self::SIZE);
        $white = imagecolorallocate($canvas, 255, 255, 255);

        if ($white === false) {
            throw new RuntimeException('The photo could not be processed.');
        }

        imagefill($canvas, 0, 0, $white);
        imagecopyresampled(
            $canvas, $source,
            0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }

    private function decode(string $realPath): GdImage
    {
        $info = @getimagesize($realPath);
        $type = $info === false ? null : $info[2];

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($realPath),
            IMAGETYPE_PNG => @imagecreatefrompng($realPath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($realPath),
            default => false,
        };

        if ($image === false) {
            throw new RuntimeException('The file could not be read as an image.');
        }

        return $type === IMAGETYPE_JPEG ? $this->applyExifOrientation($image, $realPath) : $image;
    }

    private function applyExifOrientation(GdImage $image, string $realPath): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($realPath);

        $degrees = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $degrees === 0 ? $image : (imagerotate($image, $degrees, 0) ?: $image);
    }
}
