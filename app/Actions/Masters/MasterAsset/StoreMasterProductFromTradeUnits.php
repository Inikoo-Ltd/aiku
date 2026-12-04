<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 27 Dec 2024 21:46:46 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset;

use App\Actions\OrgAction;
use App\Actions\Masters\MasterAsset\Hydrators\MasterAssetHydrateLabelInfoFromTradeUnits;
use App\Actions\Masters\MasterShop\Hydrators\MasterShopHydrateMasterAssets;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateMasterAssets;
use App\Actions\Traits\Authorisations\WithMastersEditAuthorisation;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithAttachMediaToModel;
use App\Actions\Traits\WithMasterAssetTradeUnits;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class StoreMasterProductFromTradeUnits extends OrgAction
{
    use WithNoStrictRules;
    use WithMastersEditAuthorisation;
    use WithAttachMediaToModel;
    use WithMasterAssetTradeUnits;

    /**
     * @var \App\Models\Masters\MasterProductCategory
     */
    private MasterProductCategory $masterFamily;

    /**
     * @throws \Throwable
     */
    public function handle(MasterProductCategory $parent, array $modelData): MasterAsset
    {
        $tradeUnits   = Arr::pull($modelData, 'trade_units', []);
        $shopProducts = Arr::pull($modelData, 'shop_products', []);
        data_forget($modelData, 'masterShop');

        $hasOneTradeUnit = count($tradeUnits) == 1;

        if (!Arr::get($modelData, 'has_independent_units', false)) {
            data_set(
                $modelData,
                'units',
                $this->getUnitsFromTradeUnits($tradeUnits)['units'] ?? Arr::get($modelData, 'units', 1)
            );
        }

        if (!Arr::has($modelData, 'unit') && $hasOneTradeUnit) {
            data_set($modelData, 'unit', Arr::get($tradeUnits, '0.type'));
        }

        $is_for_sale = true;
        if (Arr::has($modelData, 'is_for_sale')) {
            $is_for_sale = Arr::get($modelData, 'is_for_sale');
        }

        $masterAsset = DB::transaction(function () use ($parent, $modelData, $tradeUnits, $shopProducts, $is_for_sale) {
            $data = [
                'code'                 => Arr::get($modelData, 'code'),
                'name'                 => Arr::get($modelData, 'name'),
                'unit'                 => Arr::get($modelData, 'unit'),
                'description'          => Arr::get($modelData, 'description'),
                'description_title'    => Arr::get($modelData, 'description_title'),
                'description_extra'    => Arr::get($modelData, 'description_extra'),
                'units'                => Arr::get($modelData, 'units', 1),
                'has_independent_units' => Arr::get($modelData, 'has_independent_units', false),
                'marketing_weight'     => Arr::get($modelData, 'marketing_weight', 0),
                'gross_weight'         => Arr::get($modelData, 'gross_weight', 0),
                'marketing_dimensions' => Arr::get($modelData, 'marketing_dimensions', []),
                'type'                 => MasterAssetTypeEnum::PRODUCT,
                'trade_units'          => $tradeUnits,
                'shop_products'        => $shopProducts,
                'is_minion_variant'    => Arr::get($modelData, 'is_minion_variant', false),
                'is_for_sale'          => $is_for_sale,
                'master_prices'        => Arr::get($modelData, 'master_prices'),
                'master_rrps'          => Arr::get($modelData, 'master_rrps'),
            ];

            $masterAsset = StoreMasterAsset::make()->action($parent, $data);

            if (Arr::has($modelData, 'image') && !$masterAsset->is_single_trade_unit) {
                $medias = UploadImagesToMasterProduct::run($masterAsset, 'image', [
                    'images' => [
                        Arr::get($modelData, 'image')
                    ]
                ]);

                UpdateMasterProductImages::run($masterAsset, [
                    'image_id' => Arr::get($medias, '0.id')
                ]);
            }

            $masterAsset->refresh();

            return $masterAsset;
        });

        MasterAssetHydrateLabelInfoFromTradeUnits::run($masterAsset);

        MasterShopHydrateMasterAssets::dispatch($masterAsset->masterShop)->delay($this->hydratorsDelay);
        GroupHydrateMasterAssets::dispatch($parent->group)->delay($this->hydratorsDelay);


        return $masterAsset;
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->get('is_minion_variant'))) {
            // Typecast since got string from FE
            $this->set('is_minion_variant', match (strtolower($this->get('is_minion_variant'))) {
                'true'  => true,
                default => false,
            });
        }

        if (is_string($this->get('is_for_sale'))) {
            // Typecast since got string from FE
            $this->set('is_for_sale', match (strtolower($this->get('is_for_sale'))) {
                'true'  => true,
                default => false,
            });
        }

        if ($this->get('master_prices')) {
            $this->set('master_prices', collect($this->get('master_prices'))->map(fn ($item) => [
                'value'         => Arr::get($item, 'value'),
                'independent'   => filter_var(Arr::get($item, 'independent'), FILTER_VALIDATE_BOOLEAN),
            ])->toArray());
        }

        if ($this->get('master_rrps')) {
            $this->set('master_rrps', collect($this->get('master_rrps'))->map(fn ($item) => [
                'value'         => Arr::get($item, 'value'),
                'independent'   => filter_var(Arr::get($item, 'independent'), FILTER_VALIDATE_BOOLEAN),
            ])->toArray());
        }
    }

    public function rules(): array
    {
        return [
            'code'                   => [
                'required',
                'max:32',
                new AlphaDashDot(),
                new IUnique(
                    table: 'master_assets',
                    extraConditions: [
                        ['column' => 'master_shop_id', 'value' => $this->masterFamily->master_shop_id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                    ]
                ),
            ],
            'name'                   => ['required', 'string'],
            'unit'                   => ['sometimes', 'string'],
            'units'                  => ['sometimes', 'numeric', 'gt:0'],
            'has_independent_units'  => ['sometimes', 'boolean'],
            'description'            => ['sometimes', 'string', 'nullable'],
            'description_title'      => ['sometimes', 'string', 'nullable'],
            'description_extra'      => ['sometimes', 'string', 'nullable'],
            'price'                  => ['sometimes', 'numeric', 'min:0'],
            'rrp'                    => ['sometimes', 'numeric', 'min:0'],
            'marketing_weight'       => ['sometimes', 'numeric', 'min:0'],
            'trade_units'            => [
                'required',
                'array'
            ],
            'trade_units.*.id'       => [
                'required',
                'integer',
                'exists:trade_units,id'
            ],
            'trade_units.*.quantity' => [
                'required',
                'numeric',
                'gt:0'
            ],
            'shop_products'          => ['sometimes', 'array'],
            'shop_products.*.price'  => [
                'required',
                'numeric',
                'min:0'
            ],
            'shop_products.*.rrp'    => [
                'required',
                'numeric',
                'min:0'
            ],
            'shop_products.*.create_in_shop'    => [
                'required',
                'string',
            ],
            'image'                  => ["sometimes", "mimes:jpg,png,jpeg,gif", "max:50000"],
            'gross_weight'           => ['sometimes', 'numeric', 'min:0'],
            'marketing_dimensions'   => ['sometimes'],
            'masterShop'             => ['sometimes'],
            'is_minion_variant'      => ['required', 'boolean'],
            'is_for_sale'            => ['required', 'boolean'],
            // Master Prices
            'master_prices'                => ['sometimes', 'array'],
            'master_prices.*.value'        => ['sometimes', 'nullable', 'numeric', 'gte:0'],
            'master_prices.*.independent'  => ['sometimes', 'boolean'],
            // Master RRPs | This is per unit btw
            'master_rrps'                   => ['sometimes', 'array'],
            'master_rrps.*.value'           => ['sometimes', 'nullable', 'numeric', 'gte:0'],
            'master_rrps.*.independent'     => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function afterValidator(Validator $validator): void
    {
        if ($this->strict) {
            $this->validateTradeUnitQuantities($validator, Arr::get($validator->getData(), 'trade_units') ?? []);
        }
    }

    public function action(MasterProductCategory $masterFamily, array $modelData, int $hydratorsDelay = 0, $strict = true, $audit = true): MasterAsset
    {
        if (!$audit) {
            MasterAsset::disableAuditing();
        }
        $this->masterFamily = $masterFamily;

        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->strict         = $strict;

        $this->initialisationFromGroup($masterFamily->group, $modelData);

        return $this->handle($masterFamily, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function asController(MasterProductCategory $masterFamily, ActionRequest $request): MasterAsset
    {

        $this->masterFamily = $masterFamily;

        $this->initialisationFromGroup($masterFamily->group, $request);

        return $this->handle($masterFamily, $this->validatedData);
    }
}
