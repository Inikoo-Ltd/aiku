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

class ReorderFamiliesInCollection extends OrgAction
{
    use WithCatalogueEditAuthorisation;

    private Collection $collection;

    /**
     * HELP-5247. Hand picks the order the family blocks of the collection webpage list its families
     * in. Families left out of the list lose their position and follow the ordered ones in their
     * department order. Refused while the collection takes its order from its master collection,
     * otherwise the next master reorder would silently undo the work.
     *
     * @param array{families: array<int, int>} $modelData
     */
    public function handle(Collection $collection, array $modelData): Collection
    {
        if ($collection->followsMasterWebsiteOrder()) {
            abort(403, 'This collection follows the master collection order, turn that off in the shop settings first');
        }

        $familyIds = array_values(array_unique(Arr::get($modelData, 'families', [])));

        DB::transaction(function () use ($collection, $familyIds) {
            DB::table('collection_has_models')
                ->where('collection_id', $collection->id)
                ->where('model_type', 'ProductCategory')
                ->whereNotIn('model_id', $familyIds)
                ->whereNotNull('position')
                ->update(['position' => null]);

            foreach ($familyIds as $index => $familyId) {
                DB::table('collection_has_models')
                    ->where('collection_id', $collection->id)
                    ->where('model_type', 'ProductCategory')
                    ->where('model_id', $familyId)
                    ->update(['position' => $index + 1]);
            }
        });

        if ($collection->webpage) {
            BreakWebpageCache::run($collection->webpage);
        }

        return $collection;
    }

    public function rules(): array
    {
        return [
            'families'   => ['present', 'array'],
            'families.*' => [
                'integer',
                Rule::exists('collection_has_models', 'model_id')
                    ->where('collection_id', $this->collection->id)
                    ->where('model_type', 'ProductCategory'),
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
                ->where('model_type', 'ProductCategory')
                ->whereNotNull('position')
                ->count(),
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
