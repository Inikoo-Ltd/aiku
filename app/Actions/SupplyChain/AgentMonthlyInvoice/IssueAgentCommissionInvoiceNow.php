<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\AgentMonthlyInvoice;

use App\Actions\OrgAction;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

/**
 * The agent invoices its commission as soon as a container is dispatched, instead of waiting for its invoice day: every
 * order shipped so far that no invoice charged yet. The invoice day still issues the retainer, and the commission of
 * whatever the agent left.
 */
class IssueAgentCommissionInvoiceNow extends OrgAction
{
    private Agent $agent;

    /**
     * @return Collection<int, AgentMonthlyInvoice>
     *
     * @throws ValidationException
     */
    public function handle(Agent $agent, ?int $userId = null): Collection
    {
        try {
            $invoices = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::now(), $userId, CarbonImmutable::now());
        } catch (ValidationException $exception) {
            if (array_key_exists('nothing', $exception->errors())) {
                throw ValidationException::withMessages(['commission' => __('No dispatched order is waiting to be invoiced.')]);
            }
            throw ValidationException::withMessages(['commission' => collect($exception->errors())->flatten()->first()]);
        }

        foreach ($invoices as $invoice) {
            try {
                NotifyAgentMonthlyInvoiceIssued::run($invoice);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $invoices;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->agent->chargesAgentFeeMonthly() && $request->user()->authTo("procurement.{$this->agent->organisation_id}.edit");
    }

    public function asController(Agent $agent, ActionRequest $request): Collection
    {
        $this->agent = $agent;
        $this->initialisation($agent->organisation, $request);

        return $this->handle($agent, $request->user()->id);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
