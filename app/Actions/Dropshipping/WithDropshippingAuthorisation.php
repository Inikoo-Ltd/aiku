<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 15 Feb 2025 10:48:15 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use Lorisleiva\Actions\ActionRequest;

trait WithDropshippingAuthorisation
{
    public function authorize(ActionRequest $request): bool
    {
        $this->canEdit = $request->user()->authTo($this->getCustomerClientPermissions('edit'));

        return $request->user()->authTo(
            [
                ...$this->getCustomerClientPermissions('view'),
                "accounting.{$this->shop->organisation_id}.view"
            ]
        );
    }

    /**
     * @return array<int, string>
     */
    protected function getCustomerClientPermissions(string $ability): array
    {
        $permissions = ["crm.{$this->shop->id}.$ability"];

        if ($this->shop->type === ShopTypeEnum::FULFILMENT) {
            $permissions[] = "fulfilment-shop.{$this->shop->fulfilment->id}.$ability";
        }

        return $permissions;
    }
}
