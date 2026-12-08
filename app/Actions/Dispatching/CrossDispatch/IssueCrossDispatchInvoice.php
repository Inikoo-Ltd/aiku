<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Accounting\Invoice\CalculateInvoiceTotals;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransactionFromCharge;
use App\Actions\OrgAction;
use App\Actions\Production\PartnerShippingList\CherryPickPartnerShoppingListItems;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Models\Accounting\Invoice;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\CrossDispatchCredit;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

class IssueCrossDispatchInvoice extends OrgAction
{
    public string $commandSignature = 'cross-dispatch:issue-invoices';

    public string $commandDescription = 'Invoice each company for the orders other companies shipped for it, for the directions set to invoice automatically';

    private OrgPartner $orgPartner;

    public static function canBeIssuedBy(User $user, Organisation $dispatcher): bool
    {
        return $user->authTo(["accounting.$dispatcher->id.edit", "org-admin.$dispatcher->id"]);
    }

    /**
     * INI-487. One invoice from the dispatching company to the ordering company's intercompany customer in the shop the
     * dispatching company sells to other companies from, with a line per shipped note (goods, fee and shipping as charged
     * at dispatch) and a negative line per credit for goods that came back. It carries as_organisation_id, so group
     * sales, profit and receivables leave it out like every intercompany invoice. Charges and credits are locked and
     * stamped in the same transaction, so a second press or the scheduler finds nothing left to invoice.
     *
     * @throws \Throwable
     */
    public function handle(OrgPartner $orgPartner, ?Carbon $until = null): Invoice
    {
        $dispatcher = $orgPartner->partner;
        $shop       = Shop::find(Arr::get($dispatcher->settings, 'procurement.shop_id'));
        if (!$shop) {
            throw ValidationException::withMessages(['message' => __(':organisation has no shop set up to sell to the other companies, so it cannot invoice them.', ['organisation' => $dispatcher->name])]);
        }
        if ($shop->currency_id !== $dispatcher->currency_id) {
            throw ValidationException::withMessages(['message' => __('The shop :shop sells in another currency than :organisation, which charges in its own.', ['shop' => $shop->name, 'organisation' => $dispatcher->name])]);
        }

        $invoice = DB::transaction(function () use ($orgPartner, $until, $shop) {
            $settlement = GetCrossDispatchSettlement::make()->handle($orgPartner, $until, lock: true);
            if ($settlement['charges']->isEmpty()) {
                throw ValidationException::withMessages(['message' => __('There is nothing to invoice for this period.')]);
            }
            if ($settlement['total'] <= 0) {
                throw ValidationException::withMessages(['message' => __('The goods that came back are worth more than what was shipped, so the credit waits for the next invoice.')]);
            }

            $customer = CherryPickPartnerShoppingListItems::make()->resolveIntercompanyCustomer($orgPartner, $shop);
            if (!$customer) {
                throw ValidationException::withMessages(['message' => __(':organisation is not a customer of :shop yet.', ['organisation' => $orgPartner->organisation->name, 'shop' => $shop->name])]);
            }

            $invoice = StoreInvoice::make()->action($customer, [
                'type'         => InvoiceTypeEnum::INVOICE,
                'currency_id'  => $shop->currency_id,
                'net_amount'   => 0,
                'total_amount' => 0,
                'gross_amount' => 0,
                'tax_amount'   => 0,
                'footer'       => __('Orders shipped for :organisation until :date', ['organisation' => $orgPartner->organisation->name, 'date' => $settlement['until']->copy()->setTimezone($orgPartner->partner->timezone?->name ?? 'UTC')->subSecond()->toDateString()]),
            ]);
            $invoice->update(['data' => array_merge($invoice->data ?? [], ['cross_dispatch' => ['org_partner_id' => $orgPartner->id, 'until' => $settlement['until']->toIso8601String()]])]);

            $settlement['charges']->each(fn (CrossDispatchCharge $charge) => $this->line($invoice, $charge->totalAmount(), [
                'cross_dispatch_charge_id' => $charge->id,
                'description'              => $this->chargeDescription($charge),
            ]));
            $settlement['credits']->each(fn (CrossDispatchCredit $credit) => $this->line($invoice, -(float) $credit->goods_amount, [
                'cross_dispatch_credit_id' => $credit->id,
                'description'              => __('Goods back from :order (:return)', ['order' => $credit->order?->reference ?? $credit->deliveryNote?->reference, 'return' => $credit->returnDeliveryNote?->reference]),
            ]));

            $stamp = ['invoice_id' => $invoice->id, 'invoiced_at' => now()];
            CrossDispatchCharge::whereIn('id', $settlement['charges']->pluck('id'))->update($stamp);
            CrossDispatchCredit::whereIn('id', $settlement['credits']->pluck('id'))->update($stamp);

            $invoice = CalculateInvoiceTotals::make()->action($invoice);
            $invoice->update(['charges_amount' => $invoice->net_amount]);

            return $invoice;
        });

        SendEInvoice::dispatchIfEnabled($invoice);

        return $invoice;
    }

