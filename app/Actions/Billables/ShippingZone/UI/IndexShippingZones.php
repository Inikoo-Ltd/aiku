<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Sept 2025 11:59:04 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Billables\ShippingZone\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithBillablesAuthorisation;
use App\Http\Resources\Catalogue\ShippingZonesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Billables\ShippingZone;
use App\Models\Billables\ShippingZoneSchema;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\QueryBuilder\AllowedFilter;

class IndexShippingZones extends OrgAction
{
    use WithBillablesAuthorisation;


    public function handle(ShippingZoneSchema $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('shipping_zones.code', $value)
                    ->orWhereStartWith('shipping_zones.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(ShippingZone::class);

        $queryBuilder->where('shipping_zones.shipping_zone_schema_id', $parent->id);


        $queryBuilder->leftjoin('shipping_zone_stats', 'shipping_zone_stats.shipping_zone_id', '=', 'shipping_zones.id');
        $queryBuilder->leftjoin('currencies', 'shipping_zones.currency_id', '=', 'currencies.id');

        $queryBuilder
            ->defaultSort('shipping_zones.position')
            ->select([
                'shipping_zones.id',
                'shipping_zones.slug',
                'shipping_zones.code',
                'shipping_zones.name',
                'shipping_zones.price',
                'shipping_zones.territories',
                'shipping_zones.position',
                'shipping_zones.status',
                'shipping_zones.created_at',
                'currencies.code as currency_code'
            ]);

        return $queryBuilder->allowedSorts(['name', 'status', 'position'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(ShippingZoneSchema $parent, ?array $modelOperations = null, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withEmptyState(
                    match (class_basename($parent)) {
                        'ShippingZoneSchema' => [
                            'title' => __("No shipping zones found"),
                        ],
                        default => null
                    }
                );
            $table->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'position', label: __('Process order'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'territories', label: __('Territories'), canBeHidden: false);
            $table->column(key: 'price', label: __('Price'), canBeHidden: false);
        };
    }

    public function jsonResponse(LengthAwarePaginator $shippingZones): AnonymousResourceCollection
    {
        return ShippingZonesResource::collection($shippingZones);
    }
}
