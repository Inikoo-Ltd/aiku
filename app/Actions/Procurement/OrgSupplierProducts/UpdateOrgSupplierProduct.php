<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 11 Aug 2024 16:05:57 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgSupplierProducts;

use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgAgent\Hydrators\OrgAgentHydrateOrgSupplierProducts;
use App\Actions\Procurement\OrgSupplier\Hydrators\OrgSupplierHydrateOrgSupplierProducts;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrgSupplierProducts;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Procurement\OrgSupplierProduct\OrgSupplierProductStateEnum;
use App\Models\Procurement\OrgSupplierProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateOrgSupplierProduct extends OrgAction
{
    use WithProcurementEditAuthorisation;
    use WithActionUpdate;


    public function handle(OrgSupplierProduct $orgSupplierProduct, $modelData = []): OrgSupplierProduct
    {
        $orgSupplierProduct = $this->update($orgSupplierProduct, $modelData);

        if ($orgSupplierProduct->wasChanged(['state', 'is_available'])) {
            OrganisationHydrateOrgSupplierProducts::dispatch($orgSupplierProduct->organisation);
            OrgSupplierHydrateOrgSupplierProducts::dispatch($orgSupplierProduct->orgSupplier);
            if ($orgSupplierProduct->org_agent_id) {
                OrgAgentHydrateOrgSupplierProducts::dispatch($orgSupplierProduct->orgAgent);
            }
        }


        return $orgSupplierProduct;
    }

    public function rules(ActionRequest $request): array
    {
        return [
            'source_id' => 'sometimes|nullable|string|max:64',
            'status'    => ['sometimes', 'required', 'boolean'],
            'state'     => ['sometimes', 'required', Rule::enum(OrgSupplierProductStateEnum::class)],
            'is_available'    => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function asController(OrgSupplierProduct $orgSupplierProduct, ActionRequest $request): OrgSupplierProduct
    {
        $this->initialisation($orgSupplierProduct->organisation, $request);

        return $this->handle($orgSupplierProduct, $this->validatedData);
    }

    public function action(OrgSupplierProduct $orgSupplierProduct, $modelData, $hydratorsDelay = 0): OrgSupplierProduct
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisation($orgSupplierProduct->organisation, $modelData);

        return $this->handle($orgSupplierProduct, $this->validatedData);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonResponse(OrgSupplierProduct $orgSupplierProduct): array
    {
        return $orgSupplierProduct->only(['id', 'slug', 'status', 'state', 'is_available']);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