    /**
     * Whether the period ending at this moment has already been invoiced for the direction, so the daily run invoices
     * each period once: what is costed late waits for the next period's invoice, and a period whose invoice was deleted
     * is not invoiced again by itself.
     */
    public function periodInvoiced(OrgPartner $orgPartner, Carbon $until): bool
    {
        return Invoice::withTrashed()->where('organisation_id', $orgPartner->partner_id)
            ->whereRaw("(data->'cross_dispatch'->>'org_partner_id')::int = ?", [$orgPartner->id])
            ->whereRaw("data->'cross_dispatch'->>'until' = ?", [$until->toIso8601String()])
            ->exists();
    }

    private function line(Invoice $invoice, float $amount, array $data): void
    {
        $line = StoreInvoiceTransactionFromCharge::make()->action($invoice, null, [
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 1,
            'net_amount'      => $amount,
            'gross_amount'    => $amount,
        ]);
        $line->update(['data' => array_merge($line->data ?? [], ['cross_dispatch' => $data])]);
    }

    private function chargeDescription(CrossDispatchCharge $charge): string
    {
        $parts = [__('goods :amount', ['amount' => number_format((float) $charge->goods_amount, 2)])];
        if ((float) $charge->dispatch_fee) {
            $parts[] = __('dispatch :amount', ['amount' => number_format((float) $charge->dispatch_fee, 2)]);
        }
        $parts[] = $charge->shipping_amount === null
            ? __('shipping not recorded')
            : __('shipping :amount', ['amount' => number_format((float) $charge->shipping_amount, 2)]);

        return ($charge->order?->reference ?? $charge->deliveryNote?->reference).': '.implode(', ', $parts);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->orgPartner->partner_id === $this->organisation->id && self::canBeIssuedBy($request->user(), $this->organisation);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): Invoice
    {
        $this->orgPartner = $orgPartner;
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner);
    }

    public function htmlResponse(Invoice $invoice): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('grp.org.accounting.invoices.show', [$invoice->organisation->slug, $invoice->slug]);
    }

    public function action(OrgPartner $orgPartner, ?Carbon $until = null): Invoice
    {
        $this->asAction   = true;
        $this->orgPartner = $orgPartner;
        $this->initialisation($orgPartner->partner, []);

        return $this->handle($orgPartner, $until);
    }

    /**
     * Daily. For each direction whose dispatching company turned on invoicing automatically, invoices the periods that
     * have ended; a direction with nothing to invoice, or that cannot be invoiced, is reported and skipped.
     */
    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $directions = OrgPartner::whereRaw("(data->'cross_dispatch'->>'invoice_automatically')::boolean is true")->get();
        foreach ($directions as $orgPartner) {
            $until = GetCrossDispatchSettlement::make()->periodEnd($orgPartner);
            if ($this->periodInvoiced($orgPartner, $until)) {
                continue;
            }

            try {
                $invoice = $this->action($orgPartner, $until);
                $command->info("{$orgPartner->partner->name} invoiced {$orgPartner->organisation->name}: $invoice->reference");
            } catch (ValidationException $exception) {
                $command->line("{$orgPartner->partner->name} → {$orgPartner->organisation->name}: ".collect($exception->errors())->flatten()->first());
            } catch (Throwable $exception) {
                report($exception);
                $command->error("{$orgPartner->partner->name} → {$orgPartner->organisation->name}: {$exception->getMessage()}");
            }
        }

        return 0;
    }
}
