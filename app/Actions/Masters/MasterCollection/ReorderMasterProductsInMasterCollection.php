<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterCollection;

use App\Actions\Catalogue\Collection\SyncCollectionProductsPositionFromMaster;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollectionProductsOrder;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersEditAuthorisation;
use App\Models\Catalogue\Collection;
use App\Models\Masters\MasterCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class ReorderMasterProductsInMasterCollection extends OrgAction
{
    use WithMastersEditAuthorisation;

    private MasterCollection $masterCollection;

    /**
     * HELP-5247. Hand picks the order the collection webpages list their products in, for every
     * shop collection following this master collection. Master products left out of the list
     * lose their position, and the website shows them after the ordered ones, newest first.
     *
     * @param array{master_products: array<int, int>} $modelData
     */
    public function handle(MasterCollection $masterCollection, array $modelData): MasterCollection
    {
        $masterProductIds = array_values(array_unique(Arr::get($modelData, 'master_products', [])));
        $now              = now();

        DB::transaction(function () use ($masterCollection, $masterProductIds, $now) {
            DB::table('master_collection_product_positions')
                ->where('master_collection_id', $masterCollection->id)
                ->delete();

            foreach (array_chunk($masterProductIds, 500, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $index => $masterProductId) {
                    $rows[] = [
                        'master_collection_id' => $masterCollection->id,
                        'master_asset_id'      => $masterProductId,
                        'position'             => $index + 1,
                        'created_at'           => $now,
                        'updated_at'           => $now,
                    ];
                }
                DB::table('master_collection_product_positions')->insert($rows);
            }
        });

        Collection::where('master_collection_id', $masterCollection->id)
            ->with(['shop', 'webpage'])
            ->get()
            ->each(fn (Collection $collection) => SyncCollectionProductsPositionFromMaster::run($collection));

        return $masterCollection;
    }

    public function rules(): array
    {
        return [
            'master_products'   => ['present', 'array'],
            'master_products.*' => [
                'integer',
                Rule::in(
                    GetMasterCollectionProductsOrder::make()->masterProductsQuery($this->masterCollection)->pluck('master_assets.id')->all()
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
            'number_positioned' => DB::table('master_collection_product_positions')
                ->where('master_collection_id', $masterCollection->id)
                ->count(),
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
