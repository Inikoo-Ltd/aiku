<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Box;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithOrganisationDispatchingEditAuthorisation;
use App\Models\Dispatching\Box;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class DeleteBox extends OrgAction
{
    use WithOrganisationDispatchingEditAuthorisation;

    public function handle(Box $box): Box
    {
        $box->delete();

        return $box;
    }

    public function asController(Organisation $organisation, Box $box, ActionRequest $request): Box
    {
        abort_unless($box->organisation_id === $organisation->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($box);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
