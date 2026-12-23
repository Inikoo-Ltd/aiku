<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Actions\Traits\WithExportData;
use App\Exports\Inventory\OrgStockFifoChangesExport;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockFamily;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportOrgStockFifoChanges extends OrgAction
{
    use WithInventoryAuthorisation;
    use WithExportData;

    private Organisation|OrgStockFamily $parent;

    public function handle(OrgStock $orgStock): BinaryFileResponse
    {
        return $this->export(new OrgStockFifoChangesExport($orgStock), 'fifo-changes-'.$orgStock->slug, 'xlsx');
    }

    public function asController(Organisation $organisation, Warehouse $warehouse, OrgStock $orgStock, ActionRequest $request): BinaryFileResponse
    {
        $this->parent = $organisation;
        $this->initialisationFromWarehouse($warehouse, $request);
        abort_unless($orgStock->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($orgStock);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inStockFamily(Organisation $organisation, Warehouse $warehouse, OrgStockFamily $orgStockFamily, OrgStock $orgStock, ActionRequest $request): BinaryFileResponse
    {
        $this->parent = $orgStockFamily;
        $this->initialisationFromWarehouse($warehouse, $request);
        abort_unless($orgStock->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($orgStock);
    }
}
