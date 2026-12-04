<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 21:45:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Helpers\Images\GetPictureSources;
use App\Helpers\ImgProxy\Image;
use App\Http\Middleware\WithIrisInertia;
use App\Models\Helpers\Media;

function irisHeaderLogoResizer(): object
{
    return new class () {
        use WithIrisInertia {
            resizeHeaderLogo as public;
        }

        protected function findMediaFromImgProxyUrl(?string $url): ?Media
        {
            if (!$url) {
                return null;
            }

            $media = Mockery::mock(Media::class)->makePartial();
            $media->shouldReceive('getImage')->andReturnUsing(fn () => new Image()->make('media/'.$url.'.png'));

            return $media;
        }
    };
}

function irisHeaderLogoSources(string $file, int $width, int $height): array
{
    return GetPictureSources::run(new Image()->make('media/'.$file.'.png')->resize($width, $height));
}

test('the mobile header logo is served at its display height, not as the uploaded original', function () {
    $header = irisHeaderLogoResizer()->resizeHeaderLogo([
        'header' => ['data' => ['fieldValue' => [
            'logo'   => ['image' => ['source' => ['original' => 'desktop']]],
            'mobile' => ['logo' => ['height' => 80, 'image' => ['source' => ['original' => 'mobile']]]],
        ]]],
    ]);

    expect(data_get($header, 'header.data.fieldValue.logo.image.source'))->toBe(irisHeaderLogoSources('desktop', 160, 160))
        ->and(data_get($header, 'header.data.fieldValue.mobile.logo.image.source'))->toBe(irisHeaderLogoSources('mobile', 0, 80))
        ->and(data_get($header, 'header.data.fieldValue.mobile.logo.image.source.original_2x'))->not->toBeNull();
});

test('the mobile header logo uses the 50px default height when none is set', function () {
    $header = irisHeaderLogoResizer()->resizeHeaderLogo([
        'header' => ['data' => ['fieldValue' => [
            'mobile' => ['logo' => ['image' => ['source' => ['original' => 'mobile']]]],
        ]]],
    ]);

    expect(data_get($header, 'header.data.fieldValue.mobile.logo.image.source'))->toBe(irisHeaderLogoSources('mobile', 0, 50));
});

test('phones get the desktop logo resized to the mobile height when no mobile logo is uploaded', function () {
    $header = irisHeaderLogoResizer()->resizeHeaderLogo([
        'header' => ['data' => ['fieldValue' => [
            'logo'   => ['image' => ['source' => ['original' => 'desktop']]],
            'mobile' => ['logo' => ['height' => 100, 'image' => ['source' => null]]],
        ]]],
    ]);

    expect(data_get($header, 'header.data.fieldValue.logo.image.source'))->toBe(irisHeaderLogoSources('desktop', 160, 160))
        ->and(data_get($header, 'header.data.fieldValue.mobile.logo.image.source'))->toBe(irisHeaderLogoSources('desktop', 0, 100));
});

test('the mobile header logo height is kept between 30px and 120px', function (mixed $height, int $servedHeight) {
    $header = irisHeaderLogoResizer()->resizeHeaderLogo([
        'header' => ['data' => ['fieldValue' => [
            'mobile' => ['logo' => ['height' => $height, 'image' => ['source' => ['original' => 'mobile']]]],
        ]]],
    ]);

    expect(data_get($header, 'header.data.fieldValue.mobile.logo.image.source'))->toBe(irisHeaderLogoSources('mobile', 0, $servedHeight));
})->with([
    'huge'     => [400, 120],
    'tiny'     => [5, 30],
    'negative' => [-80, 30],
    'text'     => ['abc', 50],
]);
