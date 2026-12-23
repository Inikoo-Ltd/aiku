<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgAgent;

use App\Actions\OrgAction;
use App\Models\Procurement\OrgAgent;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent sets the fee it charges one client on the goods of each container, recorded in its ledger when it
 * invoices the container. It is the agent's to set, not the client's. Empty goes back to 2%. From the agent's settings the
 * field is named after the client (agent_fee_percentage_{org agent id}), as every client is a field of the same form.
 */
class UpdateOrgAgentFeePercentage extends OrgAction
{
    private OrgAgent $orgAgent;

    public static function fieldName(OrgAgent $orgAgent): string
    {
        return "agent_fee_percentage_$orgAgent->id";
    }

    public function handle(OrgAgent $orgAgent, array $modelData): OrgAgent
    {
        $orgAgent->update(['agent_fee_percentage' => $modelData[self::fieldName($orgAgent)] ?? $modelData['agent_fee_percentage'] ?? null]);

        return $orgAgent;
    }

    public function rules(): array
    {
        return [
            ($this->has(self::fieldName($this->orgAgent)) ? self::fieldName($this->orgAgent) : 'agent_fee_percentage') => ['present', 'nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(["procurement.{$this->orgAgent->agent->organisation_id}.edit", "accounting.{$this->orgAgent->agent->organisation_id}.edit"]);
    }

    public function asController(OrgAgent $orgAgent, ActionRequest $request): OrgAgent
    {
        $this->orgAgent = $orgAgent;
        $this->initialisation($orgAgent->agent->organisation, $request);

        return $this->handle($orgAgent, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
