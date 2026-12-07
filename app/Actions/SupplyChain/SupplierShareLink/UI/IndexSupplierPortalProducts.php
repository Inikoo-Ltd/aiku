<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-02 13:40
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\Actions\Procurement\OrgAgent\UI\GetAgentSalesProducts;
use App\Actions\Procurement\OrgAgent\UI\ShowAgentSales;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use App\Enums\Procurement\OrgSupplierProduct\OrgSupplierProductStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Helpers\Media;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use App\InertiaTable\InertiaTable;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The supplier's products on its page as a standard table: searched by code or name, narrowed by the Active / On hold /
 * Discontinued capsules, each with the packs sold and their value at the supplier's price in the last twelve whole
 * months and the twelve before. A product with nothing sold before has no percentage, it is new. A product another
 * supplier is preferred for in every organisation that buys it from this supplier shows On hold with a neutral reason,
 * never naming that supplier; a hold set by hand (is_available) is separate and stays as it is.
 */
class IndexSupplierPortalProducts
{
    use AsObject;

    private const array DISCONTINUED_STATES = [SupplierProductStateEnum::DISCONTINUING, SupplierProductStateEnum::DISCONTINUED];

    private function products(Supplier $supplier): Builder
    {
        return SupplierProduct::query()
            ->where('supplier_products.supplier_id', $supplier->id)
            ->where('supplier_products.state', '!=', SupplierProductStateEnum::IN_PROCESS);
    }

