<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-12 10:20
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Traits\Authorisations;

use App\Models\Procurement\PurchaseOrder;
use Lorisleiva\Actions\ActionRequest;

trait WithPurchaseOrderAgentOnlyAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $purchaseOrder       = $request->route('purchaseOrder');
        $agentOrganisationId = $purchaseOrder instanceof PurchaseOrder && $purchaseOrder->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null && $request->user()->authTo("procurement.$agentOrganisationId.edit");
    }
}
