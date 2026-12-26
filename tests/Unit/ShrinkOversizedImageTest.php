<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 21:45:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Helpers\Media\ShrinkOversizedImage;

function writeTestImage(int $width, int $height, string $extension): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height - 1, imagecolorallocate($image, 200, 30, 30));
    $path = sys_get_temp_dir().'/shrink-test-'.uniqid().'.'.$extension;
    $extension === 'png' ? imagepng($image, $path) : imagejpeg($image, $path, 80);
    imagedestroy($image);

    return $path;
}

test('an image within the imgproxy limit is stored as it is', function () {
    $path = writeTestImage(1600, 1600, 'jpg');

    expect(ShrinkOversizedImage::run($path))->toBeNull();

    unlink($path);
});

test('an image over the imgproxy limit is scaled down to fit it, keeping its format and proportions', function (string $extension, int $imageType) {
    $path = writeTestImage(12000, 9000, $extension);

    $shrunkPath = ShrinkOversizedImage::run($path);

    expect($shrunkPath)->not->toBeNull();
    [$width, $height, $type] = getimagesize($shrunkPath);
    expect($width * $height)->toBeLessThanOrEqual(ShrinkOversizedImage::MAX_PIXELS)
        ->and($width * $height)->toBeGreaterThan(ShrinkOversizedImage::MAX_PIXELS * 0.99)
        ->and(round($width / $height, 2))->toBe(round(12000 / 9000, 2))
        ->and($type)->toBe($imageType)
        ->and(getimagesize($path)[0])->toBe(12000);

    unlink($path);
    unlink($shrunkPath);
})->with([
    'jpeg' => ['jpg', IMAGETYPE_JPEG],
    'png'  => ['png', IMAGETYPE_PNG],
]);

test('raising the memory limit never lowers a higher limit or removes an unlimited one', function (string $current, string|false $previous, string $after) {
    $original = ini_get('memory_limit');

    try {
        ini_set('memory_limit', $current);

        expect(raiseMemoryLimit('6G'))->toBe($previous)
            ->and(ini_get('memory_limit'))->toBe($after);
    } finally {
        ini_set('memory_limit', $original);
    }
})->with([
    'unlimited' => ['-1', false, '-1'],
    'higher'    => ['8G', false, '8G'],
    'equal'     => ['6144M', false, '6144M'],
    'lower'     => ['5G', '5G', '6G'],
]);
