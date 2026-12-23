<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 23 Mar 2024 12:24:25 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\StockFamily;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithGoodsAuthorisation;
use App\Actions\Traits\WithExportData;
use App\Exports\Inventory\StockFamiliesExport;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportStockFamilies extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithExportData;
    use WithGoodsAuthorisation;

    /**
     * @throws \Throwable
     */
    public function handle(array $modelData, ?Organisation $organisation = null): BinaryFileResponse
    {
        $type = $modelData['type'];

        return $this->export(new StockFamiliesExport($organisation?->id), 'stock-families', $type);
    }

    /**
     * @throws \Throwable
     */
    public function asController(ActionRequest $request): BinaryFileResponse
    {
        $this->initialisationFromGroup(group(), $request);


        return $this->handle($this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function inOrganisation(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): BinaryFileResponse
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($this->validatedData, $organisation);
    }
}
