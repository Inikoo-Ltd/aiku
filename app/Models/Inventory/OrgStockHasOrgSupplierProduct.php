<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 15 Nov 2024 19:52:45 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Inventory;

use App\Enums\Procurement\OrgSupplierProduct\OrgSupplierProductStateEnum;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use App\Models\Procurement\OrgSupplierProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_has_supplier_product_id
 * @property int $org_stock_id
 * @property int|null $org_supplier_product_id
 * @property bool $status
 * @property int $local_priority
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Inventory\OrgStock|null $orgStock
 * @property-read OrgSupplierProduct|null $orgSupplierProduct
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrgStockHasOrgSupplierProduct newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrgStockHasOrgSupplierProduct newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrgStockHasOrgSupplierProduct query()
 * @mixin \Eloquent
 */
class OrgStockHasOrgSupplierProduct extends Model
{
    protected $table = 'org_stock_has_org_supplier_products';

    protected $casts = [
    ];

    protected $guarded = [];

    public function orgStock(): BelongsTo
    {
        return $this->belongsTo(OrgStock::class);
    }

    public function orgSupplierProduct(): BelongsTo
    {
        return $this->belongsTo(OrgSupplierProduct::class);
    }

    /**
     * SQL true when another supplier that can still be ordered from (product live, supplier not archived) is preferred over this link for the same SKO
     * (a higher local_priority). A tie prefers nobody, so nothing is outranked.
     */
    public static function outrankedSql(string $link): string
    {
        return "exists (select 1 from org_stock_has_org_supplier_products rival_link
            join org_supplier_products rival on rival.id = rival_link.org_supplier_product_id
                and rival.state = '".OrgSupplierProductStateEnum::ACTIVE->value."' and rival.is_available
            join supplier_products rival_sp on rival_sp.id = rival.supplier_product_id and rival_sp.deleted_at is null and rival_sp.is_available
                and rival_sp.state not in ('".SupplierProductStateEnum::DISCONTINUING->value."', '".SupplierProductStateEnum::DISCONTINUED->value."')
            join suppliers rival_supplier on rival_supplier.id = rival_sp.supplier_id and rival_supplier.status
            where rival_link.org_stock_id = $link.org_stock_id and rival_link.status and rival_link.id <> $link.id
                and coalesce(rival_link.local_priority, 0) > coalesce($link.local_priority, 0)
                and not exists (select 1 from org_suppliers rival_org_supplier where rival_org_supplier.id = rival.org_supplier_id and not rival_org_supplier.status))";
    }

}
