<?php

use App\Support\Media\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

function makeImageBlob(string $format, int $width = 100, int $height = 100, string $color = 'red'): string
{
    $im = new Imagick;
    $im->newImage($width, $height, $color);
    $im->setImageFormat($format);
    $blob = $im->getImageBlob();
    $im->clear();

    return $blob;
}

beforeEach(function () {
    Storage::fake('public');
});

test('processes a JPEG upload to WebP', function () {
    $file = UploadedFile::fake()->createWithContent('photo.jpg', makeImageBlob('jpeg'));

    $path = (new ImageProcessor)->processUpload($file);

    expect($path)->toEndWith('.webp');
    expect($path)->toStartWith('recipes/');
    Storage::disk('public')->assertExists($path);

    $stored = Storage::disk('public')->get($path);
    $im = new Imagick;
    $im->readImageBlob($stored);
    expect(strtolower($im->getImageFormat()))->toBe('webp');
    $im->clear();
});

test('processes a PNG upload to WebP', function () {
    $file = UploadedFile::fake()->createWithContent('photo.png', makeImageBlob('png'));

    $path = (new ImageProcessor)->processUpload($file);

    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
});

test('processes an iPhone HEIC upload to WebP', function () {
    $heicBlob = file_get_contents(__DIR__.'/../Fixtures/iphone-sample.heic');
    $file = UploadedFile::fake()->createWithContent('IMG_0001.HEIC', $heicBlob);

    $path = (new ImageProcessor)->processUpload($file);

    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);

    $stored = Storage::disk('public')->get($path);
    $im = new Imagick;
    $im->readImageBlob($stored);
    expect(strtolower($im->getImageFormat()))->toBe('webp');
    $im->clear();
});

test('processes a WebP upload (re-encoded)', function () {
    $file = UploadedFile::fake()->createWithContent('photo.webp', makeImageBlob('webp'));

    $path = (new ImageProcessor)->processUpload($file);

    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
});

test('downscales oversized images to max 2048px on longest edge', function () {
    $blob = makeImageBlob('jpeg', 4000, 3000);
    $file = UploadedFile::fake()->createWithContent('big.jpg', $blob);

    $path = (new ImageProcessor)->processUpload($file);

    $im = new Imagick;
    $im->readImageBlob(Storage::disk('public')->get($path));
    expect($im->getImageWidth())->toBe(2048);
    expect($im->getImageHeight())->toBe(1536);
    $im->clear();
});

test('does not upscale small images', function () {
    $blob = makeImageBlob('jpeg', 400, 300);
    $file = UploadedFile::fake()->createWithContent('small.jpg', $blob);

    $path = (new ImageProcessor)->processUpload($file);

    $im = new Imagick;
    $im->readImageBlob(Storage::disk('public')->get($path));
    expect($im->getImageWidth())->toBe(400);
    expect($im->getImageHeight())->toBe(300);
    $im->clear();
});

test('strips EXIF metadata from output', function () {
    $im = new Imagick;
    $im->newImage(100, 100, 'red');
    $im->setImageFormat('jpeg');
    $im->setImageProperty('exif:Make', 'TestCamera');
    $im->setImageProperty('exif:GPSLatitude', '52/1, 23/1, 0/1');
    $blob = $im->getImageBlob();
    $im->clear();

    $file = UploadedFile::fake()->createWithContent('exif.jpg', $blob);

    $path = (new ImageProcessor)->processUpload($file);

    $out = new Imagick;
    $out->readImageBlob(Storage::disk('public')->get($path));
    $properties = $out->getImageProperties('exif:*');
    expect($properties)->toBeEmpty();
    $out->clear();
});

test('processBytes returns null on garbage input', function () {
    $path = (new ImageProcessor)->processBytes('not an image');

    expect($path)->toBeNull();
});

test('processBytes returns null on empty input', function () {
    $path = (new ImageProcessor)->processBytes('');

    expect($path)->toBeNull();
});

test('processBytes converts raw image bytes to WebP', function () {
    $path = (new ImageProcessor)->processBytes(makeImageBlob('jpeg', 800, 600));

    expect($path)->not->toBeNull();
    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
});

