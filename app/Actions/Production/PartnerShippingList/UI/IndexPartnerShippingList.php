<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\PartnerShippingList\UI;

use App\Actions\Production\Artefact\GetFirstTimeRecipeSteps;
use App\Actions\Production\PartnerShippingList\GetOrdersBlockedByProduction;
use App\Models\Inventory\OrgStock;
use App\Actions\Procurement\PurchaseOrder\UI\GetOrgStockBuyingSignals;
use App\Actions\Inventory\OrgStock\GetOrgStocksQuarterlyUsage;
use App\Actions\Production\Artisan\PickDepartmentArtisans;
use App\Actions\OrgAction;
use App\Actions\Production\Artisan\GetArtisanDepartments;
use App\Actions\Production\Artefact\Label\DownloadArtefactLabelPdf;
use App\Actions\Production\JobOrder\BatchedUnitsForDemand;
use App\Actions\Production\JobOrder\GetJobOrdersDoneNotReceived;
use App\Actions\Production\JobOrder\GetMadeIngredientShortfalls;
use App\Actions\Production\PartnerShippingList\DismissToProduceItems;
use App\Actions\Production\PartnerShippingList\GetMixesToPrepare;
use App\Actions\Production\PartnerShippingList\GetProductionSurplusInPipeline;
use App\Actions\Production\PartnerShippingList\GetMixJobOrders;
use App\Actions\Production\Production\UI\ShowProduction;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\Goods\TradeUnit\TradeUnitBestBeforeEnum;
use App\Enums\Production\Artefact\ArtefactLabelStateEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Models\HumanResources\Employee;
use App\Actions\Production\JobOrder\StoreManualJobOrder;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\JobOrder;
use App\Models\Production\JobOrderItem;
use App\Models\Production\JobOrderItemTask;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentAccess;
use App\Models\SysAdmin\User;
use App\Models\Production\ArtefactManufactureTask;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactLabel;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Throwable;
use Spatie\QueryBuilder\AllowedFilter;

class IndexPartnerShippingList extends OrgAction
{
    private ?string $groupBy = null;

    private bool $showHitchhikers = false;

    private int $hitchhikerCount = 0;

    private bool $ignorePipeline = false;

    private int $pipelineCount = 0;

    /** @var array<int, array{label: string, items: array<int, object>}>|null */
    private ?array $groups = null;

