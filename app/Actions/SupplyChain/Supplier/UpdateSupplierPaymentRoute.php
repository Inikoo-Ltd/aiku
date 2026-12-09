<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\OrgAction;
use App\Actions\SupplyChain\Agent\UpdateAgentMonthlyBilling;
use App\Enums\SupplyChain\Agent\AgentSupplierPaymentRouteEnum;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Who pays the supplier: the agent's default, or one supplier's own route (agent_default goes back to the agent's).
 * A term the group agrees with the agent, so only agents admins set it, never the agent's own staff.
 */
class UpdateSupplierPaymentRoute extends OrgAction
{
    public const string AGENT_DEFAULT = 'agent_default';

    private Agent $agent;
    private bool $forSupplier = false;

    public function handle(Agent|Supplier $model, array $modelData): Agent|Supplier
    {
        $route = $modelData['supplier_payment_route'];
        $model->update(['supplier_payment_route' => $route === self::AGENT_DEFAULT ? null : $route]);

        return $model;
    }

    public function rules(): array
    {
        return [
            'supplier_payment_route' => ['required', Rule::in([
                ...AgentSupplierPaymentRouteEnum::values(),
                ...($this->forSupplier ? [self::AGENT_DEFAULT] : []),
            ])],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return UpdateAgentMonthlyBilling::canEdit($this->agent, $request->user());
    }

    public function asController(Supplier $supplier, ActionRequest $request): Supplier
    {
        abort_unless($supplier->agent, 404);
        $this->agent       = $supplier->agent;
        $this->forSupplier = true;
        $this->initialisation($this->agent->organisation, $request);

        return $this->handle($supplier, $this->validatedData);
    }

    public function inAgent(Agent $agent, ActionRequest $request): Agent
    {
        $this->agent = $agent;
        $this->initialisation($agent->organisation, $request);

        return $this->handle($agent, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
