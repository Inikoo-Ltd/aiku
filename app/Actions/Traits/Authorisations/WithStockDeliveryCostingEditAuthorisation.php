<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 01 Oct 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits\Authorisations;

use App\Models\GoodsIn\StockDelivery;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

trait WithStockDeliveryCostingEditAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canEditStockDeliveryCosting($request->user(), $this->costingStockDelivery($request), $this->organisation->id);
    }

    protected function canEditStockDeliveryCosting(User $user, ?StockDelivery $stockDelivery, int $organisationId): bool
    {
        if (Arr::has($stockDelivery?->data ?? [], 'costing_reopened')) {
            return $stockDelivery->canUpdateCosting($user);
        }

        return $user->authTo([
            "procurement.$organisationId.edit",
            "accounting.$organisationId.edit",
            "org-supervisor.$organisationId.accounting",
        ]);
    }

    private function costingStockDelivery(ActionRequest $request): ?StockDelivery
    {
        return $request->route('stockDelivery')
            ?? $request->route('stockDeliveryItem')?->stockDelivery
            ?? $request->route('stockDeliveryCost')?->stockDelivery;
    }
}
