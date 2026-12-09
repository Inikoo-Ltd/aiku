<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\Agent;

use App\Actions\OrgAction;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentFeeBillingEnum;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyBillingModeEnum;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\Agent;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Who an agent billed monthly invoices, in what currency, and its fixed monthly retainer. These are terms the
 * group agrees with the agent, so only group admins set them, from the agent's settings, one field at a time; the
 * agent sees them read-only. An empty organisation means the agent is not billed monthly.
 */
class UpdateAgentMonthlyBilling extends OrgAction
{
    public const array FIELDS = ['agent_fee_billing', 'charges_retainer', 'monthly_billing_mode', 'monthly_billing_organisation_id', 'monthly_billing_currency_id', 'monthly_retainer_amount', 'monthly_invoice_day'];

    private Agent $agent;

    public function handle(Agent $agent, array $modelData): Agent
    {
        if (array_key_exists('agent_fee_monthly', $modelData)) {
            $modelData['agent_fee_billing'] = $modelData['agent_fee_monthly'] ? AgentFeeBillingEnum::MONTHLY->value : AgentFeeBillingEnum::CONTAINER->value;
        }
        $modelData = array_intersect_key($modelData, array_flip(self::FIELDS));
        if (($modelData['agent_fee_billing'] ?? null) === AgentFeeBillingEnum::MONTHLY->value && !$agent->monthly_commission_from) {
            $modelData['monthly_commission_from'] = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        }
        $agent->update($modelData);

        return $agent;
    }

    public function prepareForValidation(): void
    {
        if (is_array($this->get('recurring_invoicing'))) {
            $this->fill($this->get('recurring_invoicing'));
        }
    }

    public function rules(): array
    {
        $charges = fn () => $this->get('charges_retainer') || $this->get('agent_fee_monthly');

        return [
            'agent_fee_billing'               => ['sometimes', 'required', Rule::enum(AgentFeeBillingEnum::class)],
            'monthly_billing_mode'            => ['sometimes', Rule::requiredIf($charges), 'nullable', Rule::enum(AgentMonthlyBillingModeEnum::class)],
            'agent_fee_monthly'               => ['sometimes', 'boolean'],
            'charges_retainer'                => ['sometimes', 'boolean'],
            'monthly_billing_organisation_id' => ['sometimes', Rule::requiredIf(fn () => $charges() && $this->get('monthly_billing_mode') === AgentMonthlyBillingModeEnum::ONE_ORGANISATION->value), 'nullable', 'integer', Rule::in(OrgAgent::where('agent_id', $this->agent->id)->where('organisation_id', '!=', $this->agent->organisation_id)->pluck('organisation_id')->all())],
            'monthly_billing_currency_id'     => ['sometimes', 'nullable', 'integer', Rule::exists('currencies', 'id')],
            'monthly_retainer_amount'         => ['sometimes', Rule::requiredIf(fn () => (bool) $this->get('charges_retainer')), 'nullable', 'numeric', $this->get('charges_retainer') ? 'gt:0' : 'min:0', 'max:999999999'],
            'monthly_invoice_day'             => ['sometimes', Rule::requiredIf($charges), 'nullable', 'integer', 'min:1', 'max:28'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'monthly_invoice_day.required'             => __('Choose the day of the month the invoices are issued.'),
            'monthly_billing_mode.required'            => __('Choose who gets the invoices.'),
            'monthly_billing_organisation_id.required' => __('Choose the organisation that gets the invoices.'),
            'monthly_retainer_amount.required'         => __('Enter the retainer amount.'),
            'monthly_retainer_amount.gt'               => __('Enter a retainer above 0, or untick it.'),
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return self::canEdit($this->agent, $request->user());
    }

    /**
     * Agents admins set what the partners pay the agent, never the agent's own staff.
     */
    public static function canEdit(Agent $agent, ?User $user): bool
    {
        return $user !== null
            && $user->authTo(GroupPermissionsEnum::AGENTS_ADMIN->value)
            && !$user->employees()->where('employees.organisation_id', $agent->organisation_id)->exists();
    }

    public function asController(Agent $agent, ActionRequest $request): Agent
    {
        $this->agent = $agent;
        $this->initialisation($agent->organisation, $request);

        return $this->handle($agent, $this->validatedData);
    }

    public function action(Agent $agent, array $modelData): Agent
    {
        $this->asAction = true;
        $this->agent    = $agent;
        $this->initialisation($agent->organisation, $modelData);

        return $this->handle($agent, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
