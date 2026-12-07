<?php

/*
 * author Arya Permana - Kirin
 * created on 08-07-2025-15h-37m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Catalogue\ProductCategory;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateFamiliesWithNoImage;
use App\Actions\Catalogue\WithUpdateWebImages;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Helpers\CanUpdateImages;
use App\Models\Catalogue\ProductCategory;
use App\Actions\Traits\WithHostedVideoUpload;
use Lorisleiva\Actions\ActionRequest;

class UpdateProductCategoryImages extends OrgAction
{
    use WithHostedVideoUpload;
    use WithCatalogueEditAuthorisation;
    use WithActionUpdate;
    use WithUpdateWebImages;
    use CanUpdateImages;

    public function handle(ProductCategory $productCategory, array $modelData): ProductCategory
    {
        $this->updateImages($productCategory, $modelData);

        $this->update($productCategory, $modelData);

        UpdateProductCategoryWebImages::run($productCategory);

        if ($productCategory->type == ProductCategoryTypeEnum::FAMILY) {
            ShopHydrateFamiliesWithNoImage::dispatch($productCategory->shop)->delay($this->hydratorsDelay);
        }

        return $productCategory;
    }

    public function rules(): array
    {
        return [
            'image_id'          => ['sometimes', 'nullable', 'exists:media,id'],
            'showcase_image_id' => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_art1'         => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_art2'         => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_art3'         => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_art4'         => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_art5'         => ['sometimes', 'nullable', 'exists:media,id'],
            'extra_desc_art1'   => ['sometimes', 'nullable', 'exists:media,id'],
            'extra_desc_art2'   => ['sometimes', 'nullable', 'exists:media,id'],
            'extra_desc_art3'   => ['sometimes', 'nullable', 'exists:media,id'],
            'extra_desc_art4'   => ['sometimes', 'nullable', 'exists:media,id'],
            'desc_video_url'    => ['sometimes', 'nullable'],
            ...$this->hostedVideoUploadRules(),
        ];
    }


    public function asController(ProductCategory $productCategory, ActionRequest $request): void
    {
        $this->initialisationFromShop($productCategory->shop, $request);

        $modelData = $this->queueHostedVideoUpload($productCategory, 'desc_video_url', $this->validatedData);

        if ($modelData !== null) {
            $this->handle($productCategory, $modelData);
        }
    }
}
