<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice\UI;

use App\Actions\Fulfilment\Fulfilment\UI\ShowFulfilment;
use App\Actions\Fulfilment\RecurringBill\WithRecurringBillsSubNavigation;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopAuthorisation;
use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Http\Resources\Fulfilment\CourierInvoiceLinesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Fulfilment\CourierInvoiceLine;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The lines of the courier invoices read for a fulfilment, so staff charge, dispute or set aside what the matching
 * could not decide. Opens on the lines that need someone.
 */
class IndexCourierInvoiceLines extends OrgAction
{
    use WithFulfilmentShopAuthorisation;
    use WithRecurringBillsSubNavigation;

    private Fulfilment $parent;

    public function asController(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $fulfilment;
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($fulfilment);
    }

    /**
     * @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}>
     */
    protected function getElementGroups(Fulfilment $fulfilment): array
    {
        $counts = CourierInvoiceLine::where('fulfilment_id', $fulfilment->id)
            ->groupBy('state')
            ->selectRaw('state, count(*) as number')
            ->pluck('number', 'state');

        return [
            'state' => [
                'label'    => __('State'),
                'elements' => collect(CourierInvoiceLineStateEnum::labels())
                    ->map(fn (string $label, string $state) => [$label, (int) ($counts[$state] ?? 0)])
                    ->all(),
                'engine'   => fn ($query, $elements) => $query->whereIn('courier_invoice_lines.state', $elements),
            ],
        ];
    }

    public function handle(Fulfilment $fulfilment, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('courier_invoice_lines.consignment', $value)
                    ->orWhereAnyWordStartWith('courier_invoice_lines.your_ref', $value)
                    ->orWhereStartWith('courier_invoices.number', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(CourierInvoiceLine::class)
            ->join('courier_invoices', 'courier_invoices.id', '=', 'courier_invoice_lines.courier_invoice_id')
            ->leftJoin('fulfilment_customers', 'fulfilment_customers.id', '=', 'courier_invoice_lines.fulfilment_customer_id')
            ->leftJoin('customers', 'customers.id', '=', 'fulfilment_customers.customer_id')
            ->leftJoin('pallet_returns', 'pallet_returns.id', '=', 'courier_invoice_lines.pallet_return_id')
            ->where('courier_invoice_lines.fulfilment_id', $fulfilment->id);

        foreach ($this->getElementGroups($fulfilment) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix
            );
        }

        return $queryBuilder
            ->defaultSort('-courier_invoices.date', 'courier_invoice_lines.position')
            ->select([
                'courier_invoice_lines.id',
                'courier_invoice_lines.kind',
                'courier_invoice_lines.consignment',
                'courier_invoice_lines.description',
                'courier_invoice_lines.sent_on',
                'courier_invoice_lines.your_ref',
                'courier_invoice_lines.cost',
                'courier_invoice_lines.fuel',
                'courier_invoice_lines.recharge_amount',
                'courier_invoice_lines.state',
                'courier_invoice_lines.review_reason',
                'courier_invoice_lines.position',
                'courier_invoices.number as invoice_number',
                'courier_invoices.date as invoice_date',
                'customers.name as customer_name',
                'fulfilment_customers.slug as fulfilment_customer_slug',
                'pallet_returns.reference as pallet_return_reference',
                'pallet_returns.slug as pallet_return_slug',
            ])
            ->allowedSorts(['consignment', 'sent_on', 'cost', 'recharge_amount', 'customer_name', 'invoice_number'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Fulfilment $fulfilment, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($fulfilment, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            foreach ($this->getElementGroups($fulfilment) as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withEmptyState([
                    'title'       => __('No courier invoices yet'),
                    'description' => __('Upload a courier invoice (PDF) to see its lines here.'),
                ])
                ->column(key: 'state', label: __('State'), canBeHidden: false)
                ->column(key: 'invoice_number', label: __('Invoice'), canBeHidden: false, sortable: true)
                ->column(key: 'consignment', label: __('Consignment'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'sent_on', label: __('Sent'), canBeHidden: false, sortable: true)
                ->column(key: 'your_ref', label: __('Their reference'), canBeHidden: false, searchable: true)
                ->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, sortable: true)
                ->column(key: 'pallet_return_reference', label: __('Order'), canBeHidden: false)
                ->column(key: 'cost', label: __('Cost'), canBeHidden: false, sortable: true, type: 'currency')
                ->column(key: 'fuel', label: __('Fuel'), canBeHidden: false, type: 'currency')
                ->column(key: 'recharge_amount', label: __('Recharge'), canBeHidden: false, sortable: true, type: 'currency')
                ->column(key: 'actions', label: '', canBeHidden: false)
                ->defaultSort('-invoice_date');
        };
    }

    public function htmlResponse(LengthAwarePaginator $lines, ActionRequest $request): Response
    {
        $title = __('Courier charges');

        return Inertia::render(
            'Org/Fulfilment/CourierCharges',
            [
                'breadcrumbs' => ShowFulfilment::make()->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'title'         => $title,
                    'icon'          => ['fal', 'fa-truck'],
                    'subNavigation' => $this->getRecurringBillsNavigation($this->parent, $request),
                ],
                'currency_code' => $this->parent->shop->currency->code,
                'routes'        => [
                    'upload' => [
                        'name'       => 'grp.models.fulfilment.courier_invoices.upload',
                        'parameters' => ['fulfilment' => $this->parent->id],
                    ],
                    'update_line' => [
                        'name' => 'grp.models.courier_invoice_line.update',
                    ],
                ],
                'data'          => CourierInvoiceLinesResource::collection($lines),
            ]
        )->table($this->tableStructure($this->parent));
    }
}