test('writes to a custom directory', function () {
    $file = UploadedFile::fake()->createWithContent('avatar.jpg', makeImageBlob('jpeg'));

    $path = (new ImageProcessor)->processUpload($file, 'avatars');

    expect($path)->toStartWith('avatars/');
    expect($path)->toEndWith('.webp');
});

test('processBytes accepts the four formats a download may be', function (string $format) {
    $path = (new ImageProcessor)->processBytes(makeImageBlob($format));

    expect($path)->toEndWith('.webp');

    $im = new Imagick;
    $im->readImageBlob(Storage::disk('public')->get($path));
    expect(strtolower($im->getImageFormat()))->toBe('webp');
    $im->clear();
})->with(['jpeg', 'png', 'webp', 'gif']);

test('processBytes keeps the first frame of an animated GIF', function () {
    $gif = new Imagick;
    foreach (['red', 'blue', 'green'] as $color) {
        $gif->newImage(60, 40, $color);
        $gif->setImageFormat('gif');
    }
    $blob = $gif->getImagesBlob();
    $gif->clear();

    $path = (new ImageProcessor)->processBytes($blob);

    $im = new Imagick;
    $im->readImageBlob(Storage::disk('public')->get($path));
    expect($im->getNumberImages())->toBe(1);
    expect($im->getImageWidth())->toBe(60);
    $im->clear();
});

test('processBytes refuses everything that is not a JPEG, PNG, WebP or GIF by its first bytes', function (string $bytes) {
    $path = (new ImageProcessor)->processBytes($bytes);

    expect($path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'MVG that draws a local file' => "push graphic-context\nviewbox 0 0 640 480\nimage over 0,0 0,0 'text:/etc/passwd'\npop graphic-context\n",
    'MVG that fetches a URL' => "push graphic-context\nviewbox 0 0 640 480\nfill 'url(https://example.com/x.jpg)'\npop graphic-context\n",
    'SVG' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"><rect width="20" height="20" fill="red"/></svg>',
    'SVG that embeds a local file' => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200"><image xlink:href="text:/etc/passwd" width="200" height="200"/></svg>',
    'MSL script' => '<?xml version="1.0" encoding="UTF-8"?><image><read filename="text:/etc/passwd"/></image>',
    'PostScript' => "%!PS-Adobe-3.0\n/Helvetica findfont 12 scalefont setfont\nshowpage\n",
    'PDF' => "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n",
    'plain text' => "root:x:0:0:root:/root:/bin/bash\n",
    'a path with a decoder prefix' => 'text:/etc/passwd',
    'HTML' => '<html><body><img src="x"></body></html>',
]);

test('processBytes refuses phone formats, which only an upload may be', function () {
    $heic = file_get_contents(__DIR__.'/../Fixtures/iphone-sample.heic');

    expect((new ImageProcessor)->processBytes($heic))->toBeNull();
    expect((new ImageProcessor)->processBytes(makeImageBlob('tiff')))->toBeNull();
    expect((new ImageProcessor)->processBytes(makeImageBlob('bmp')))->toBeNull();
});

test('bytes are read with the decoder of their real type only', function () {
    // Starts like a GIF, so it is handed to the GIF decoder and to no other,
    // whatever the rest of the file pretends to be.
    $path = (new ImageProcessor)->processBytes('GIF89a'.'<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"/>');

    expect($path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('an upload that is not an image is refused whatever its name says', function (string $bytes) {
    $file = UploadedFile::fake()->createWithContent('photo.jpg', $bytes);

    expect(fn () => (new ImageProcessor)->processUpload($file))
        ->toThrow(RuntimeException::class, 'Onbekend of beschadigd afbeeldingsformaat.');
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'SVG' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"><rect width="20" height="20" fill="red"/></svg>',
    'MVG' => "push graphic-context\nviewbox 0 0 640 480\nimage over 0,0 0,0 'text:/etc/passwd'\npop graphic-context\n",
    'plain text' => "root:x:0:0:root:/root:/bin/bash\n",
]);

test('uploads still accept TIFF and BMP', function (string $format) {
    $file = UploadedFile::fake()->createWithContent('photo.'.$format, makeImageBlob($format));

    $path = (new ImageProcessor)->processUpload($file);

    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
})->with(['tiff', 'bmp']);
