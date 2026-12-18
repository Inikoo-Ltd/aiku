<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\TextVersion;

use App\Actions\OrgAction;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Shop;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;

class CheckCatalogueTextVersions extends OrgAction
{
    public function handle(Shop $shop, string $modelType, int $modelId): void
    {
        CatalogueTextVersion::where('shop_id', $shop->id)
            ->where('model_type', $modelType)
            ->where('model_id', $modelId)
            ->whereNull('checked_at')
            ->update(['checked_at' => now(), 'review_reason' => null]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "web.{$this->shop->id}.edit",
            "products.{$this->shop->id}.edit",
            'group-webmaster.edit',
        ]);
    }

    public function rules(): array
    {
        return ['model_type' => ['required', 'in:Product,ProductCategory'], 'model_id' => ['required', 'integer']];
    }

    public function asController(Shop $shop, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromShop($shop, $request);
        $this->handle($shop, $this->validatedData['model_type'], (int) $this->validatedData['model_id']);

        return response()->json(['ok' => true]);
    }
}
