<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\Supplier;

use App\Models\SupplyChain\Supplier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5117: purchase orders and stock deliveries keep a copy of their supplier's name (parent_name), shown on every
 * staff list and board. It is the supplier's full name, official name then nickname, and follows the supplier when
 * its name, company, contact or nickname changes. Without a supplier it refreshes every order and delivery.
 */
class SyncSupplierNameOnOrders
{
    use AsAction;

    public string $commandSignature = 'suppliers:sync_name_on_orders';

    public function handle(?Supplier $supplier = null): int
    {
        $updated = 0;
        foreach (['purchase_orders', 'stock_deliveries'] as $table) {
            $updated += DB::update(
                "update $table set parent_name = suppliers.full_name
                from org_suppliers join suppliers on suppliers.id = org_suppliers.supplier_id
                where $table.parent_type = 'OrgSupplier' and $table.parent_id = org_suppliers.id
                and suppliers.full_name is not null and $table.parent_name is distinct from suppliers.full_name"
                .($supplier ? ' and suppliers.id = ?' : ''),
                $supplier ? [$supplier->id] : []
            );
        }

        return $updated;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $command->info('Supplier name refreshed on '.$this->handle().' purchase orders and stock deliveries');

        return 0;
    }
}
