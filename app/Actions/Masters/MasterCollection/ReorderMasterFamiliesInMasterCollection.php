<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterCollection;

use App\Actions\Catalogue\Collection\SyncCollectionWebsiteOrderFromMaster;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollectionFamiliesOrder;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersEditAuthorisation;
use App\Models\Catalogue\Collection;
use App\Models\Masters\MasterCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class ReorderMasterFamiliesInMasterCollection extends OrgAction
{
    use WithMastersEditAuthorisation;

    private MasterCollection $masterCollection;

    /**
     * HELP-5247. Hand picks the order the family blocks of the collection webpages list their
     * families in, for every shop collection following this master collection. Master families
     * left out of the list lose their position and follow the ordered ones in their department order.
     *
     * @param array{master_families: array<int, int>} $modelData
     */
    public function handle(MasterCollection $masterCollection, array $modelData): MasterCollection
    {
        $masterFamilyIds = array_values(array_unique(Arr::get($modelData, 'master_families', [])));

        DB::transaction(function () use ($masterCollection, $masterFamilyIds) {
            DB::table('master_collection_has_models')
                ->where('master_collection_id', $masterCollection->id)
                ->where('model_type', 'MasterProductCategory')
                ->whereNotIn('model_id', $masterFamilyIds)
                ->whereNotNull('position')
                ->update(['position' => null]);

            foreach ($masterFamilyIds as $index => $masterFamilyId) {
                DB::table('master_collection_has_models')
                    ->where('master_collection_id', $masterCollection->id)
                    ->where('model_type', 'MasterProductCategory')
                    ->where('model_id', $masterFamilyId)
                    ->update(['position' => $index + 1]);
            }
        });

        Collection::where('master_collection_id', $masterCollection->id)
            ->with(['shop', 'webpage'])
            ->get()
            ->each(fn (Collection $collection) => SyncCollectionWebsiteOrderFromMaster::run($collection));

        return $masterCollection;
    }

    public function rules(): array
    {
        return [
            'master_families'   => ['present', 'array'],
            'master_families.*' => [
                'integer',
                Rule::in(
                    GetMasterCollectionFamiliesOrder::make()->masterFamiliesQuery($this->masterCollection)->pluck('master_product_categories.id')->all()
                ),
            ],
        ];
    }

    public function asController(MasterCollection $masterCollection, ActionRequest $request): MasterCollection
    {
        $this->masterCollection = $masterCollection;
        $this->initialisationFromGroup($masterCollection->group, $request);

        return $this->handle($masterCollection, $this->validatedData);
    }

    public function action(MasterCollection $masterCollection, array $modelData): MasterCollection
    {
        $this->masterCollection = $masterCollection;
        $this->asAction         = true;
        $this->initialisationFromGroup($masterCollection->group, $modelData);

        return $this->handle($masterCollection, $this->validatedData);
    }

    public function jsonResponse(MasterCollection $masterCollection): array
    {
        return [
            'id'                => $masterCollection->id,
            'number_positioned' => DB::table('master_collection_has_models')
                ->where('master_collection_id', $masterCollection->id)
                ->where('model_type', 'MasterProductCategory')
                ->whereNotNull('position')
                ->count(),
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
