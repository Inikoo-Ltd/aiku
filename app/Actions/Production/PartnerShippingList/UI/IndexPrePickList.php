<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\PartnerShippingList\UI;

use App\Actions\OrgAction;
use App\Actions\Production\PartnerShippingList\DismissToProduceItems;
use App\Actions\Production\Production\SetProductionPrePickShortfalls;
use App\Actions\Production\Production\UI\ShowProduction;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexPrePickList extends OrgAction
{
    private const CATEGORY = "coalesce(artefact_departments.name, '')";

    private const COSMETIC = "case when stocks.is_cosmetic then 'cosmetic' else 'non-cosmetic' end";

    private ?array $elementGroups = null;

    private static function gbPallet(): string
    {
        return "case when (select ".OrgPartner::splitSql('split_partner', 'stocks.id')." from org_partners split_partner
            where split_partner.organisation_id = partner_shopping_list_items.partner_organisation_id
                and split_partner.partner_id = partner_shopping_list_items.organisation_id) = 'gb' then 'GB' else 'non-GB' end";
    }


    public function authorize(ActionRequest $request): bool
    {
        return $this->organisation->is_manufacturing_hub && $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
            "productions_operations.{$this->production->id}.orchestrate",
            "productions_operations.{$this->production->id}.prepare",
            "productions_procurement.{$this->production->id}.view",
        ]);
    }

    public function handle(Organisation $seller, ?int $perPage = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('stocks.code', $value)
                    ->orWhereStartWith('stocks.name', $value)
                    ->orWhereStartWith('organisations.code', $value);
            });
        });

        $queryBuilder = QueryBuilder::for(PartnerShoppingListItem::class)
            ->join('stocks', 'stocks.id', 'partner_shopping_list_items.stock_id')
            ->join('org_stocks', function ($join) use ($seller) {
                $join->on('org_stocks.stock_id', 'stocks.id')
                    ->where('org_stocks.organisation_id', $seller->id);
            })
            ->leftJoin('artefacts', function ($join) {
                $join->on('artefacts.org_stock_id', 'org_stocks.id')
                    ->where('artefacts.production_id', $this->production->id)
                    ->whereNull('artefacts.deleted_at');
            })
            ->leftJoin('artefact_departments', 'artefacts.artefact_department_id', 'artefact_departments.id')
            ->join('organisations', 'organisations.id', 'partner_shopping_list_items.organisation_id')
            ->where('partner_shopping_list_items.partner_organisation_id', $seller->id)
            ->where('partner_shopping_list_items.state', ShoppingListItemStateEnum::OPEN)
            ->whereNull('partner_shopping_list_items.pre_picked_at')
            ->whereNull('partner_shopping_list_items.job_order_id')
            ->whereNull('partner_shopping_list_items.preparing_at')
            ->where('org_stocks.quantity_available', '>', 0);

        foreach ($this->getElementGroups() as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine']
            );
        }

        return $queryBuilder
            ->select([
                'partner_shopping_list_items.id',
                'partner_shopping_list_items.quantity',
                'partner_shopping_list_items.priority',
                'partner_shopping_list_items.needed_by',
                'partner_shopping_list_items.created_at',
                'org_stocks.quantity_available as stock_available',
                'stocks.code as stock_code',
                'stocks.name as stock_name',
                'stocks.is_cosmetic',
                DB::raw("(".self::gbPallet().") = 'GB' as is_gb"),
                'organisations.code as buyer_code',
                DB::raw("(select locations.code from org_partners to_partner
                    join locations on locations.id = ".OrgPartner::bayIdSql('to_partner', 'stocks.id')."
                    where to_partner.organisation_id = partner_shopping_list_items.partner_organisation_id
                        and to_partner.partner_id = partner_shopping_list_items.organisation_id) as to_location"),
                DB::raw(self::CATEGORY.' as category'),
                DB::raw('least(partner_shopping_list_items.quantity, '.PartnerShoppingListItem::freeStockSql().') as can_pick'),
                DB::raw(PartnerShoppingListItem::queuedThroughSql().' as queued_through'),
                DB::raw(PartnerShoppingListItem::freeStockSql().' as free_stock'),
                DB::raw(PartnerShoppingListItem::shortfallSql().' as shortfall'),
                DB::raw("exists(select 1 from partner_shopping_list_items shortfall_line
                    where shortfall_line.shortfall_of_id = partner_shopping_list_items.id
                        and shortfall_line.state = '".ShoppingListItemStateEnum::OPEN->value."'
                        and shortfall_line.deleted_at is null) as shortfall_in_production"),
            ])
            ->defaultSort('stock_code')
            ->allowedFilters([$globalSearch])
            ->allowedSorts(['stock_code', 'buyer_code', 'quantity', 'stock_available', 'can_pick', 'shortfall', 'priority', 'needed_by', 'created_at'])
            ->withPaginator(null, $perPage, tableName: request()->route()->getName())
            ->withQueryString()
            ->through(function ($item) {
                $item->automation_status = self::automationStatus((float) $item->quantity, (float) $item->queued_through, (float) $item->free_stock, (float) $item->shortfall, (bool) $item->shortfall_in_production);

                return $item;
            });
    }

    /**
     * Why a line is still here: released lines leave the list, the rest wait for a full line plus
     * one on the shelf, with what they miss on To produce unless the production manager took it off.
     */
    public static function automationStatus(float $quantity, float $queuedThrough, float $freeStock, float $shortfall, bool $shortfallInProduction = false): string
    {
        return match (true) {
            $queuedThrough < $freeStock                     => 'releasing',
            $shortfall <= 0                                 => 'held_buffer',
            $shortfall < $quantity && $shortfallInProduction => 'shortfall_to_produce',
            $shortfall < $quantity                          => 'awaiting_full_stock',
            default                     => 'to_produce',
        };
    }

    /**
     * Lines with stock behind them, capped at what is actually available, honouring the active filters.
     *
     * @return array<int, array{id: int, quantity: float}>
     */
    public function eligibleLines(Organisation $seller): array
    {
        return collect($this->handle($seller, 10000)->items())
            ->filter(fn ($row) => (float) $row->can_pick > 0)
            ->map(fn ($row) => ['id' => (int) $row->id, 'quantity' => (float) $row->can_pick])
            ->values()
            ->all();
    }

    /** @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}> */
    public function getElementGroups(): array
    {
        if ($this->elementGroups !== null) {
            return $this->elementGroups;
        }

        $counts = fn (string $expression) => PartnerShoppingListItem::query()
            ->join('stocks', 'stocks.id', 'partner_shopping_list_items.stock_id')
            ->join('org_stocks', function ($join) {
                $join->on('org_stocks.stock_id', 'stocks.id')
                    ->where('org_stocks.organisation_id', $this->organisation->id);
            })
            ->leftJoin('artefacts', function ($join) {
                $join->on('artefacts.org_stock_id', 'org_stocks.id')
                    ->where('artefacts.production_id', $this->production->id)
                    ->whereNull('artefacts.deleted_at');
            })
            ->leftJoin('artefact_departments', 'artefacts.artefact_department_id', 'artefact_departments.id')
            ->join('organisations', 'organisations.id', 'partner_shopping_list_items.organisation_id')
            ->where('partner_shopping_list_items.partner_organisation_id', $this->organisation->id)
            ->where('partner_shopping_list_items.state', ShoppingListItemStateEnum::OPEN)
            ->whereNull('partner_shopping_list_items.pre_picked_at')
            ->whereNull('partner_shopping_list_items.job_order_id')
            ->whereNull('partner_shopping_list_items.preparing_at')
            ->where('org_stocks.quantity_available', '>', 0)
            ->selectRaw("$expression as element, count(*) as total")
            ->groupBy('element')
            ->orderByDesc('total')
            ->pluck('total', 'element')
            ->filter(fn ($total, $element) => $element !== '' && $element !== null)
            ->all();

        $group = fn (string $label, string $expression, array $elements) => [
            'label'    => $label,
            'elements' => collect($elements)->mapWithKeys(fn ($total, $element) => [$element => [__($element), $total]])->all(),
            'engine'   => function ($query, $elements) use ($expression) {
                $query->whereIn(DB::raw($expression), $elements);
            },
        ];

        return $this->elementGroups = [
            'category'  => $group(__('Category'), self::CATEGORY, $counts(self::CATEGORY)),
            'cosmetic'  => $group(__('Cosmetic'), self::COSMETIC, $counts(self::COSMETIC)),
            'gb'        => $group(__('GB pallet'), self::gbPallet(), $counts(self::gbPallet())),
            'requester' => $group(__('Requester'), 'organisations.code', $counts('organisations.code')),
            'priority'  => $group(__('Urgency'), 'partner_shopping_list_items.priority', $counts('partner_shopping_list_items.priority')),
        ];
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('line'), __('lines')])
                ->withEmptyState([
                    'title' => __('Nothing can be pre-picked'),
                    'description' => __('A line shows up here when there is stock to send to the partner gathering location'),
                ])
                ->column(key: 'pick', label: '', canBeHidden: false)
                ->column(key: 'buyer_code', label: __('For'), canBeHidden: false, sortable: true)
                ->column(key: 'stock_code', label: __('Artefact'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'to_location', label: __('To'), canBeHidden: false)
                ->column(key: 'quantity', label: __('Asked'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'stock_available', label: __('In stock'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'can_pick', label: __('Can pick'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'shortfall', label: __('Shortfall'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'automation_status', label: __('Status'), canBeHidden: false)
                ->column(key: 'priority', label: __('Priority'), canBeHidden: false, sortable: true)
                ->column(key: 'created_at', label: __('Added'), canBeHidden: false, sortable: true)
                ->column(key: 'action', label: '', canBeHidden: false, align: 'right')
                ->defaultSort('stock_code');
        };
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function htmlResponse(LengthAwarePaginator $items, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Production/PrePickList',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => __('Pre-pick'),
                'pageHead'    => [
                    'icon'  => [
                        'icon'  => ['fal', 'fa-hand-holding-box'],
                        'title' => __('Pre-pick'),
                    ],
                    'title' => __('Pre-pick'),
                ],
                'filters'      => collect($this->getElementGroups())
                    ->map(fn ($group) => [
                        'label'   => $group['label'],
                        'options' => collect($group['elements'])->map(fn ($element, $value) => ['value' => $value, 'label' => $element[0], 'count' => $element[1]])->values()->all(),
                    ])
                    ->all(),
                'data'         => $items,
                'canDismiss'   => DismissToProduceItems::isAllowed($request->user(), $this->production),
                'shortfallsToProduce' => [
                    'enabled' => $this->production->sendsPrePickShortfallsToProduce(),
                    'route'   => SetProductionPrePickShortfalls::canSet($request->user(), $this->production) ? [
                        'name'       => 'grp.models.production.pre_pick_shortfalls.update',
                        'parameters' => ['production' => $this->production->id],
                    ] : null,
                ],
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowProduction::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.productions.show.pre_pick.index',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Pre-pick'),
                        'icon'  => 'fal fa-hand-holding-box',
                    ],
                ],
            ]
        );
    }
}
