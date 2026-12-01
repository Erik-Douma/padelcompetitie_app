<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Leest een geüploade foto opnieuw in en slaat een vierkante JPEG van
 * 400×400 op. Daardoor verdwijnen EXIF-gegevens (zoals GPS) en eventuele
 * verstopte inhoud; alleen echte beeldpixels blijven over.
 */
class PhotoProcessor
{
    private const SIZE = 400;

    public function storeAvatar(UploadedFile $file): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            throw new RuleViolation('Deze foto kon niet worden gelezen. Probeer een JPG of PNG.');
        }

        $src = $this->applyExifOrientation($src, $file);

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($dst, null, 85);
        $jpeg = (string) ob_get_clean();

        $path = 'avatars/'.Str::random(32).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }

    private function applyExifOrientation(\GdImage $img, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $img;
        }
        $exif = @exif_read_data($file->getRealPath());
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };

        return $rotated ?: $img;
    }
}
