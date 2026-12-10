<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 12 Sept 2025 13:09:42 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\TradeUnit;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithTradeUnitMediaEditAuthorisation;
use App\Actions\Traits\WithAttachMediaToModel;
use App\Actions\Traits\WithUploadModelImages;
use App\Actions\Traits\WithUploadedImagesResponse;
use App\Models\Goods\TradeUnit;
use Lorisleiva\Actions\ActionRequest;

class UploadImagesToTradeUnit extends OrgAction
{
    use WithTradeUnitMediaEditAuthorisation;
    use WithUploadModelImages;
    use WithUploadedImagesResponse;
    use WithAttachMediaToModel;


    public function handle(TradeUnit $model, string $scope, array $modelData, bool $updateDependants = false): array
    {
        $medias = $this->uploadImages($model, $scope, $modelData);

        foreach ($medias as $media) {
            $model->images()->updateExistingPivot($media->id, [
                'caption' => $model->name,
            ]);
        }

        if ($updateDependants) {
            UpdateTradeUnitImages::make()->updateDependencies($model);
        }

        return $medias;
    }

    public function rules(): array
    {
        return $this->imageUploadRules();
    }

    public function asController(TradeUnit $tradeUnit, ActionRequest $request): array
    {
        $this->initialisationFromGroup($tradeUnit->group, $request);

        return $this->handle($tradeUnit, 'image', $this->validatedData, true);
    }
}
