<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Actions\OrgAction;
use App\Actions\SupplyChain\DepositRequest\PayAgentMoneyRequest;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

/**
 * Whoever pays the agent for the billed organisation marks a monthly invoice paid, with the payment proof when there
 * is one. The agent's own staff cannot mark their invoices paid.
 */
class MarkAgentMonthlyInvoicePaid extends OrgAction
{
    private AgentMonthlyInvoice $agentMonthlyInvoice;

    /**
     * @param  array{paid_at: string, proof?: UploadedFile|null}  $modelData
     */
    public function handle(AgentMonthlyInvoice $agentMonthlyInvoice, array $modelData, ?int $userId = null): AgentMonthlyInvoice
    {
        $proof = Arr::get($modelData, 'proof');

        $agentMonthlyInvoice->update(array_filter([
            'paid_at'          => $modelData['paid_at'],
            'paid_by'          => $userId,
            'payment_media_id' => $proof ? PayAgentMoneyRequest::saveBankStatement($agentMonthlyInvoice->agent, $proof)->id : null,
        ], fn ($value) => $value !== null));

        return $agentMonthlyInvoice;
    }

    public static function canPay(AgentMonthlyInvoice $agentMonthlyInvoice, ?User $user): bool
    {
        if ($user === null || $user->employees()->where('employees.organisation_id', $agentMonthlyInvoice->agent->organisation_id)->exists()) {
            return false;
        }

        $billedId = $agentMonthlyInvoice->organisation_id;
        if ($user->authTo(["procurement.$billedId.edit", "accounting.$billedId.edit"])) {
            return true;
        }

        return (bool) OrgAgent::where('agent_id', $agentMonthlyInvoice->agent_id)->where('organisation_id', $billedId)->first()?->isMoneyRequestPayer($user);
    }

    public function rules(): array
    {
        return [
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'proof'   => ['nullable', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp,heic'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::canPay($this->agentMonthlyInvoice, $request->user());
    }

    public function asController(AgentMonthlyInvoice $agentMonthlyInvoice, ActionRequest $request): AgentMonthlyInvoice
    {
        $this->agentMonthlyInvoice = $agentMonthlyInvoice;
        $this->initialisation($agentMonthlyInvoice->organisation, $request);

        return $this->handle($agentMonthlyInvoice, $this->validatedData, $request->user()->id);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
