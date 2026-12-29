<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Product;

use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dropshipping\TiktokUser;
use App\Models\Helpers\Media;
use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UploadProductImageToTiktok extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    private const int SIDE_IN_PIXELS = 480;
    private const int TIKTOK_MIN_SIDE_IN_PIXELS = 300;

    /**
     * TikTok refuses an image under 300 pixels a side and an animated one ("invalid params", or the file is too big),
     * and one refused image fails the whole product: a small image is enlarged and an animation goes as its first frame.
     * The image keeps its shape, so a long thin one can still come out under 300 on its short side. The request is built
     * outside the try: an error there must fail the upload, never send the placeholder below as the product's image.
     */
    public function handle(TiktokUser $tiktokUser, Media $media, $useCase = 'MAIN_IMAGE')
    {
        $image = $media->getImage()->resize(self::SIDE_IN_PIXELS, self::SIDE_IN_PIXELS, enlarge: min((int) $media->width, (int) $media->height) < self::TIKTOK_MIN_SIDE_IN_PIXELS);

        if ($media->is_animated) {
            $image->extension('jpg');
        }

        try {
            $imageUrl = GetImgProxyUrl::run($image);

            $tempPath = $this->temporaryPngPath();
            file_put_contents($tempPath, Http::timeout(30)->get($imageUrl)->throw()->body());

            $productData = [
                [
                    'name'     => 'data',
                    'contents' => fopen($tempPath, 'r'),
                    'filename' => basename($tempPath),
                    'headers'  => ['Content-Type' => mime_content_type($tempPath)],
                ],
                [
                    'name'     => 'use_case',
                    'contents' => $useCase,
                ],
            ];
        } catch (\Exception $e) {
            $fallbackUrl = "https://sf-static.tiktokcdn.com/obj/eden-sg/uhtyvueh7nulogpoguhm/tiktok-icon2.png";
            $tempPath = $this->temporaryPngPath();
            file_put_contents($tempPath, Http::timeout(30)->get($fallbackUrl)->throw()->body());

            $productData = [
                [
                    'name'     => 'data',
                    'contents' => fopen($tempPath, 'r'),
                    'filename' => basename($tempPath),
                    'headers'  => ['Content-Type' => 'image/png'],
                ],
                [
                    'name'     => 'use_case',
                    'contents' => $useCase,
                ],
            ];
        }

        try {
            return $tiktokUser->uploadProductImageToTiktok($productData);
        } finally {
            @unlink($tempPath);
        }
    }

    /**
     * tempnam creates the file it names, so appending an extension to it leaves that first file
     * behind as well: the name is only reserved, never used. Reserve it, drop it, keep the path.
     */
    private function temporaryPngPath(): string
    {
        $reserved = tempnam(sys_get_temp_dir(), 'tiktok_');
        @unlink($reserved);

        return $reserved.'.png';
    }
}
