<?php

namespace App\Account;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Stores uploaded avatar images. Every image is decoded and drawn again as a square WebP image,
 * which also drops metadata such as the GPS position in EXIF data.
 */
final readonly class AvatarImageStorage
{
    public const int SIZE = 256;

    public function __construct(
        #[Autowire(param: 'app.avatar_dir')]
        private string $directory,
    ) {
    }

    /**
     * @return string the file name of the stored image
     */
    public function store(File $upload): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($upload->getPathname()));
        if (false === $source) {
            throw new \InvalidArgumentException('The file is not an image.');
        }
        $source = $this->orientate($source, $upload);

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $image = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        if (!is_dir($this->directory) && !mkdir($this->directory, 0o775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('Cannot create the directory "%s".', $this->directory));
        }
        $name = bin2hex(random_bytes(16)).'.webp';
        if (!imagewebp($image, $this->directory.'/'.$name, 85)) {
            throw new \RuntimeException('Cannot write the avatar image.');
        }

        return $name;
    }

    public function delete(?string $name): void
    {
        // The name comes from the database. basename() keeps it inside the directory anyway.
        if (null !== $name && is_file($path = $this->directory.'/'.basename($name))) {
            unlink($path);
        }
    }

    public function exists(string $name): bool
    {
        return is_file($this->directory.'/'.basename($name));
    }

    /**
     * Turns photos the way the camera says: phones store many JPEG photos turned, with an EXIF orientation.
     */
    private function orientate(\GdImage $image, File $upload): \GdImage
    {
        if ('image/jpeg' !== $upload->getMimeType() || !\function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = @exif_read_data($upload->getPathname())['Orientation'] ?? 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return 0 === $angle ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
