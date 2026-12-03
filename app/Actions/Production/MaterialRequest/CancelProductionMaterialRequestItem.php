<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\MaterialRequest;

use App\Actions\Dispatching\ProductionMaterials\DeliverProductionMaterialRequestItem;
use App\Actions\OrgAction;
use App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum;
use App\Models\Production\Production;
use App\Models\Production\ProductionMaterialRequestItem;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class CancelProductionMaterialRequestItem extends OrgAction
{
    /**
     * The factory no longer needs a line it asked for (HELP-5073): it leaves the warehouse's To bring
     * list and shows as cancelled under Done. Once any of it is brought it can only be edited.
     */
    public function handle(ProductionMaterialRequestItem $item, ?User $user): ProductionMaterialRequestItem
    {
        return DB::transaction(function () use ($item, $user) {
            $item = ProductionMaterialRequestItem::lockForUpdate()->findOrFail($item->id);

            if ($item->state !== ProductionMaterialRequestItemStateEnum::PENDING) {
                throw ValidationException::withMessages(['item' => __('This material is no longer waiting to be brought')]);
            }
            if ((float) $item->delivered_skos > 0) {
                throw ValidationException::withMessages(['item' => __('Part of it is already brought: change the quantity instead')]);
            }

            $item->update([
                'state'                => ProductionMaterialRequestItemStateEnum::CANCELLED,
                'cancelled_at'         => now(),
                'cancelled_by_user_id' => $user?->id,
            ]);

            DeliverProductionMaterialRequestItem::settleRequest($item);

            return $item;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return MaterialsCheckAuthorisation::canChangeRequestItem($request->user(), $request->route('productionMaterialRequestItem'));
    }

    public function action(ProductionMaterialRequestItem $item, ?User $user = null): ProductionMaterialRequestItem
    {
        $this->asAction = true;
        $this->initialisationFromProduction($item->request->production, []);

        return $this->handle($item, $user);
    }

    public function asController(Production $production, ProductionMaterialRequestItem $productionMaterialRequestItem, ActionRequest $request): ProductionMaterialRequestItem
    {
        if ($productionMaterialRequestItem->request->production_id !== $production->id) {
            abort(404);
        }
        $this->initialisationFromProduction($production, $request);

        return $this->handle($productionMaterialRequestItem, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
