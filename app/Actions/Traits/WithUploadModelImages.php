<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 12 Sept 2025 13:11:06 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 12 Sept 2025 13:12:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Generic helper to upload and attach images to any Eloquent model
 */

namespace App\Actions\Traits;

use App\Actions\Helpers\Media\ShrinkOversizedImage;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Actions\Helpers\Media\UpdateIsAnimatedMedia;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\CRM\WebUser;
use App\Models\Goods\TradeUnit;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterProductCategory;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Web\WebBlock;
use App\Models\Web\Website;
use Closure;
use Illuminate\Http\UploadedFile;

trait WithUploadModelImages
{
    use WithAttachMediaToModel;


    public function uploadImages(Group|Organisation|Shop|User|Webuser|Website|WebBlock|Product|MasterProductCategory|TradeUnit|MasterAsset|ProductCategory|MasterCollection|SupplierProduct $model, string $scope, array $modelData): array
    {
        $medias = [];

        foreach ($modelData['images'] as $imageFile) {
            $imageData = [
                'path'         => $imageFile->getPathName(),
                'originalName' => $imageFile->getClientOriginalName(),
                'extension'    => $imageFile->guessClientExtension(),
                'checksum'     => md5_file($imageFile->getPathName()),
            ];

            $media = StoreMediaFromFile::run($model, $imageData, $scope);
            $this->attachMediaToModel($model, $media, $scope);
            $medias[] = $media;
        }

        return $medias;
    }

    /**
     * Standard validation rules for image uploads.
     */
    public function imageUploadRules(): array
    {
        return [
            'images'   => ['required', 'array'],
            'images.*' => ["mimes:jpg,png,jpeg,gif", "max:50000", $this->animatedGifFramesRule()],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'images.*.mimes' => __('Only JPG, PNG or GIF images are allowed'),
        ];
    }

    /**
     * imgproxy adds up the pixels of every frame of an animation and answers 422 over its limit (PRE-241),
     * so such a GIF would be a broken picture on the websites and in the data feeds.
     */
    private function animatedGifFramesRule(): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail): void {
            if (!$file instanceof UploadedFile || $file->getMimeType() !== 'image/gif') {
                return;
            }

            $imageSize = @getimagesize($file->getPathname());
            if (!$imageSize || !$imageSize[0] || !$imageSize[1]) {
                return;
            }

            [$width, $height] = $imageSize;
            $frames    = UpdateIsAnimatedMedia::make()->countGifFrames($file->getPathname());
            $maxFrames = intdiv(ShrinkOversizedImage::MAX_PIXELS, $width * $height);

            if ($frames <= 1 || $frames <= $maxFrames) {
                return;
            }

            $fail(__('Animated GIF :name is too heavy to be shown: it has :frames frames of :width x :height pixels, and at that size the most is :max. Save it with fewer frames or smaller dimensions.', [
                'name'   => $file->getClientOriginalName(),
                'frames' => $frames,
                'width'  => $width,
                'height' => $height,
                'max'    => $maxFrames,
            ]));
        };
    }
}
