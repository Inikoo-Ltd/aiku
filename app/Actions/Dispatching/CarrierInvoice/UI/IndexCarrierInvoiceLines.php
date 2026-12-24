<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CarrierInvoice\UI;

use App\Actions\Accounting\EInvoice\UI\IndexReceivedEInvoices;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithAccountingAuthorisation;
use App\Http\Resources\Dispatching\CarrierInvoiceLinesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Accounting\ReceivedEInvoice;
use App\Models\Dispatching\CarrierInvoiceLine;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * INI-737. The lines of one carrier invoice detail, each with the delivery note it was matched to, and what is left
 * unmatched, so the cost per shipment can be trusted or chased.
 */
class IndexCarrierInvoiceLines extends OrgAction
{
    use WithAccountingAuthorisation;

    private ReceivedEInvoice $receivedEInvoice;

    public function handle(ReceivedEInvoice $receivedEInvoice): LengthAwarePaginator
    {
        $search = AllowedFilter::callback('global', function (Builder $query, mixed $value) {
            $value = trim((string) $value);
            $query->where(fn (Builder $query) => $query
                ->whereLike('carrier_invoice_lines.expedition', "%$value%")
                ->orWhereLike('carrier_invoice_lines.albaran', "%$value%")
                ->orWhereLike('carrier_invoice_lines.department', "%$value%"));
        });

        $state = AllowedFilter::callback('state', fn (Builder $query, mixed $value) => match ($value) {
            'matched'   => $query->whereNotNull('carrier_invoice_lines.shipment_id'),
            'unmatched' => $query->whereNull('carrier_invoice_lines.shipment_id')->whereIn('carrier_invoice_lines.kind', ['shipment', 'claim']),
            'inbound'   => $query->where('carrier_invoice_lines.kind', 'inbound'),
            default     => $query,
        });

        $query = $this->lines($receivedEInvoice)
            ->leftJoin('shipments', 'shipments.id', '=', 'carrier_invoice_lines.shipment_id')
            ->select([
                'carrier_invoice_lines.id',
                'carrier_invoice_lines.position',
                'carrier_invoice_lines.kind',
                'carrier_invoice_lines.expedition',
                'carrier_invoice_lines.albaran',
                'carrier_invoice_lines.department',
                'carrier_invoice_lines.sent_on',
                'carrier_invoice_lines.parcels',
                'carrier_invoice_lines.kg',
                'carrier_invoice_lines.amount',
                'carrier_invoice_lines.matched_by',
                'carrier_invoice_lines.shipment_id',
                'shipments.tracking as shipment_tracking',
                DB::raw("(select delivery_notes.id from model_has_shipments join delivery_notes on delivery_notes.id = model_has_shipments.model_id where model_has_shipments.model_type = 'DeliveryNote' and model_has_shipments.shipment_id = carrier_invoice_lines.shipment_id order by delivery_notes.id limit 1) as delivery_note_id"),
                DB::raw("(select delivery_notes.reference from model_has_shipments join delivery_notes on delivery_notes.id = model_has_shipments.model_id where model_has_shipments.model_type = 'DeliveryNote' and model_has_shipments.shipment_id = carrier_invoice_lines.shipment_id order by delivery_notes.id limit 1) as delivery_note_reference"),
            ]);

        return QueryBuilder::for($query)
            ->defaultSort('position')
            ->allowedSorts(['position', 'expedition', 'sent_on', 'amount', 'kg'])
            ->allowedFilters([$search, $state])
            ->withPaginator(null, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    /**
     * The detail is filed under the invoice it explains, whichever copy of it was opened.
     *
     * @return Builder<CarrierInvoiceLine>
     */
    private function lines(ReceivedEInvoice $receivedEInvoice): Builder
    {
        return CarrierInvoiceLine::query()
            ->where('carrier_invoice_lines.organisation_id', $receivedEInvoice->organisation_id)
            ->where(fn (Builder $query) => $query
                ->where('carrier_invoice_lines.received_e_invoice_id', $receivedEInvoice->id)
                ->when($receivedEInvoice->document_number, fn (Builder $query, string $number) => $query->orWhere('carrier_invoice_lines.invoice_number', trim($number))));
    }

    /**
     * @return array<string, array{lines: int, amount: float}>
     */
    private function totals(ReceivedEInvoice $receivedEInvoice): array
    {
        return $this->lines($receivedEInvoice)
            ->selectRaw("case when kind = 'inbound' then 'inbound' when shipment_id is null then 'unmatched' else 'matched' end as state, count(*) as lines, sum(amount) as amount")
            ->groupBy('state')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->state => ['lines' => (int) $row->lines, 'amount' => round((float) $row->amount, 2)]])
            ->all();
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('line'), __('lines')])
                ->withEmptyState(['title' => __('This document has no carrier lines')])
                ->column(key: 'expedition', label: __('Expedition'), sortable: true)
                ->column(key: 'sent_on', label: __('Sent'), sortable: true)
                ->column(key: 'albaran', label: __('Albarán'))
                ->column(key: 'department', label: __('Reference'))
                ->column(key: 'parcels', label: __('Parcels'), align: 'right')
                ->column(key: 'kg', label: __('Kg'), sortable: true, align: 'right')
                ->column(key: 'amount', label: __('Amount'), sortable: true, align: 'right')
                ->column(key: 'delivery_note', label: __('Delivery note'));
        };
    }

    public function asController(Organisation $organisation, ReceivedEInvoice $receivedEInvoice, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);
        abort_unless($receivedEInvoice->organisation_id === $organisation->id, 404);
        abort_unless($receivedEInvoice->canBeReadBy($request->user()), 403);
        $this->receivedEInvoice = $receivedEInvoice;

        return $this->handle($receivedEInvoice);
    }

    public function htmlResponse(LengthAwarePaginator $rows, ActionRequest $request): Response
    {
        $number = $this->lines($this->receivedEInvoice)->value('invoice_number') ?? $this->receivedEInvoice->document_number;
        $title  = __('Shipments billed on :number', ['number' => $number]);

        return Inertia::render(
            'Org/Accounting/CarrierInvoiceLines',
            [
                'breadcrumbs' => IndexReceivedEInvoices::make()->getBreadcrumbs('grp.org.accounting.received_e_invoices.index', ['organisation' => $this->organisation->slug]),
                'title'       => $title,
                'pageHead'    => [
                    'icon'  => ['fal', 'fa-shipping-fast'],
                    'title' => $title,
                ],
                'totals'      => $this->totals($this->receivedEInvoice),
                'currency'    => $this->organisation->currency->code,
                'data'        => CarrierInvoiceLinesResource::collection($rows),
            ]
        )->table($this->tableStructure());
    }
}
