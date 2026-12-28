<?php

declare(strict_types=1);

namespace App\Photo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

/**
 * Photos hors de public/, nommées par UUID. Toute image est décodée puis réencodée en WebP : le contenu servi
 * vient toujours de nous, et les métadonnées (position GPS d'un téléphone) disparaissent.
 */
final readonly class PhotoStorage
{
    public const int MAX_BYTES = 6_000_000;
    /** Limite avant décodage : une image de 24 Mpx occupe environ 100 Mo en mémoire. */
    private const int MAX_PIXELS = 24_000_000;
    private const array SIZES = ['full' => 1600, 'thumb' => 480];

    public function __construct(
        #[Autowire('%app.photo_dir%')] private string $dir,
        private Filesystem $files,
    ) {
    }

    /** @return array<string, string> images WebP par taille */
    public function convert(string $bytes): array
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new PhotoException('Image trop lourde (6 Mo au maximum).');
        }
        $info = @getimagesizefromstring($bytes);
        if (false === $info || !\in_array($info[2], [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP, \IMAGETYPE_GIF], true)) {
            throw new PhotoException('Format non pris en charge : utilisez une image JPEG, PNG ou WebP.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new PhotoException('Image trop grande.');
        }
        $image = @imagecreatefromstring($bytes);
        if (false === $image) {
            throw new PhotoException('Cette image est illisible.');
        }
        $out = [];
        foreach (self::SIZES as $size => $max) {
            $out[$size] = self::encode($image, $max);
        }

        return $out;
    }

    /** @param array<string, string> $images */
    public function write(Uuid $id, array $images): void
    {
        foreach ($images as $size => $bytes) {
            $this->files->dumpFile($this->path($id, $size), $bytes);
        }
    }

    public function path(Uuid $id, string $size): string
    {
        $name = (string) $id;

        // Fin de l'UUID v7 = partie aléatoire : répartit les fichiers.
        return \sprintf('%s/%s/%s-%s.webp', $this->dir, substr($name, -2), $name, 'full' === $size ? 'full' : 'thumb');
    }

    public function delete(Uuid $id): void
    {
        $this->files->remove([$this->path($id, 'full'), $this->path($id, 'thumb')]);
    }

    private static function encode(\GdImage $image, int $max): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $max / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $copy = imagecreatetruecolor($w, $h);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        $ok = imagewebp($copy, null, 82);
        $bytes = (string) ob_get_clean();
        if (!$ok || '' === $bytes) {
            throw new PhotoException('Cette image n’a pas pu être convertie.');
        }

        return $bytes;
    }
}