    /** @var array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}>|null */
    private ?array $elementGroups = null;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
            "productions_operations.{$this->production->id}.orchestrate",
            "productions_operations.{$this->production->id}.prepare",
            "productions_procurement.{$this->production->id}.view",
        ]);
    }

    public function handle(Organisation $seller): LengthAwarePaginator
    {
        $this->showHitchhikers = request()->boolean('hitchhikers');
        $this->ignorePipeline  = request()->boolean('ignore_pipeline');

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('stocks.code', $value)
                    ->orWhereStartWith('stocks.name', $value)
                    ->orWhereStartWith('organisations.code', $value)
                    ->orWhereStartWith('products.code', $value)
                    ->orWhereStartWith('orders.reference', $value)
                    ->orWhereStartWith('customers.name', $value)
                    ->orWhereStartWith('shops.name', $value)
                    ->orWhereStartWith('shops.code', $value);
            });
        });

        $queryBuilder = QueryBuilder::for(PartnerShoppingListItem::class)
            ->leftJoin('stocks', 'stocks.id', 'partner_shopping_list_items.stock_id')
            ->leftJoin('org_stocks', function ($join) use ($seller) {
                $join->on('org_stocks.stock_id', 'stocks.id')
                    ->where('org_stocks.organisation_id', $seller->id);
            })
            ->leftJoin('transactions', 'transactions.id', 'partner_shopping_list_items.transaction_id')
            ->leftJoin('orders', 'orders.id', 'transactions.order_id')
            ->leftJoin('customers', 'customers.id', 'orders.customer_id')
            ->leftJoin('shops', 'shops.id', 'orders.shop_id')
            ->leftJoin('products', function ($join) {
                $join->on('products.id', 'transactions.model_id')->where('transactions.model_type', 'Product');
            })
            ->leftJoin('artefacts as fill_artefacts', function ($join) {
                $join->where('fill_artefacts.production_id', $this->production->id)
                    ->whereNull('fill_artefacts.org_stock_id')
                    ->whereNull('fill_artefacts.deleted_at')
                    ->whereIn('fill_artefacts.state', ArtefactStateEnum::launched())
                    ->whereRaw("lower(products.code) = lower(org_stocks.code || '-' || (fill_artefacts.settings->>'fills_size'))");
            })
            ->leftJoin('artefacts as bulk_artefacts', function ($join) {
                $join->on('bulk_artefacts.org_stock_id', 'org_stocks.id')
                    ->where('bulk_artefacts.production_id', $this->production->id)
                    ->whereNull('bulk_artefacts.deleted_at');
            })
            ->leftJoin('artefacts', 'artefacts.id', DB::raw('coalesce(fill_artefacts.id, bulk_artefacts.id)'))
            ->leftJoin('artefact_departments', 'artefacts.artefact_department_id', 'artefact_departments.id')
            ->leftJoin('employees', 'employees.id', DB::raw("coalesce(
                (select employee_id from artisan_assignments where artisanable_type = 'Artefact' and artisanable_id = artefacts.id order by position limit 1),
                ".$this->departmentMakerSql()."
            )"))
            ->leftJoin('partner_shopping_list_items as shortfall_source', 'shortfall_source.id', 'partner_shopping_list_items.shortfall_of_id')
            ->leftJoin('organisations', 'organisations.id', DB::raw('coalesce(
                case when partner_shopping_list_items.partner_organisation_id is not null then partner_shopping_list_items.organisation_id end,
                case when shortfall_source.partner_organisation_id is not null then shortfall_source.organisation_id end
            )'))
            ->leftJoinSub(
                DB::table('partner_shopping_list_items')
                    ->where('state', ShoppingListItemStateEnum::OPEN)
                    ->whereNull('deleted_at')
                    ->whereNull('pre_picked_at')
                    ->whereNull('job_order_id')
                    ->where(function ($query) use ($seller) {
                        $query->where('partner_organisation_id', $seller->id)
                            ->orWhere(function ($query) use ($seller) {
                                $query->whereNull('partner_organisation_id')->where('organisation_id', $seller->id);
                            });
                    })
                    ->groupBy('stock_id')
                    ->select('stock_id', DB::raw('sum(quantity) as quantity')),
                'open_demand',
                'open_demand.stock_id',
                'partner_shopping_list_items.stock_id'
            )
            ->leftJoinSub(
                DB::table('transactions')
                    ->join('orders', 'orders.id', 'transactions.order_id')
                    ->join('product_has_org_stocks', 'product_has_org_stocks.product_id', 'transactions.model_id')
                    ->where('transactions.model_type', 'Product')
                    ->whereNull('transactions.deleted_at')
                    ->whereNotNull('orders.at_gate_at')
                    ->groupBy('product_has_org_stocks.org_stock_id')
                    ->select('product_has_org_stocks.org_stock_id', DB::raw('count(*) as lines')),
                'customer_demand',
                'customer_demand.org_stock_id',
                'org_stocks.id'
            )
            ->leftJoin('job_orders', 'job_orders.id', 'partner_shopping_list_items.job_order_id')
            ->leftJoin('employees as job_order_artisans', 'job_order_artisans.id', 'job_orders.employee_id')
            ->where(function ($query) use ($seller) {
                $query->where('partner_shopping_list_items.partner_organisation_id', $seller->id)
                    ->orWhere(function ($query) use ($seller) {
                        $query->whereNull('partner_shopping_list_items.partner_organisation_id')
                            ->where('partner_shopping_list_items.organisation_id', $seller->id);
                    });
            });

        PartnerShoppingListItem::whereOnToProduceBoard($queryBuilder->getEloquentBuilder());
        PartnerShoppingListItem::whereRoutedToProduction($queryBuilder->getEloquentBuilder());

        if ($this->groupBy) {
            $queryBuilder->whereNotNull('artefacts.id');
        }

        foreach ($this->getElementGroups() as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine']
            );
        }


        $queryBuilder
            ->select([
                'partner_shopping_list_items.id',
                'partner_shopping_list_items.job_order_id',
                'partner_shopping_list_items.parent_id',
                'partner_shopping_list_items.preparing_at',
                'partner_shopping_list_items.quantity_to_produce',
                'partner_shopping_list_items.batch_code as run_batch_code',
                'partner_shopping_list_items.expiry_date as run_expiry_date',
                'partner_shopping_list_items.period_after_opening as run_period_after_opening',
                'partner_shopping_list_items.quantity',
                'partner_shopping_list_items.priority',
                'partner_shopping_list_items.state',
                'partner_shopping_list_items.needed_by',
                'partner_shopping_list_items.notes',
                'partner_shopping_list_items.repack',
                'partner_shopping_list_items.poked_at',
                DB::raw('(select coalesce(poker.contact_name, poker.username) from users as poker where poker.id = partner_shopping_list_items.poked_by_user_id) as poked_by'),
                'partner_shopping_list_items.created_at',
                'artefacts.id as artefact_id',
                'artefacts.code as artefact_code',
                DB::raw(Artefact::UNIT_NAME_SQL.' as unit_name'),
                'artefacts.recommended_batch_size as batch_size',
                'org_stocks.id as org_stock_id',
                'org_stocks.packed_in',
                'org_stocks.quantity_available as stock_available',
                DB::raw(PartnerShoppingListItem::promisedNotStagedSql((string) $seller->id, 'stocks.id').' as stock_promised'),
                DB::raw('coalesce(open_demand.quantity, 0) as open_demand_quantity'),
                DB::raw('coalesce(customer_demand.lines, 0) as customer_demand_lines'),
                DB::raw('coalesce(case when fill_artefacts.id is not null then products.code end, stocks.code) as stock_code'),
                'stocks.name as stock_name',
                DB::raw('fill_artefacts.id is not null as is_fill'),
                'artefact_departments.name as family',
                'artefacts.artefact_department_id',
                'employees.contact_name as maker',
                'employees.id as maker_id',
                DB::raw("employees.id is not null and not exists(select 1 from artisan_assignments where artisanable_type = 'Artefact' and artisanable_id = artefacts.id) as maker_is_auto"),
                DB::raw(GetFirstTimeRecipeSteps::artefactHasOneSql('artefacts.id').' as is_first_time'),
                'organisations.code as buyer_code',
                'customers.name as customer_name',
                'shops.name as shop_name',
                'orders.reference as order_reference',
                DB::raw('case when fill_artefacts.id is not null then current_date - orders.submitted_at::date end as order_waiting_days'),
                ...$this->jobOrderColumns(),
            ])
            ->defaultSort('-created_at')
            ->allowedFilters([$globalSearch])
            ->allowedSorts(['stock_code', 'family', 'maker', 'buyer_code', 'priority', 'needed_by', 'state', 'created_at']);

        $paginator = $this->groupBy && $this->groupBy !== 'mixes'
            ? $queryBuilder->paginate(perPage: 10000)
            : $queryBuilder->withPaginator(null, $this->groupBy === 'mixes' ? 1 : null, tableName: request()->route()->getName());

        return $paginator
            ->withQueryString()
            ->through(fn ($item) => $this->withJobOrderProgress($item));
    }

    private function withJobOrderProgress(object $item): object
    {
        $repack             = $item->repack ?? null;
        $item->repack_label = $repack && !$item->job_order_id ? $this->repackLabel((int) $item->artefact_id, $repack) : null;
        if ($repack) {
            $item->batch_size = null;
        }

        $item->job_units = BatchedUnitsForDemand::run(
            (float) ($item->quantity_to_produce ?? $item->quantity),
            $item->packed_in,
            $item->batch_size
        );
        $subJobs              = collect(json_decode($item->job_order_sub_jobs ?? '[]', true));
        $item->job_order_sub_jobs = $subJobs->pluck('artisan')->unique()->count() > 1
            ? $subJobs->values()->map(fn (array $subJob, int $index) => [
                'reference' => $item->job_order_reference.'-'.chr(65 + $index),
                'artisan'   => $subJob['artisan'],
                'quantity'  => (float) $subJob['quantity'],
            ])->all()
            : [];
        $item->current_steps = $item->job_order_state === JobOrderStateEnum::CONFIRMED->value
            ? collect(json_decode($item->current_steps ?? '[]', true))
                ->map(fn (array $step) => ['name' => $step['name'], 'artisans' => collect($step['artisans'])->sort()->values()->all()])
                ->all()
            : [];
        $item->order_quantum  = BatchedUnitsForDemand::make()->quantumInSkos($item->packed_in, $item->batch_size);
        $item->is_hitchhiker  = empty($item->is_fill) && !$item->job_order_id
            && $item->order_quantum > 1
            && (float) $item->open_demand_quantity < $item->order_quantum
            && !$item->customer_demand_lines
            && !($item->parent_id && isset($this->production) && $this->production->hasSimpleBoard());

        return $item;
    }

    /**
     * A line that runs only some steps or takes pieces from stock is raised for exactly what it asks (INI-620).
     * shortcut: two queries a line, fetch them together when a board has many repack lines waiting.
     *
     * @param  array{steps?: array<int, string>, repack_from?: int, repack_quantity?: float|int, repack_sources?: array<int, array{org_stock_id: int, quantity: float}>}  $repack
     */
    private function repackLabel(int $artefactId, array $repack): string
    {
        $steps = ArtefactManufactureTask::where('artefact_id', $artefactId)
            ->with('manufactureTask')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(fn (ArtefactManufactureTask $step) => in_array($step->stepKey(), $repack['steps'] ?? [], true));
        $sources = JobOrderItem::repackSources($repack);

        return collect([
            $steps->isNotEmpty() ? __('Only these steps: :steps', ['steps' => $steps->map(fn (ArtefactManufactureTask $step) => $step->name())->implode(', ')]) : null,
            ...OrgStock::whereIn('id', array_keys($sources))->get()->map(fn (OrgStock $source) => __('Takes :count of :code from stock for each piece made', ['count' => $sources[$source->id], 'code' => $source->code])),
        ])->filter()->implode('. ');
    }

    /**
     * What the board shows of the job order behind a card: who is on which step, how much and
     * whether it is done. Keyed on job_orders and artefacts, so the line query and the job order
     * query share it.
     *
     * @return array<int, mixed>
     */
    private function jobOrderColumns(): array
    {
        return [
            'job_orders.reference as job_order_reference',
            'job_orders.slug as job_order_slug',
            'job_orders.state as job_order_state',
            'job_orders.received_at as job_order_received_at',
            'job_order_artisans.contact_name as job_order_artisan',
            DB::raw("job_orders.data->'hold'->>'reason' as job_order_hold_reason"),
            DB::raw("(select json_agg(json_build_object('artisan', sub_job_artisans.contact_name, 'quantity', job_order_items.quantity) order by job_order_items.id) from job_order_items left join employees as sub_job_artisans on sub_job_artisans.id = coalesce(job_order_items.employee_id, job_orders.employee_id) where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id) as job_order_sub_jobs"),
            DB::raw('(select sum(quantity) from job_order_items where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id) as job_order_quantity'),
            DB::raw("exists(select 1 from job_order_item_tasks join job_order_items on job_order_items.id = job_order_item_tasks.job_order_item_id where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id and job_order_items.deleted_at is null and job_order_item_tasks.state != 'todo') as is_in_progress"),
            DB::raw("(select json_agg(json_build_object('name', steps.name, 'artisans', steps.artisans) order by steps.position) from (select pending_tasks.position, min(manufacture_tasks.name) as name, json_agg(distinct step_artisans.contact_name) as artisans from job_order_items join lateral (select job_order_item_tasks.position, job_order_item_tasks.manufacture_task_id, job_order_item_tasks.employee_id from job_order_item_tasks where job_order_item_tasks.job_order_item_id = job_order_items.id and job_order_item_tasks.state != 'done' order by job_order_item_tasks.position, job_order_item_tasks.id limit 1) as pending_tasks on true join manufacture_tasks on manufacture_tasks.id = pending_tasks.manufacture_task_id left join employees as step_artisans on step_artisans.id = coalesce(pending_tasks.employee_id, job_order_items.employee_id, job_orders.employee_id) where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id and job_order_items.deleted_at is null group by pending_tasks.position, pending_tasks.manufacture_task_id) as steps) as current_steps"),
            DB::raw("(select count(*) > 0 and bool_and(job_order_item_tasks.state = 'done') from job_order_item_tasks join job_order_items on job_order_items.id = job_order_item_tasks.job_order_item_id where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id and job_order_items.deleted_at is null) as is_finished"),
        ];
    }

    /**
     * A live job order can be making something no line asks for any more: a carry leaves each line
     * with one of the two job orders, and a cancelled order's line is dismissed. It is still being
     * made, so it gets a card, for stock, until it is received. Mixes have their own tab.
     *
     * @return Collection<int, object>
     */
    private ?string $departmentMakerSql = null;

    /**
     * The department's least busy artisan, worked out once for the whole page.
     */
    private function departmentMakerSql(): string
    {
        return $this->departmentMakerSql ??= PickDepartmentArtisans::sql(PickDepartmentArtisans::run($this->production));
    }

    private function getJobOrderItemsWithoutLine(): Collection
    {
        $liveJobOrderIds = DB::table('job_orders')
            ->where('production_id', $this->production->id)
            ->where(fn ($query) => $query->whereIn('state', JobOrderStateEnum::open())
                ->when($this->production->hasSimpleBoard(), fn ($query) => $query->orWhere(fn ($query) => $query->where('state', JobOrderStateEnum::RECEIVED)->where('received_at', '>=', today()))))
            ->whereNull('deleted_at')
            ->select('id');

        $jobOrderArtefacts = DB::table('job_order_items')
            ->whereIn('job_order_id', $liveJobOrderIds)
            ->whereNull('deleted_at')
            ->distinct()
            ->select('job_order_id', 'artefact_id');

        return DB::query()->fromSub($jobOrderArtefacts, 'job_order_artefacts')
            ->join('job_orders', 'job_orders.id', 'job_order_artefacts.job_order_id')
            ->join('artefacts', 'artefacts.id', 'job_order_artefacts.artefact_id')
            ->join('org_stocks', 'org_stocks.id', 'artefacts.org_stock_id')
            ->join('stocks', 'stocks.id', 'org_stocks.stock_id')
            ->leftJoin('artefact_departments', 'artefacts.artefact_department_id', 'artefact_departments.id')
            ->leftJoin('employees', 'employees.id', DB::raw("coalesce(
                (select employee_id from artisan_assignments where artisanable_type = 'Artefact' and artisanable_id = artefacts.id order by position limit 1),
                ".$this->departmentMakerSql()."
            )"))
            ->leftJoin('employees as job_order_artisans', 'job_order_artisans.id', 'job_orders.employee_id')
            ->whereNull('artefacts.deleted_at')
            ->whereNotExists(fn ($query) => $query->from('raw_materials')->whereColumn('raw_materials.artefact_id', 'artefacts.id'))
            ->whereNotExists(function ($query) {
                $query->from('partner_shopping_list_items as board_lines')
                    ->whereColumn('board_lines.job_order_id', 'job_orders.id')
                    ->whereColumn('board_lines.stock_id', 'stocks.id')
                    ->whereIn('board_lines.state', [ShoppingListItemStateEnum::OPEN->value, ShoppingListItemStateEnum::ORDERED->value])
                    ->whereNull('board_lines.deleted_at');
            })
            ->select([
                DB::raw('-(job_orders.id * 1000000 + artefacts.id) as id'),
                'job_orders.id as job_order_id',
                DB::raw('null as preparing_at'),
                DB::raw('null as quantity_to_produce'),
                DB::raw('(select sum(quantity) from job_order_items where job_order_items.job_order_id = job_orders.id and job_order_items.artefact_id = artefacts.id and job_order_items.deleted_at is null) / coalesce(nullif(org_stocks.packed_in, 0), 1) as quantity'),
                DB::raw("'normal' as priority"),
                DB::raw("'stock' as state"),
                DB::raw('null as needed_by'),
                DB::raw('null as poked_at'),
                DB::raw('null as poked_by'),
                'job_orders.created_at',
                'artefacts.id as artefact_id',
                'artefacts.code as artefact_code',
                DB::raw(Artefact::UNIT_NAME_SQL.' as unit_name'),
                'artefacts.recommended_batch_size as batch_size',
                'org_stocks.id as org_stock_id',
                'org_stocks.packed_in',
                'org_stocks.quantity_available as stock_available',
                DB::raw('0 as stock_promised'),
                DB::raw('0 as open_demand_quantity'),
                DB::raw('0 as customer_demand_lines'),
                'stocks.code as stock_code',
                'stocks.name as stock_name',
                'artefact_departments.name as family',
                'artefacts.artefact_department_id',
                'employees.contact_name as maker',
                'employees.id as maker_id',
                DB::raw("employees.id is not null and not exists(select 1 from artisan_assignments where artisanable_type = 'Artefact' and artisanable_id = artefacts.id) as maker_is_auto"),
                DB::raw(GetFirstTimeRecipeSteps::artefactHasOneSql('artefacts.id').' as is_first_time'),
                DB::raw('null as buyer_code'),
                DB::raw('null as customer_name'),
                DB::raw('null as order_reference'),
                ...$this->jobOrderColumns(),
            ])
            ->get()
            ->map(function (object $item) {
                $item->notes      = __('For stock');
                $item->created_at = Carbon::parse($item->created_at)->toIso8601String();

                return $this->withJobOrderProgress($item);
            });
    }


    /**
     * Trial runs Product Development asked for (HELP-4839). Their artefacts have no SKO, so they never reach the
     * lanes; the board lists them on their own so the production manager sees new requests, gives them an
     * artisan and releases them. A run counts as unassigned while no step has anyone to make it.
     *
     * @return array{unassigned: int, runs: array<int, array<string, mixed>>}
     */
    private function getTrialRuns(User $user): array
    {
        $jobOrders = JobOrder::where('production_id', $this->production->id)
            ->whereRaw(JobOrder::REQUESTED_BY_DEVELOPMENT_SQL)
            ->whereIn('state', JobOrderStateEnum::open())
            ->with(['employee', 'jobOrderItems.artefact', 'jobOrderItems.employee', 'jobOrderItems.tasks.employee', 'jobOrderItems.tasks.manufactureTask.artisans'])
            ->orderBy('created_at')
            ->get();

        $access       = new ProductDevelopmentAccess();
        $developments = ProductDevelopment::where('group_id', $this->organisation->group_id)
            ->whereIn('code', $jobOrders->pluck('data.product_development')->unique()->values()->all())
            ->get()
            ->keyBy('code');
        $proposed = Employee::whereIn('id', $jobOrders->pluck('data.proposed_employee_id')->filter()->unique()->values()->all())->pluck('contact_name', 'id');
        $stages   = ProductDevelopmentSample::whereIn('job_order_id', $jobOrders->pluck('id'))
            ->whereNotNull('product_development_formulation_id')
            ->with('formulation')
            ->get()
            ->groupBy('job_order_id')
            ->map(fn ($samples) => $samples->map(fn (ProductDevelopmentSample $sample) => __('Step :number', ['number' => $sample->formulation->position]).' – '.$sample->formulation->name)->unique()->values()->all());

        $runs = $jobOrders->map(function (JobOrder $jobOrder) use ($user, $access, $developments, $proposed, $stages) {
            $tasks       = $jobOrder->jobOrderItems->flatMap(fn (JobOrderItem $item) => $item->setRelation('jobOrder', $jobOrder)->tasks->each(fn (JobOrderItemTask $task) => $task->setRelation('jobOrderItem', $item)));
            $artisans    = $tasks->map(fn (JobOrderItemTask $task) => $task->assignee()?->contact_name)->filter()->unique()->values()->all();
            $nobody      = $tasks->every(fn (JobOrderItemTask $task) => !$task->assignee() && !$task->isRestricted());
            $development = $developments->get($jobOrder->data['product_development']);
            $canView     = $development && $access->canView($user, $development);
            $proposedId  = $jobOrder->data['proposed_employee_id'] ?? null;

            return [
                'id'                 => $jobOrder->id,
                'reference'          => $jobOrder->reference,
                'slug'               => $jobOrder->slug,
                'created_at'         => $jobOrder->created_at?->toIso8601String(),
                'awaiting_release'   => $jobOrder->isAwaitingRelease(),
                'artisans'           => $artisans,
                'nobody'             => $nobody,
                'can_pick_artisan'   => ($jobOrder->isAwaitingRelease() || $nobody) && $tasks->every(fn (JobOrderItemTask $task) => !$task->employee_id),
                'proposed_artisan'   => $proposedId ? ['id' => (int) $proposedId, 'name' => $proposed->get($proposedId)] : null,
                'artefacts'          => $jobOrder->jobOrderItems->map(fn (JobOrderItem $item) => [
                    'code'     => $item->artefact?->code,
                    'name'     => $item->artefact?->name,
                    'quantity' => (float) $item->quantity,
                ])->values()->all(),
                'stages'             => $stages->get($jobOrder->id, []),
                'steps_done'         => $tasks->where('state', JobOrderItemTaskStateEnum::DONE)->count(),
                'steps'              => $tasks->count(),
                'development'        => [
                    'code' => $jobOrder->data['product_development'],
                    'name' => $canView ? $development->name : null,
                    'slug' => $canView ? $development->slug : null,
                ],
            ];
        })->values();

        return [
            'unassigned' => $runs->filter(fn (array $run) => $run['awaiting_release'] || $run['nobody'])->count(),
            'runs'       => $runs->all(),
        ];
    }
    /** @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}> */
    public function getElementGroups(): array
    {
        return $this->elementGroups ??= $this->buildElementGroups();
    }

    /** @return array<string, array{label: string, elements: array<string, array{0: string, 1: int}>, engine: Closure}> */
    private function buildElementGroups(): array
    {
        $counts = PartnerShoppingListItem::whereOnToProduceBoard(PartnerShoppingListItem::query())
            ->selectRaw("case when partner_organisation_id is null then 'local' else 'partners' end as source, count(*) as total")
            ->where(function ($query) {
                $query->where('partner_organisation_id', $this->organisation->id)
                    ->orWhere(function ($query) {
                        $query->whereNull('partner_organisation_id')->where('organisation_id', $this->organisation->id);
                    });
            })
            ->groupBy('source')
            ->pluck('total', 'source');

        return [
            'source' => [
                'label'    => __('Source'),
                'elements' => [
                    'partners' => [__('Partners'), $counts['partners'] ?? 0],
                    'local'    => [__('Own customers'), $counts['local'] ?? 0],
                ],
                'engine' => function ($query, $elements) {
                    if (in_array('partners', $elements) && !in_array('local', $elements)) {
                        $query->whereNotNull('partner_shopping_list_items.partner_organisation_id');
                    } elseif (in_array('local', $elements) && !in_array('partners', $elements)) {
                        $query->whereNull('partner_shopping_list_items.partner_organisation_id');
                    }
                },
            ],
        ];
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            foreach ($this->getElementGroups() as $key => $elementGroup) {
                $table->elementGroup(key: $key, label: $elementGroup['label'], elements: $elementGroup['elements']);
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('Shipping list item'), __('Shipping list items')])
                ->withEmptyState([
                    'title' => __('Nothing to produce'),
                ])
                ->column(key: 'pick', label: '', canBeHidden: false)
                ->column(key: 'buyer_code', label: __('For'), canBeHidden: false, sortable: true)
                ->column(key: 'stock_code', label: __('Artefact'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'maker', label: __('Artisan'), canBeHidden: false, sortable: true)
                ->column(key: 'quantity', label: __('Qty (SKO)'), canBeHidden: false, align: 'right')
                ->column(key: 'priority', label: __('Priority'), canBeHidden: false, sortable: true)
                ->column(key: 'state', label: __('State'), canBeHidden: false, sortable: true)
                ->column(key: 'job_order_reference', label: __('Job order'), canBeHidden: false)
                ->column(key: 'created_at', label: __('Added'), canBeHidden: false, sortable: true)
                ->column(key: 'action', label: '', canBeHidden: false, align: 'right')
                ->defaultSort('-created_at');
        };
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function byFamily(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->groupBy = 'family';
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function byArtisan(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->groupBy = 'maker';
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function mixes(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->groupBy = 'mixes';
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function board(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->groupBy = 'board';
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    public function byFor(Organisation $organisation, Production $production, ActionRequest $request): LengthAwarePaginator
    {
        $this->groupBy = 'buyer_code';
        $this->initialisationFromProduction($production, $request);

        return $this->handle($organisation);
    }

    /** @return array<int, array{label: string, items: array<int, array<string, mixed>>}> */
    public function getGroups(LengthAwarePaginator $items): array
    {
        if ($this->groupBy === 'board') {
            return $this->getBoardLanes($items);
        }

        return collect($items->items())
            ->groupBy(fn ($item) => $item->{$this->groupBy} ?? ($this->groupBy === 'buyer_code' ? $item->customer_name : null) ?? '')
            ->sortKeys()
            ->map(fn ($groupItems, $label) => [
                'label' => $label === '' ? __('Unassigned') : $label,
                'items' => $groupItems->values()->all(),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array{label: string, items: array<int, array<string, mixed>>}> */
    public function getBoardLanes(LengthAwarePaginator $items): array
    {
        $lanes       = ['backlog' => __('Backlog'), 'preparing' => __('Preparing'), 'assigned' => __('Assigned'), 'producing' => __('Producing'), 'done' => __('Done')];
        $simpleBoard = $this->production->hasSimpleBoard();
        $byLane      = collect($items->items())->concat($this->getJobOrderItemsWithoutLine())->groupBy(function ($item) use ($simpleBoard) {
            $lane = $this->boardLaneOf($item);

            if (!$simpleBoard) {
                return $lane;
            }

            if ($lane === 'received' && $item->job_order_received_at && Carbon::parse($item->job_order_received_at)->isToday()) {
                return 'done';
            }

            return ['preparing' => 'backlog', 'assigned' => 'producing'][$lane] ?? $lane;
        });

        $this->hitchhikerCount = $byLane->get('hitchhiking', collect())->count();
        $this->attachLoosePieces($byLane->only(['producing', 'done'])->flatten(1));
        $this->attachDoneNotReceived($byLane->get('done', collect()));

        $preparingItems = $byLane->get('preparing', collect());
        $backlogItems   = $byLane->get('backlog', collect());
        $assignedItems  = $byLane->get('assigned', collect())->filter(fn ($item) => property_exists($item, 'run_batch_code'));

        $publishedLabels = $this->getPublishedLabelsByArtefact(
            $preparingItems->concat($backlogItems)->concat($assignedItems)->pluck('artefact_id')->filter()->unique()->values()->all()
        );
        $shelfLives = $this->getShelfLivesByArtefact($preparingItems->concat($backlogItems)->pluck('artefact_id')->filter()->unique()->values()->all());

        $this->markSurplusInPipeline($backlogItems);
        $this->attachStockCover($preparingItems->concat($backlogItems));
        $this->attachIngredientShortfalls($preparingItems->concat($backlogItems), $byLane->only(['assigned', 'producing'])->flatten(1));

        $preparingItems->concat($backlogItems)->concat($assignedItems)->each(function ($item) use ($publishedLabels, $shelfLives) {
            $item->published_labels   = $publishedLabels->get($item->artefact_id, collect())->values()->all();
            $item->batch_code         = $item->run_batch_code;
            $item->label_expiry_date  = $this->getLabelExpiryDate($item);
            $item->run_expiry         = $this->getRunExpiryDate($item);
            $item->run_period_after_opening = $item->run_period_after_opening ?? null;
            $item->shelf_life         = $shelfLives[$item->artefact_id] ?? null;
        });

        return collect($lanes)
            ->map(fn ($label, $key) => ['label' => $label, 'items' => $byLane->get($key, collect())->values()->all()])
            ->values()
            ->all();
    }

    /**
     * Stock, how long it lasts at the sales forecast and the sales per quarter, read the same way
     * as on the procurement Ordering page so the card can show PurchaseOrderItemStockInfo.
     */
    private function attachStockCover(Collection $items): void
    {
        $items       = $items->filter(fn ($item) => $item->org_stock_id && !$item->is_fill);
        $orgStockIds = $items->pluck('org_stock_id')->unique()->values();
        if ($orgStockIds->isEmpty()) {
            return;
        }

        $orgStocks      = OrgStock::with(['stats', 'stock.stockFamily'])->whereIn('id', $orgStockIds)->get()->keyBy('id');
        $quarterlyUsage = GetOrgStocksQuarterlyUsage::run($orgStockIds);

        $items->each(function ($item) use ($orgStocks, $quarterlyUsage) {
            $orgStock = $orgStocks->get($item->org_stock_id);
            if (!$orgStock) {
                return;
            }
            $item->stock_in_locations = trimDecimalZeros($orgStock->quantity_in_locations ?? 0);
            $item->units_per_pack     = (float) ($item->packed_in ?: 1);
            $item->quarterly_usage    = $quarterlyUsage->get($orgStock->id) ?? [];
            $item->stock_cover        = GetOrgStockBuyingSignals::run($orgStock);
        });
    }

    /**
     * Made products a card's recipe uses that stock will not cover (HELP-4837: PuckJBB needs JBB trays). Jobs take
     * the stock first, then the backlog oldest first. Only the first card of a job order and stock carries them.
     */
    private function attachIngredientShortfalls(Collection $backlogItems, Collection $jobItems): void
    {
        $backlogItems = $backlogItems->filter(fn ($item) => $item->artefact_id && empty($item->is_fill))->sortBy(fn ($item) => [$item->created_at, $item->id]);
        $shortfalls   = GetMadeIngredientShortfalls::run($this->production, $backlogItems->map(function ($item) {
            $toMake = (float) ($item->quantity_to_produce ?? $item->quantity) - (float) Arr::get($item->pipeline ?? [], 'pending_booking', 0) - (float) Arr::get($item->pipeline ?? [], 'in_production', 0);

            return [
                'key'         => $item->id,
                'artefact_id' => $item->artefact_id,
                'units'       => $toMake > 0 ? (float) BatchedUnitsForDemand::run($toMake, $item->packed_in, $item->batch_size) : 0.0,
            ];
        })->values());

        $backlogItems->each(fn ($item) => $item->ingredient_shortfalls = $shortfalls['backlog'][$item->id] ?? []);

        $seen = [];
        $jobItems->filter(fn ($item) => $item->job_order_id && $item->artefact_id)->each(function ($item) use ($shortfalls, &$seen) {
            $key                         = GetMadeIngredientShortfalls::jobCardKey($item->job_order_id, $item->artefact_id);
            $item->ingredient_shortfalls = isset($seen[$key]) ? [] : ($shortfalls['job_cards'][$key] ?? []);
            $seen[$key]                  = true;
        });
    }

    private function boardLaneOf(object $item): string
    {
        if (!$item->job_order_id) {
            if ($item->is_hitchhiker && !$this->showHitchhikers) {
                return 'hitchhiking';
            }

            return $item->preparing_at ? 'preparing' : 'backlog';
        }

        if ($item->job_order_state !== 'confirmed') {
            return in_array($item->job_order_state, ['in_process', 'submitted']) ? 'assigned' : 'received';
        }

        if ($item->is_finished) {
            return 'done';
        }

        return $item->is_in_progress ? 'producing' : 'assigned';
    }

    /**
     * Loose pieces a job line holds past its last full pack (JobOrderItem::loosePieces), so the
     * supervisor sees them on the card before the job is received (HELP-4673). Only the first card of
     * a job order and stock carries them, so a job with several lines does not count them twice.
     */
    private function attachLoosePieces(Collection $jobItems): void
    {
        $jobItems = $jobItems->filter(fn ($item) => $item->job_order_id && $item->artefact_id);
        if ($jobItems->isEmpty()) {
            return;
        }

        $loose = JobOrderItem::whereIn('job_order_id', $jobItems->pluck('job_order_id')->unique())
            ->with(['jobOrder', 'artefact.orgStock', 'tasks.manufactureTask', 'tasks.recipeStep'])
            ->get()
            ->groupBy(fn (JobOrderItem $line) => $line->job_order_id.'-'.$line->artefact_id)
            ->map(fn (Collection $lines) => $lines->sum(fn (JobOrderItem $line) => $line->loosePieces(hasOtherLines: $lines->count() > 1)));

        $jobItems->each(function ($item) use ($loose) {
            $item->loose_pieces = $loose->pull($item->job_order_id.'-'.$item->artefact_id, 0);
        });
    }

    /** Days a finished card has waited to be received, past the production's limit (HELP-4941) */
    private function attachDoneNotReceived(Collection $doneItems): void
    {
        if ($doneItems->isEmpty()) {
            return;
        }

        $doneNotReceived = GetJobOrdersDoneNotReceived::run($this->production);
        $doneItems->each(function ($item) use ($doneNotReceived) {
            $item->done_not_received_days = $doneNotReceived->get($item->job_order_id)['artefacts'][$item->artefact_id] ?? null;
        });
    }

    /**
     * Oldest backlog lines claim the surplus first, the same order booking in fulfils them.
     */
    private function markSurplusInPipeline(Collection $backlogItems): void
    {
        if ($this->ignorePipeline) {
            return;
        }

        $surplus = GetProductionSurplusInPipeline::run($backlogItems->pluck('org_stock_id')->filter()->unique()->values()->all());

        $parentJobOrders = PartnerShoppingListItem::query()
            ->whereIn('partner_shopping_list_items.id', $backlogItems->pluck('parent_id')->filter()->unique()->values()->all())
            ->join('job_orders', 'job_orders.id', 'partner_shopping_list_items.job_order_id')
            ->pluck('job_orders.reference', 'partner_shopping_list_items.id');

        $backlogItems->sortBy(fn ($item) => [$item->created_at, $item->id])->each(function ($item) use (&$surplus, $parentJobOrders) {
            $row = empty($item->is_fill) ? $surplus[$item->org_stock_id] ?? null : null;
            if (!$row) {
                return;
            }

            /* What was left out of a run on purpose is not covered by that same run. */
            if ($item->parent_id && $parentJobOrders->has($item->parent_id)) {
                return;
            }

            $needed         = (float) $item->quantity;
            $pendingBooking = min($needed, $row['pending_booking']);
            $inProduction   = min($needed - $pendingBooking, $row['in_production']);

            if ($pendingBooking + $inProduction <= 0) {
                return;
            }

            $surplus[$item->org_stock_id]['pending_booking'] -= $pendingBooking;
            $surplus[$item->org_stock_id]['in_production']   -= $inProduction;

            $item->pipeline = [
                'pending_booking' => round($pendingBooking, 3),
                'in_production'   => round($inProduction, 3),
                'job_orders'      => $row['job_orders'],
            ];
            $this->pipelineCount++;
        });
    }

    /**
     * @param  array<int, int>  $artefactIds
     * @return Collection<int, Collection<int, array{id: int, artefact_id: int, name: string, run_sources: array<int, string>, expiry_date: string|null, pdf_url: string}>>
     */
    public function getPublishedLabelsByArtefact(array $artefactIds): Collection
    {
        if (!$artefactIds) {
            return collect();
        }

        return ArtefactLabel::query()
            ->whereIn('artefact_id', $artefactIds)
            ->where('state', ArtefactLabelStateEnum::PUBLISHED)
            ->orderBy('name')
            ->get(['id', 'artefact_id', 'name', 'layout'])
            ->map(fn (ArtefactLabel $label) => [
                'id'          => $label->id,
                'artefact_id' => $label->artefact_id,
                'name'        => $label->name,
                'run_sources' => DownloadArtefactLabelPdf::getRunSources($label),
                'expiry_date' => $this->getPrintedText($label, 'expiry_date'),
                'pdf_url'     => route('grp.models.artefact.labels.pdf', ['artefact' => $label->artefact_id, 'label' => $label->id]),
            ])
            ->groupBy('artefact_id');
    }

    /**
     * @param  array<int, int>  $artefactIds
     * @return array<int, array{expiry_months: int|null, period_after_opening: string|null}>
     */
    private function getShelfLivesByArtefact(array $artefactIds): array
    {
        return Artefact::whereIn('id', $artefactIds)
            ->with(['artefactFamily:id,data', 'tradeUnit:id,label_info'])
            ->get(['id', 'settings', 'artefact_family_id', 'trade_unit_id'])
            ->mapWithKeys(fn (Artefact $artefact) => [$artefact->id => $artefact->runShelfLife()])
            ->all();
    }

    private function getPrintedText(ArtefactLabel $label, string $source): ?string
    {
        foreach (Arr::get($label->layout, 'fields', []) ?? [] as $field) {
            if (Arr::get($field, 'source') === $source && trim((string) Arr::get($field, 'text', '')) !== '') {
                return trim(Arr::get($field, 'text'));
            }
        }

        return null;
    }

    /**
     * The date the label design currently holds, so the popup opens on it rather than on nothing.
     * Labels keep it as printed text, which is not always a date anyone can parse.
     */
    private function getLabelExpiryDate(object $item): ?string
    {
        $printed = collect($item->published_labels)->pluck('expiry_date')->filter()->first();

        if (!$printed) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $printed)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Plain Y-m-d, never the model's own cast attribute: that one reads back as a Carbon and leaves
     * the page as a full ISO timestamp, which is neither what a date input nor a label wants.
     */
    private function getRunExpiryDate(object $item): ?string
    {
        return $item->run_expiry_date ? Carbon::parse($item->run_expiry_date)->format('Y-m-d') : null;
    }

    /**
     * What the Create job order form offers: every product this factory makes, with what the
     * planner should see before adding it (stock on hand, lines already on the board). Only
     * loaded when the form opens, the list runs to thousands.
     *
     * @return array{reasons: array<int, string>, periods_after_opening: array<int, array{value: string, label: string}>, artefacts: array<int, array<string, mixed>>}
     */
    public function getManualJobOrderOptions(): array
    {
        $onBoard = PartnerShoppingListItem::whereOnToProduceBoard(DB::table('partner_shopping_list_items'))
            ->whereNull('deleted_at')
            ->where(function ($query) {
                $query->where('partner_organisation_id', $this->organisation->id)
                    ->orWhere(function ($query) {
                        $query->whereNull('partner_organisation_id')->where('organisation_id', $this->organisation->id);
                    });
            })
            ->groupBy('stock_id')
            ->select('stock_id', DB::raw('count(*) as lines'));

        $runSources = $this->getPublishedLabelsByArtefact(
            ArtefactLabel::where('state', ArtefactLabelStateEnum::PUBLISHED)
                ->whereIn('artefact_id', Artefact::where('production_id', $this->production->id)->select('id'))
                ->distinct()
                ->pluck('artefact_id')
                ->all()
        )->map(fn (Collection $labels) => $labels->pluck('run_sources')->flatten()->unique()->values()->all());

        $recipeSteps = DB::table('artefacts_manufacture_tasks')
            ->join('manufacture_tasks', 'manufacture_tasks.id', 'artefacts_manufacture_tasks.manufacture_task_id')
            ->whereIn('artefacts_manufacture_tasks.artefact_id', Artefact::where('production_id', $this->production->id)->select('id'))
            ->orderBy('artefacts_manufacture_tasks.position')
            ->orderBy('artefacts_manufacture_tasks.id')
            ->get(['artefacts_manufacture_tasks.id', 'artefacts_manufacture_tasks.artefact_id', 'artefacts_manufacture_tasks.label', 'artefacts_manufacture_tasks.units_per_artefact', 'artefacts_manufacture_tasks.mix_batch_kg', 'manufacture_tasks.name', 'manufacture_tasks.is_recorded_in_kg'])
            ->groupBy('artefact_id')
            ->map(fn (Collection $steps) => $steps->map(fn ($step) => [
                'id'   => $step->id,
                'name' => $step->name.($step->label ? ' – '.$step->label : ''),
                'mix'  => $step->is_recorded_in_kg && $step->mix_batch_kg > 0 && $step->units_per_artefact > 0
                    ? ['kg_per_piece' => (float) $step->units_per_artefact, 'mix_kg' => (float) $step->mix_batch_kg, 'shared' => (bool) $step->label]
                    : null,
            ])->values()->all());

        return [
            'reasons'                 => StoreManualJobOrder::REASONS,
            'periods_after_opening'   => TradeUnitBestBeforeEnum::periodAfterOpeningOptions(),
            'artefacts' => DB::table('artefacts')
                ->join('org_stocks', 'org_stocks.id', 'artefacts.org_stock_id')
                ->leftJoin('artefact_families', 'artefact_families.id', 'artefacts.artefact_family_id')
                ->leftJoin('trade_units', 'trade_units.id', 'artefacts.trade_unit_id')
                ->join('stocks', 'stocks.id', 'org_stocks.stock_id')
                ->leftJoinSub($onBoard, 'on_board', 'on_board.stock_id', 'org_stocks.stock_id')
                ->where('artefacts.production_id', $this->production->id)
                ->whereNull('artefacts.deleted_at')
                ->orderBy('artefacts.code')
                ->get([
                    'artefacts.id',
                    'artefacts.code',
                    'artefacts.name',
                    'artefacts.artefact_department_id',
                    'artefacts.org_stock_id',
                    'artefacts.recommended_batch_size',
                    'org_stocks.packed_in',
                    'org_stocks.quantity_available as stock_available',
                    'stocks.gross_weight',
                    DB::raw('coalesce(on_board.lines, 0) as on_board'),
                    'artefacts.settings',
                    'artefact_families.data as family_data',
                    'trade_units.label_info as trade_unit_label_info',
                ])
                ->map(fn ($artefact) => [
                    'id'              => $artefact->id,
                    'code'            => $artefact->code,
                    'name'            => $artefact->name,
                    'artefact_department_id' => $artefact->artefact_department_id,
                    'packed_in'       => $artefact->packed_in ? (float) $artefact->packed_in : null,
                    'stock_available' => $artefact->stock_available !== null ? (float) $artefact->stock_available : null,
                    'gross_weight'    => $artefact->gross_weight ? (int) $artefact->gross_weight : null,
                    'on_board'        => (int) $artefact->on_board,
                    'run_sources'     => $runSources->get($artefact->id, []),
                    'org_stock_id'    => $artefact->org_stock_id,
                    'steps'           => $recipeSteps->get($artefact->id, []),
                    'recommended_batch_size' => $artefact->recommended_batch_size ? (int) $artefact->recommended_batch_size : null,
                    'shelf_life'      => Artefact::resolveShelfLife(
                        json_decode($artefact->settings ?? 'null', true),
                        json_decode($artefact->family_data ?? 'null', true),
                        json_decode($artefact->trade_unit_label_info ?? 'null', true)
                    ),
                ])
                ->all(),
        ];
    }

    /** @return array<int, array{id: int, name: string, open_job_orders: int, hidden: bool, department_ids: array<int, int>}> */
    public function getArtisanWorkload(): array
    {
        $hiddenIds     = Arr::get($this->production->data, 'hidden_artisan_ids', []);
        $departmentIds = GetArtisanDepartments::make()->departmentIdsByArtisan($this->production);

        return Employee::query()
            ->where('employees.organisation_id', $this->organisation->id)
            ->where('employees.state', EmployeeStateEnum::WORKING)
            ->leftJoin('job_orders', function ($join) {
                $join->on('job_orders.employee_id', 'employees.id')
                    ->where('job_orders.production_id', $this->production->id)
                    ->whereNull('job_orders.deleted_at')
                    ->whereIn('job_orders.state', PickDepartmentArtisans::openJobOrderStates());
            })
            ->groupBy('employees.id', 'employees.contact_name')
            ->orderByRaw('count(job_orders.id), employees.contact_name')
            ->get(['employees.id', 'employees.contact_name', DB::raw('count(job_orders.id) as open_job_orders')])
            ->map(fn (Employee $employee) => [
                'id'              => $employee->id,
                'name'            => $employee->contact_name,
                'open_job_orders' => (int) $employee->open_job_orders,
                'hidden'          => in_array($employee->id, $hiddenIds),
                'department_ids'  => $departmentIds->get($employee->id, []),
            ])
            ->all();
    }

    public function getSubNavigation(array $routeParameters): array
    {
        $tab = fn (string $label, string $route, string $icon, ?int $number = null) => array_filter([
            'label'    => $label,
            'root'     => $route,
            'route'    => ['name' => $route, 'parameters' => $routeParameters],
            'leftIcon' => ['icon' => ['fal', $icon], 'tooltip' => $label],
            'number'   => $number,
        ]);

        $openItems = PartnerShoppingListItem::whereOnToProduceBoard(PartnerShoppingListItem::query())
            ->where(function ($query) {
                $query->where('partner_organisation_id', $this->organisation->id)
                    ->orWhere(function ($query) {
                        $query->whereNull('partner_organisation_id')->where('organisation_id', $this->organisation->id);
                    });
            })
            ->count();

        return [
            $tab(__('Board'), 'grp.org.productions.show.to_produce.index', 'fa-columns', $openItems) + ['isAnchor' => true],
            $tab(__('All'), 'grp.org.productions.show.to_produce.list', 'fa-bars'),
            $tab(__('By artisan'), 'grp.org.productions.show.to_produce.by_artisan', 'fa-user-hard-hat'),
            $tab(__('By category'), 'grp.org.productions.show.to_produce.by_category', 'fa-layer-group'),
            $tab(__('By buyer'), 'grp.org.productions.show.to_produce.by_for', 'fa-building'),
            $tab(__('Mixes'), 'grp.org.productions.show.to_produce.mixes', 'fa-blender-phone'),
        ];
    }

    /**
     * The lanes or groups, built once: building the board lanes also counts the hitchhikers and the
     * pipeline lines those props show.
     *
     * @return array<int, array{label: string, items: array<int, object>}>
     */
    private function groups(LengthAwarePaginator $items): array
    {
        return $this->groups ??= $this->getGroups($items);
    }

    public function htmlResponse(LengthAwarePaginator $items, ActionRequest $request): Response
    {
        $isGrouped = $this->groupBy && $this->groupBy !== 'mixes';

        return Inertia::render(
            'Org/Production/PartnerShippingList',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => __('To produce'),
                'pageHead'    => [
                    'icon'  => [
                        'icon'  => ['fal', 'fa-truck-loading'],
                        'title' => __('To produce'),
                    ],
                    'title'         => __('To produce'),
                    'subNavigation' => $this->getSubNavigation($request->route()->originalParameters()),
                ],
                'groupBy'      => $this->groupBy,
                'simpleBoard'  => $this->production->hasSimpleBoard(),
                'periodsAfterOpening' => TradeUnitBestBeforeEnum::periodAfterOpeningOptions(),
                'productionBlockedNotice' => fn () => $this->groupBy === 'board' ? GetOrdersBlockedByProduction::make()->notice($this->organisation) : null,
                'trialRuns'    => fn () => $this->groupBy === 'board' ? $this->getTrialRuns($request->user()) : null,
                'artisanWorkload' => fn () => in_array($this->groupBy, ['maker', 'board', 'mixes']) ? $this->getArtisanWorkload() : null,
                'groups'       => fn () => $isGrouped ? $this->groups($items) : null,
                'hitchhikers'  => function () use ($isGrouped, $items) {
                    if ($isGrouped) {
                        $this->groups($items);
                    }

                    return ['count' => $this->hitchhikerCount, 'showing' => $this->showHitchhikers];
                },
                'pipeline'     => function () use ($isGrouped, $items) {
                    if ($isGrouped) {
                        $this->groups($items);
                    }

                    return ['count' => $this->pipelineCount, 'ignoring' => $this->ignorePipeline];
                },
                'mixes'        => fn () => $this->groupBy === 'mixes' ? GetMixesToPrepare::run($this->production) : null,
                'mixJobOrders' => fn () => $this->groupBy === 'mixes' ? GetMixJobOrders::run($this->production) : null,
                'data'         => $isGrouped ? null : $items,
                'manualJobOrder' => Inertia::optional(fn () => $this->getManualJobOrderOptions()),
                'canDismiss'   => DismissToProduceItems::isAllowed($request->user(), $this->production),
                'canCreateJobOrder' => $request->user()->authTo([
                    'org-supervisor.'.$this->organisation->id,
                    "productions_operations.{$this->production->id}.orchestrate",
                ]),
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
                            'name'       => 'grp.org.productions.show.to_produce.index',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('To produce'),
                        'icon'  => 'fal fa-truck-loading',
                    ],
                ],
            ]
        );
    }
}
