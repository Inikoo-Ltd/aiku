<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 25 May 2023 21:14:38 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\StoredItems\UI;

use App\Actions\Retina\Fulfilment\UI\ShowRetinaStorageDashboard;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Http\Resources\Fulfilment\StoredItemResource;
use App\InertiaTable\InertiaTable;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\StoredItem;
use App\Models\SysAdmin\Group;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexRetinaStoredItems extends RetinaAction
{
    public function handle(FulfilmentCustomer|Pallet $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('slug', $value);
            });
        });

        $storableFilter = AllowedFilter::callback('storable', function ($query, $value) {
            if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                $query->whereNotIn('stored_items.state', [
                    StoredItemStateEnum::DISCONTINUING->value,
                    StoredItemStateEnum::DISCONTINUED->value,
                ]);
            }
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        return QueryBuilder::for(StoredItem::class)
            ->select(
                'stored_items.id',
                'stored_items.slug',
                'stored_items.reference',
                'stored_items.state',
                'stored_items.name',
                'stored_items.total_quantity',
                'stored_items.number_pallets',
                'stored_items.number_audits',
            )
            ->defaultSort('reference')
            ->when($parent, function ($query) use ($parent) {
                if ($parent instanceof FulfilmentCustomer) {
                    $query->where('fulfilment_customer_id', $parent->id);
                } elseif ($parent instanceof Pallet) {
                    $query->join('pallet_stored_items', 'pallet_stored_items.stored_item_id', '=', 'stored_items.id')
                        ->where('pallet_stored_items.pallet_id', $parent->id);
                }
            })
            ->allowedSorts(['reference', 'total_quantity', 'name', 'number_pallets', 'number_audits', 'pallet_reference'])
            ->allowedFilters([$globalSearch, $storableFilter, 'slug', 'state'])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure($parent, ?array $modelOperations = null, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix) {

            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            $table
                ->withGlobalSearch()
                ->withEmptyState(
                    [
                        'title'         => __("No stored items found"),
                        'count'         => $parent->count(),
                        'description'   => __("No items stored in any pallets")
                    ]
                )
                ->column(key: 'state', label: '', canBeHidden: false, type: 'icon')
                ->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true)
                ->column(key: 'number_pallets', label: __("Pallets"), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'number_audits', label: __("Audits"), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'state_label', label: __("State"), canBeHidden: false, align: 'right')
                ->column(key: 'total_quantity', label: __("Quantity"), canBeHidden: false, sortable: true, align: 'right');

            $table->defaultSort('reference');
        };
    }

    public function authorize(ActionRequest $request): bool
    {
        return true;
    }


    public function jsonResponse(LengthAwarePaginator $storedItems): AnonymousResourceCollection
    {
        return StoredItemResource::collection($storedItems);
    }


    public function htmlResponse(LengthAwarePaginator $storedItems, ActionRequest $request): Response
    {
        $actions = [];

        $actions[] = [
            'type' => 'button',
            'style' => 'edit',
            'tooltip' => __("Bulk Edit SKO"),
            'label' => __("Bulk Edit SKO"),
            'key' => 'edit_sku',
            'route' => [
                'name' => 'grp.org.fulfilments.show.crm.customers.show.stored-items.create',
                'parameters' => $request->route()->originalParameters()
            ]
        ];

        if ($this->fulfilmentCustomer && $this->website->shop->type == ShopTypeEnum::FULFILMENT) {
            $actions[] = [
                'type' => 'button',
                'style' => 'tertiary',
                'tooltip' => __("Download PDF"),
                'label' => __("Download PDF"),
                'icon'  => 'fal fa-file-pdf',
                'key' => 'download_pdf',
                'route' => [
                    'name' => 'retina.fulfilment.itemised_storage.stored-items.pdf.export',
                    'parameters' => [
                        'fulfilmentCustomer'    => $this->fulfilmentCustomer->id,
                        'type'  => 'pdf',
                    ]
                ]
            ];
        }

        return Inertia::render(
            'Storage/RetinaStoredItems',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => __("SKOs"),
                'pageHead'    => [
                    'title'   => __("SKOs"),
                    'actions' => $actions
                ],
                'bulk_edit_upload' => [
                    'title' => [
                        'label' => __("Bulk Edit Customer's SKO"),
                        'information' => __('The list of column file: stored_items')
                    ],
                    'progressDescription'   => __('Editing stored item'),
                    'upload_spreadsheet' => $this->buildUploadSpreadsheetConfig($this->fulfilmentCustomer)
                ],
                'data' => StoredItemResource::collection($storedItems),
            ]
        )->table($this->tableStructure($storedItems));
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($request);

        return $this->handle($this->fulfilmentCustomer);
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowRetinaStorageDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name' => 'retina.fulfilment.storage.stored-items.index'
                        ],
                        'label' => __("SKOs"),
                        'icon'  => 'fal fa-bars',
                    ],

                ]
            ]
        );
    }

    protected function buildUploadSpreadsheetConfig(FulfilmentCustomer|Group $customer): array
    {
        if ($customer instanceof Group) {
            return [];
        }

        $downloadRoute = 'retina.fulfilment.itemised_storage.stored_items.export';

        return [
            'event'           => 'action-progress',
            'channel'         => 'retina.personal.'.$this->organisation->id,
            'required_fields' => ['reference_do_not_modify', 'name', 'units_per_carton_0_not_in_cartons'],
            'template'        => [
                'label' => __('Download template (.xlsx)'),
            ],
            'route'           => [
                'upload'   => [
                    'name'       => 'retina.models.stored-items.bulk_edit.import',
                    'parameters' => []
                ],
                'download' => [
                    'name'       => $downloadRoute,
                    'parameters' => [
                        'organisation'       => $customer->organisation->slug,
                        'fulfilment'         => $customer->fulfilment->slug,
                        'fulfilmentCustomer' => $customer->slug,
                        'type'               => 'xlsx'
                    ]
                ],
            ],
        ];
    }
}
