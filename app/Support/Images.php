<?php

namespace App\Support;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Reads image files for the photo code (uploads, thumbnails, development photos) with Intervention
 * Image, using PHP's GD extension.
 *
 * Reading turns a photo the right way up from its camera orientation (EXIF), as calling
 * orientate() did in Intervention Image v2. Save JPEGs with quality: self::JPEG_QUALITY, the
 * quality v2 used, so photos look as they did before the upgrade.
 */
final class Images
{
    public const JPEG_QUALITY = 90;

    public static function read(string $path): ImageInterface
    {
        return ImageManager::usingDriver(Driver::class)->decodePath($path);
    }

    /** Reads an image from its bytes, such as an upload. Throws if the bytes aren't an image. */
    public static function readBinary(string $data): ImageInterface
    {
        return ImageManager::usingDriver(Driver::class)->decodeBinary($data);
    }
}
