<?php

/*
 * author Arya Permana - Kirin
 * created on 10-07-2025-16h-18m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dispatching\Box;

use App\Actions\Dispatching\Box\UI\BoxFormFields;
use App\Actions\Traits\Authorisations\WithOrganisationDispatchingEditAuthorisation;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dispatching\Box;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdateBox extends OrgAction
{
    use WithOrganisationDispatchingEditAuthorisation;
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    public function handle(Box $box, array $modelData): Box
    {
        if (Arr::hasAny($modelData, ['width', 'depth', 'height'])) {
            data_set($modelData, 'dimension', Arr::get($modelData, 'width', $box->width).'x'.Arr::get($modelData, 'depth', $box->depth).'x'.Arr::get($modelData, 'height', $box->height));
        }

        return $this->update($box, $modelData);
    }

    public function rules(): array
    {
        return [
            'name'   => ['sometimes', 'required', 'string', 'max:255'],
            'width'  => ['sometimes', 'required', 'integer', 'min:1', 'max:300'],
            'depth'  => ['sometimes', 'required', 'integer', 'min:1', 'max:300'],
            'height' => ['sometimes', 'required', 'integer', 'min:1', 'max:300'],
            'stock'  => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function getValidationAttributes(): array
    {
        return BoxFormFields::validationAttributes();
    }

    public function asController(Organisation $organisation, Box $box, ActionRequest $request): Box
    {
        abort_unless($box->organisation_id === $organisation->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($box, $this->validatedData);
    }

    public function action(Box $box, array $modelData): Box
    {
        $this->asAction         = true;
        $this->initialisation($box->organisation, $modelData);

        return $this->handle($box, $this->validatedData);
    }


}
