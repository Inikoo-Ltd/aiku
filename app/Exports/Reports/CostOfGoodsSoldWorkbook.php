<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Exports\Reports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CostOfGoodsSoldWorkbook implements Export, WithMultipleSheets
{
    public function __construct(
        protected int $organisationId,
        protected string $startDate,
        protected string $endDate,
    ) {
    }

    public function sheets(): array
    {
        $rows = (new CostOfGoodsSoldByProductExport($this->organisationId, $this->startDate, $this->endDate))->queryProductRows();

        return [
            new CostOfGoodsSoldByProductExport($this->organisationId, $this->startDate, $this->endDate, CostOfGoodsSoldByProductExport::BY_MONTH, $rows),
            new CostOfGoodsSoldByProductExport($this->organisationId, $this->startDate, $this->endDate, CostOfGoodsSoldByProductExport::BY_FAMILY, $rows),
            new CostOfGoodsSoldByProductExport($this->organisationId, $this->startDate, $this->endDate, CostOfGoodsSoldByProductExport::BY_PRODUCT, $rows),
            new CostOfGoodsSoldCostsToFixExport($this->organisationId, $this->startDate, $this->endDate),
        ];
    }
}
