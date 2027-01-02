<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 25 Jun 2024 12:45:05 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Web\ModelHasWebBlocks;

use App\Actions\Helpers\Video\VimeoVideos;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\WebBlock\StoreWebBlock;
use App\Actions\Web\WebBlockHistory\StoreWebBlockHistory;
use App\Actions\Web\Webpage\ReorderWebBlocks;
use App\Actions\Web\Webpage\EnforceFamilyWebBlocksOrder;
use App\Actions\Web\Webpage\UpdateWebpageContent;
use App\Http\Resources\Web\WebpageResource;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Models\Web\WebBlockType;
use App\Models\Web\Webpage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreModelHasWebBlock extends OrgAction
{
    use WithWebEditAuthorisation;

    public function handle(Webpage $webpage, array $modelData): ModelHasWebBlocks
    {
        $position = Arr::pull($modelData, 'position', $webpage->modelHasWebBlocks()->max('position') + 1);
        $webBlocks = $webpage->modelHasWebBlocks()->orderBy('position')->get();

        if (!$webBlocks->isEmpty() && $position < $webpage->modelHasWebBlocks()->max('position')) {
            $positions = [];

            /** @var ModelHasWebBlocks $block */
            foreach ($webBlocks as $block) {
                if ($block->position >= $position) {
                    $positions[$block->webBlock->id] = ['position' => $block->position + 1];
                } else {
                    $positions[$block->webBlock->id] = ['position' => $block->position];
                }
            }

            ReorderWebBlocks::make()->action($webpage, ['positions' => $positions]);
        }

        $webBlockType = WebBlockType::find($modelData['web_block_type_id']);

        $webBlockData = $modelData;
        if (Arr::exists($modelData, 'layout')) {
            data_set($webBlockData, 'layout', Arr::pull($modelData, 'layout'));
        }
        $webBlock = StoreWebBlock::run($webBlockType, $webBlockData);

        /** @var ModelHasWebBlocks $modelHasWebBlock */
        $modelHasWebBlock = $webpage->modelHasWebBlocks()->create(
            [
                'group_id'        => $webpage->group_id,
                'organisation_id' => $webpage->organisation_id,
                'shop_id'         => $webpage->shop_id,
                'website_id'      => $webpage->website_id,
                'webpage_id'      => $webpage->id,
                'position'        => $position,
                'model_id'        => $webpage->id,
                'model_type'      => class_basename(Webpage::class),
                'web_block_id'    => $webBlock->id,
            ]
        );
        StoreWebBlockHistory::make()->action($modelHasWebBlock, [
            'layout' => $webBlock->layout,
        ]);

        EnforceFamilyWebBlocksOrder::run($webpage);
        UpdateWebpageContent::run($webpage->refresh());

        return $modelHasWebBlock->refresh();
    }

    public function rules(): array
    {
        return [
            'web_block_type_id' => [
                'required',
                Rule::Exists('web_block_types', 'id')->where('group_id', $this->organisation->group_id)
            ],
            'position' => [
                'sometimes'
            ],
            'layout' => [
                'sometimes'
            ],
        ];
    }

    public function asController(Webpage $webpage, ActionRequest $request): ModelHasWebBlocks
    {

        $this->initialisationFromShop($webpage->shop, $request);
        VimeoVideos::rejectNewOnWebpage($webpage, $this->validatedData);

        return $this->handle($webpage, $this->validatedData);
    }

    public function action(Webpage $webpage, array $modelData): ModelHasWebBlocks
    {
        $this->asAction = true;

        $this->initialisationFromShop($webpage->shop, $modelData);

        return $this->handle($webpage, $this->validatedData);
    }

    public function jsonResponse(ModelHasWebBlocks $modelHasWebBlock): WebpageResource
    {
        return new WebpageResource($modelHasWebBlock->webpage);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

}
