<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Json;

use App\Actions\Goods\ProductDevelopment\UI\CreateProductDevelopment;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Models\Goods\ProductDevelopment;
use Lorisleiva\Actions\ActionRequest;

/**
 * The suppliers a design section's labels, tags and boxes can be bought from, loaded when the picker opens. Only
 * purchasing sees the group's supplier list: agents and designers taking part in a development do not.
 */
class GetProductDevelopmentPackagingSupplierOptions extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    public function authorize(ActionRequest $request): bool
    {
        $productDevelopment = $request->route('productDevelopment');

        return $productDevelopment instanceof ProductDevelopment
            && $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function handle(ProductDevelopment $productDevelopment): array
    {
        return CreateProductDevelopment::supplierOptions($productDevelopment->group);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function asController(ProductDevelopment $productDevelopment, ActionRequest $request): array
    {
        $this->initialisationFromGroup($productDevelopment->group, $request);

        return $this->handle($productDevelopment);
    }
}
