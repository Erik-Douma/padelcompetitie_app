<?php

namespace App\Console\Commands;

use GdImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('padel:icons')]
#[Description('Maakt de app-iconen in public/icons, uit het logo (indien aanwezig) of als vervangend beeldmerk')]
class GenerateIcons extends Command
{
    public function handle(): int
    {
        $dir = public_path('icons');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $logoPath = public_path(config('padel.logo'));
        $logo = is_file($logoPath) ? @imagecreatefromstring((string) file_get_contents($logoPath)) : false;
        $this->line($logo ? "Logo gebruikt: {$logoPath}" : 'Geen logo gevonden; vervangend beeldmerk getekend.');

        // [bestand, grootte, inhoud als fractie van het vlak]
        $targets = [
            ['icon-192.png', 192, 0.86],
            ['icon-512.png', 512, 0.86],
            // Maskable: Android snijdt tot een cirkel/vorm; houd 80% veilige zone aan.
            ['maskable-512.png', 512, 0.62],
            ['apple-touch-icon.png', 180, 0.80],
            ['favicon-32.png', 32, 0.95],
            ['badge-96.png', 96, 0.9],
        ];

        foreach ($targets as [$file, $size, $fill]) {
            $img = $file === 'badge-96.png'
                ? $this->badge($size)
                : ($logo ? $this->fromLogo($logo, $size, $fill) : $this->drawMark($size, $fill));
            imagepng($img, "{$dir}/{$file}", 9);
            $this->line("  public/icons/{$file}");
        }

        return self::SUCCESS;
    }

    private function hex(GdImage $img, string $hex, int $alpha = 0): int
    {
        $hex = ltrim($hex, '#');

        return imagecolorallocatealpha($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
    }

    private function fromLogo(GdImage $logo, int $size, float $fill): GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, $this->hex($img, '#ffffff'));
        $w = imagesx($logo);
        $h = imagesy($logo);
        $scale = ($size * $fill) / max($w, $h);
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        imagecopyresampled($img, $logo, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);

        return $img;
    }

    /** Vervangend beeldmerk: een gele padelbal met vaartstrepen op donkerblauw. */
    private function drawMark(int $size, float $fill): GdImage
    {
        $s = 3; // supersampling voor gladde randen
        $S = $size * $s;
        $big = imagecreatetruecolor($S, $S);
        $colors = config('padel.colors');
        imagefill($big, 0, 0, $this->hex($big, $colors['primary']));
        $yellow = $this->hex($big, $colors['accent']);
        $white = $this->hex($big, '#ffffff');

        // Compositie (strepen + bal) is 3,25 r breed en wordt gecentreerd.
        $r = 0.30 * $fill * $S;
        $left = 0.5 * $S - 1.625 * $r;
        $cx = $left + 2.25 * $r;
        $cy = 0.5 * $S;

        $lineH = max(2, (int) ($r * 0.16));
        foreach ([[-0.5, 0.7], [0, 1.0], [0.5, 0.7]] as [$dy, $len]) {
            $x2 = (int) ($left + 1.0 * $r);
            $y = (int) ($cy + $dy * $r);
            imagefilledrectangle($big, (int) ($x2 - $len * $r), $y - intdiv($lineH, 2), $x2, $y + intdiv($lineH, 2), $yellow);
        }

        // Bal met twee naadlijnen; per pixel zodat de naden binnen de bal blijven.
        $seamR = 0.95 * $r;
        $seamD = 1.25 * $r;
        $t = max(1.5, 0.05 * $r);
        for ($y = (int) ($cy - $r); $y <= (int) ($cy + $r); $y++) {
            for ($x = (int) ($cx - $r); $x <= (int) ($cx + $r); $x++) {
                $dx = $x - $cx;
                $dy = $y - $cy;
                if ($dx * $dx + $dy * $dy > $r * $r) {
                    continue;
                }
                $d1 = abs(sqrt(($dx + $seamD) ** 2 + $dy ** 2) - $seamR);
                $d2 = abs(sqrt(($dx - $seamD) ** 2 + $dy ** 2) - $seamR);
                imagesetpixel($big, $x, $y, min($d1, $d2) <= $t ? $white : $yellow);
            }
        }

        $img = imagecreatetruecolor($size, $size);
        imagecopyresampled($img, $big, 0, 0, 0, 0, $size, $size, $S, $S);

        return $img;
    }

    /** Monochroom badge-icoon voor de Android-statusbalk (alleen alfakanaal telt). */
    private function badge(int $size): GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, $this->hex($img, '#000000', 127));
        imagealphablending($img, true);
        imagefilledellipse($img, (int) ($size / 2), (int) ($size / 2), (int) ($size * 0.8), (int) ($size * 0.8), $this->hex($img, '#ffffff'));

        return $img;
    }
}
