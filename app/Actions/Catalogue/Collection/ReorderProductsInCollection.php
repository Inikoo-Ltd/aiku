<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Collection;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Models\Catalogue\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class ReorderProductsInCollection extends OrgAction
{
    use WithCatalogueEditAuthorisation;

    private Collection $collection;

    /**
     * HELP-5247. Hand picks the order the collection webpage lists its products in. Products left
     * out of the list lose their position and the website shows them after the ordered ones,
     * newest first. Refused while the collection takes its order from its master collection,
     * otherwise the next master reorder would silently undo the work.
     *
     * @param array{products: array<int, int>} $modelData
     */
    public function handle(Collection $collection, array $modelData): Collection
    {
        if ($collection->followsMasterProductOrder()) {
            abort(403, 'This collection follows the master collection product order, turn that off in the shop settings first');
        }

        $productIds = array_values(array_unique(Arr::get($modelData, 'products', [])));

        DB::transaction(function () use ($collection, $productIds) {
            DB::table('collection_has_models')
                ->where('collection_id', $collection->id)
                ->where('model_type', 'Product')
                ->whereNotIn('model_id', $productIds)
                ->whereNotNull('position')
                ->update(['position' => null]);

            foreach ($productIds as $index => $productId) {
                DB::table('collection_has_models')
                    ->where('collection_id', $collection->id)
                    ->where('model_type', 'Product')
                    ->where('model_id', $productId)
                    ->update(['position' => $index + 1]);
            }
        });

        BreakWebpageCache::run($collection->webpage);

        return $collection;
    }

    public function rules(): array
    {
        return [
            'products'   => ['present', 'array'],
            'products.*' => [
                'integer',
                Rule::exists('collection_has_models', 'model_id')
                    ->where('collection_id', $this->collection->id)
                    ->where('model_type', 'Product'),
            ],
        ];
    }

    public function asController(Collection $collection, ActionRequest $request): Collection
    {
        $this->collection = $collection;
        $this->initialisationFromShop($collection->shop, $request);

        return $this->handle($collection, $this->validatedData);
    }

    public function action(Collection $collection, array $modelData): Collection
    {
        $this->collection = $collection;
        $this->asAction   = true;
        $this->initialisationFromShop($collection->shop, $modelData);

        return $this->handle($collection, $this->validatedData);
    }

    public function jsonResponse(Collection $collection): array
    {
        return [
            'id'                => $collection->id,
            'number_positioned' => DB::table('collection_has_models')
                ->where('collection_id', $collection->id)
                ->where('model_type', 'Product')
                ->whereNotNull('position')
                ->count(),
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