    private function whereStatus(Builder $query, string $status): Builder
    {
        $heldForPreferred = self::heldForPreferredSql();

        return match ($status) {
            'discontinued' => $query->whereIn('supplier_products.state', self::DISCONTINUED_STATES),
            'on_hold'      => $query->whereNotIn('supplier_products.state', self::DISCONTINUED_STATES)
                ->where(fn (Builder $query) => $query->where('supplier_products.is_available', false)->orWhereRaw($heldForPreferred)),
            default        => $query->whereNotIn('supplier_products.state', self::DISCONTINUED_STATES)
                ->where('supplier_products.is_available', true)->whereRaw("not $heldForPreferred"),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function statusLabels(): array
    {
        return ['active' => __('Active'), 'on_hold' => __('On hold'), 'discontinued' => __('Discontinued')];
    }

    /**
     * The Active / On hold / Discontinued capsules over the table, with how many of each.
     *
     * @return array{facets: array{state: list<array{value: string, label: string, count: int}>}, active_facets: array{state: string|null}}
     */
    public function facets(Supplier $supplier, string $prefix): array
    {
        return [
            'facets'        => ['state' => collect(self::statusLabels())->map(fn (string $label, string $status) => [
                'value' => $status,
                'label' => $label,
                'count' => $this->whereStatus($this->products($supplier), $status)->count(),
            ])->values()->all()],
            'active_facets' => ['state' => $this->selectedStatus($prefix)],
        ];
    }

    private function selectedStatus(?string $prefix): ?string
    {
        $status = request()->input(($prefix ? $prefix.'_' : '').'facets.state');

        return array_key_exists((string) $status, self::statusLabels()) ? $status : null;
    }

    public function handle(Supplier $supplier, ?string $token = null, ?string $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($query) => $query->whereStartWith('supplier_products.code', $value)->orWhereAnyWordStartWith('supplier_products.name', $value));
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $status   = $this->selectedStatus($prefix);
        $products = QueryBuilder::for($status ? $this->whereStatus($this->products($supplier), $status) : $this->products($supplier))
            ->defaultSort('code')
            ->select('supplier_products.*')
            ->selectRaw(self::heldForPreferredSql().' as is_held_for_preferred')
            ->with(['image', 'tradeUnits.image'])
            ->allowedSorts(['code', 'name', 'cost'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix)
            ->withQueryString();

        $sold        = $this->sold($products->getCollection()->pluck('id')->all());
        $stateLabels = SupplierProductStateEnum::labels();

        $products->setCollection($products->getCollection()->map(function (SupplierProduct $product) use ($sold, $stateLabels, $token) {
            $imageOwner   = $product->image_id ? $product : $product->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
            $pricePerPack = (float) $product->cost * ($product->units_per_pack ?: 1);
            $packs        = round((float) ($sold[$product->id]->packs ?? 0), 1);
            $previous     = round((float) ($sold[$product->id]->previous_packs ?? 0), 1);
            $status       = match (true) {
                in_array($product->state, self::DISCONTINUED_STATES, true) => 'discontinued',
                !$product->is_available, $product->is_held_for_preferred => 'on_hold',
                default => 'active',
            };

            return [
                'id'             => $product->id,
                'code'           => $product->code,
                'name'           => $product->name,
                'image'          => $imageOwner?->imageSources(80, 80),
                'image_full'     => $imageOwner?->image ? $this->fullResolutionUrls($imageOwner->image, $token) : null,
                'status'         => $status,
                'status_reason'  => match (true) {
                    $status === 'discontinued' => data_get($product->data, UpdateSupplierProduct::DISCONTINUED_REASON_KEY),
                    $status === 'on_hold' && $product->is_available => __('No new orders are planned for this item at present.'),
                    default => null,
                },
                'status_label'   => $status === 'discontinued' ? ($stateLabels[$product->state->value] ?? __('Discontinued')) : self::statusLabels()[$status],
                'cost'           => (float) $product->cost,
                'units_per_pack' => $product->units_per_pack ?: 1,
                'packs'          => $packs,
                'sold'           => round($packs * $pricePerPack, 2),
                'previous'       => round($previous * $pricePerPack, 2),
                'change'         => $previous > 0 ? round(($packs / $previous - 1) * 100, 1) : null,
            ];
        }));

        return $products;
    }

    public function tableStructure(Supplier $supplier, ?string $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($supplier, $prefix) {
            if ($prefix) {
                $table->name($prefix)->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('product'), __('products')])
                ->withEmptyState(['title' => __('No products'), 'count' => $this->products($supplier)->count()])
                ->column(key: 'code', label: __('Product'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'status', label: __('Status'), canBeHidden: false)
                ->column(key: 'cost', label: __('Your price'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'packs', label: __('Packs sold'), tooltip: __('Packs sold in the last 12 whole months'), align: 'right')
                ->column(key: 'sold', label: __('Sold, at your prices'), canBeHidden: false, align: 'right')
                ->column(key: 'change', label: __('Difference'), tooltip: __('Against the 12 months before'), align: 'right')
                ->defaultSort('code');
        };
    }

    /**
     * True when the product is bought by at least one organisation and every organisation buying it prefers another supplier.
     */
    public static function heldForPreferredSql(): string
    {
        $links = "from org_supplier_products osp
            join org_stock_has_org_supplier_products link on link.org_supplier_product_id = osp.id and link.status
            join organisations on organisations.id = osp.organisation_id and organisations.type <> '".OrganisationTypeEnum::AGENT->value."'
            where osp.supplier_product_id = supplier_products.id and osp.state = '".OrgSupplierProductStateEnum::ACTIVE->value."' and osp.is_available";

        return "(exists (select 1 $links) and not exists (select 1 $links and not ".OrgStockHasOrgSupplierProduct::outrankedSql('link').'))';
    }

    /**
     * @param  list<int>  $supplierProductIds
     * @return Collection<int, object>
     */
    private function sold(array $supplierProductIds): Collection
    {
        if (!$supplierProductIds) {
            return collect();
        }

        $to           = now()->subMonthNoOverflow()->format('Y-m');
        $from         = now()->subMonthsNoOverflow(12)->format('Y-m');
        $previousTo   = now()->subMonthsNoOverflow(13)->format('Y-m');
        $previousFrom = now()->subMonthsNoOverflow(24)->format('Y-m');
        $packs        = '(r.cogs_org_currency / nullif(os.sku_value, 0)) * '.ShowAgentSales::EXTERNAL_SHARE.' / '.GetAgentSalesProducts::suppliersOfSql('os.id');

        return DB::table('org_stock_has_org_supplier_products as link')
            ->join('org_supplier_products as osp', 'osp.id', 'link.org_supplier_product_id')
            ->join('org_stocks as os', 'os.id', 'link.org_stock_id')
            ->join('org_stock_time_series as ts', fn ($join) => $join->on('ts.org_stock_id', 'os.id')->where('ts.frequency', TimeSeriesFrequencyEnum::MONTHLY->value))
            ->join('org_stock_time_series_records as r', 'r.org_stock_time_series_id', 'ts.id')
            ->where('link.status', true)
            ->whereIn('osp.supplier_product_id', $supplierProductIds)
            ->whereBetween('r.period', [$previousFrom, $to])
            ->groupBy('osp.supplier_product_id')
            ->selectRaw("osp.supplier_product_id,
                sum(case when r.period between ? and ? then $packs end) as packs,
                sum(case when r.period between ? and ? then $packs end) as previous_packs", [$from, $to, $previousFrom, $previousTo])
            ->get()
            ->keyBy('supplier_product_id');
    }

    /**
     * The supplier opens the image through its own link; staff previewing the page through the staff media route.
     *
     * @return array{original_url: string, download_url: string}
     */
    public function fullResolutionUrls(Media $media, ?string $token): array
    {
        if ($token === null) {
            return $media->fullResolutionUrls();
        }

        return [
            'original_url' => route('grp.supplier_share.image', ['token' => $token, 'media' => $media->ulid, 'inline' => true]),
            'download_url' => route('grp.supplier_share.image', ['token' => $token, 'media' => $media->ulid]),
        ];
    }
}
