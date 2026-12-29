<?php

/*
 * author Arya Permana - Kirin
 * created on 10-07-2025-16h-13m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dispatching\Box;

use App\Actions\Dispatching\Box\UI\BoxFormFields;
use App\Actions\Traits\Authorisations\WithOrganisationDispatchingEditAuthorisation;
use App\Actions\OrgAction;
use App\Models\Dispatching\Box;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreBox extends OrgAction
{
    use WithOrganisationDispatchingEditAuthorisation;
    use AsAction;
    use WithAttributes;

    public function handle(Organisation $organisation, array $modelData): Box
    {
        data_set($modelData, 'dimension', $modelData['width'].'x'.$modelData['depth'].'x'.$modelData['height']);
        data_set($modelData, 'group_id', $organisation->group_id);

        return $organisation->boxes()->create($modelData);
    }

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:255'],
            'width'  => ['required', 'integer', 'min:1', 'max:300'],
            'depth'  => ['required', 'integer', 'min:1', 'max:300'],
            'height' => ['required', 'integer', 'min:1', 'max:300'],
            'stock'  => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function getValidationAttributes(): array
    {
        return BoxFormFields::validationAttributes();
    }

    public function asController(Organisation $organisation, ActionRequest $request): Box
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->validatedData);
    }

    public function htmlResponse(Box $box): RedirectResponse
    {
        return Redirect::route('grp.org.warehouses.show.dispatching.boxes.index', [
            $box->organisation->slug,
            $box->organisation->warehouses()->value('slug'),
        ]);
    }

    public function action(Organisation $organisation, array $modelData): Box
    {
        $this->asAction         = true;
        $this->initialisation($organisation, $modelData);

        return $this->handle($organisation, $this->validatedData);
    }


}
