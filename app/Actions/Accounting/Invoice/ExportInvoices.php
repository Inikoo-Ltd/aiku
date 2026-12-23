<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 24 Apr 2023 20:23:18 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Invoice;

use App\Actions\OrgAction;
use App\Actions\Traits\WithExportData;
use App\Exports\Accounting\InvoicesExport;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Actions\Traits\Authorisations\WithAccountingModuleAuthorisation;

class ExportInvoices extends OrgAction
{
    use WithExportData;
    use WithAccountingModuleAuthorisation;

    /**
     * @throws \Throwable
     */
    public function handle(array $modelData): BinaryFileResponse
    {
        $type = $modelData['type'];

        return $this->export(new InvoicesExport($this->organisation->id), 'invoices', $type);
    }


    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:pdf,xlsx,csv'],

        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(Organisation $organisation, ActionRequest $request): BinaryFileResponse
    {
        $this->initialisation($organisation, $request);
        return $this->handle($this->validatedData);
    }
}
