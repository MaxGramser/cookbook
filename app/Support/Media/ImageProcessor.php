<?php

namespace App\Support\Media;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Imagick;
use ImagickException;
use RuntimeException;
use Throwable;

final class ImageProcessor
{
    private const MAX_DIMENSION = 2048;

    private const QUALITY = 82;

    private const DISK = 'public';

    /**
     * What a file from somewhere on the internet may be: detected type => the
     * ImageMagick decoder that reads it.
     *
     * @var array<string, string>
     */
    private const REMOTE_FORMATS = [
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /**
     * What a user may upload: the same, plus what phones and cameras save.
     * Matches ImageUploadValidationRules.
     *
     * @var array<string, string>
     */
    private const UPLOAD_FORMATS = self::REMOTE_FORMATS + [
        'image/heic' => 'heic',
        'image/heif' => 'heic',
        'image/avif' => 'avif',
        'image/tiff' => 'tiff',
        'image/bmp' => 'bmp',
    ];

    public function processUpload(UploadedFile $file, string $directory = 'recipes'): string
    {
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            throw new RuntimeException('Kon het ge-uploade bestand niet lezen.');
        }

        return $this->process($bytes, $directory, self::UPLOAD_FORMATS);
    }

    /**
     * For bytes downloaded from a URL: only JPEG, PNG, WebP and GIF.
     */
    public function processBytes(string $bytes, string $directory = 'recipes'): ?string
    {
        if ($bytes === '') {
            return null;
        }

        try {
            return $this->process($bytes, $directory, self::REMOTE_FORMATS);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string>  $allowedFormats
     */
    private function process(string $bytes, string $directory, array $allowedFormats): string
    {
        $format = $this->detectFormat($bytes, $allowedFormats);

        $imagick = new Imagick;

        try {
            try {
                // Naming the decoder stops ImageMagick from choosing one from the
                // content itself (MVG, MSL, SVG and text files can read local files).
                $imagick->setFormat($format);
                $imagick->readImageBlob($bytes);
            } catch (ImagickException $e) {
                throw new RuntimeException('Onbekend of beschadigd afbeeldingsformaat.', previous: $e);
            }

            if ($imagick->getNumberImages() > 1) {
                $imagick->setIteratorIndex(0);
                $single = $imagick->getImage();
                $imagick->clear();
                $imagick = $single;
            }

            $this->autoOrient($imagick);

            if ($imagick->getImageColorspace() !== Imagick::COLORSPACE_SRGB) {
                $imagick->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }

            $imagick->stripImage();

            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();
            $longest = max($width, $height);
            if ($longest > self::MAX_DIMENSION) {
                $ratio = self::MAX_DIMENSION / $longest;
                $imagick->resizeImage(
                    (int) round($width * $ratio),
                    (int) round($height * $ratio),
                    Imagick::FILTER_LANCZOS,
                    1,
                );
            }

            // setFormat() also decides what getImageBlob() writes, so point it at the output now.
            $imagick->setFormat('webp');
            $imagick->setImageFormat('webp');
            $imagick->setImageCompressionQuality(self::QUALITY);

            $blob = $imagick->getImageBlob();
        } finally {
            $imagick->clear();
        }

        $path = trim($directory, '/').'/'.bin2hex(random_bytes(16)).'.webp';
        Storage::disk(self::DISK)->put($path, $blob);

        return $path;
    }

    /**
     * The decoder for these bytes, judged by their first bytes and never by
     * a file name or a Content-Type header.
     *
     * @param  array<string, string>  $allowedFormats
     */
    private function detectFormat(string $bytes, array $allowedFormats): string
    {
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        if (! is_string($mimeType) || ! isset($allowedFormats[$mimeType])) {
            throw new RuntimeException('Onbekend of beschadigd afbeeldingsformaat.');
        }

        return $allowedFormats[$mimeType];
    }

    private function autoOrient(Imagick $img): void
    {
        match ($img->getImageOrientation()) {
            Imagick::ORIENTATION_BOTTOMRIGHT => $img->rotateImage('#0000', 180),
            Imagick::ORIENTATION_RIGHTTOP => $img->rotateImage('#0000', 90),
            Imagick::ORIENTATION_LEFTBOTTOM => $img->rotateImage('#0000', -90),
            default => null,
        };

        $img->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    }
}
