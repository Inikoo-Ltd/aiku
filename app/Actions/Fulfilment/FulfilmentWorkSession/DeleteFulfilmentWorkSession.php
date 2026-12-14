<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentLabourAuthorisation;
use App\Models\Fulfilment\FulfilmentWorkSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class DeleteFulfilmentWorkSession extends OrgAction
{
    use WithFulfilmentLabourAuthorisation;

    public function handle(FulfilmentWorkSession $session): void
    {
        if ($session->recurring_bill_transaction_id) {
            throw ValidationException::withMessages(['charge' => __('This work is charged to the customer: take the charge off before deleting it')]);
        }

        $session->delete();
    }

    public function asController(FulfilmentWorkSession $fulfilmentWorkSession, ActionRequest $request): void
    {
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $request);

        $this->handle($fulfilmentWorkSession);
    }

    public function action(FulfilmentWorkSession $fulfilmentWorkSession): void
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, []);

        $this->handle($fulfilmentWorkSession);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{deleted: bool}
     */
    public function jsonResponse(): array
    {
        return ['deleted' => true];
    }
}
