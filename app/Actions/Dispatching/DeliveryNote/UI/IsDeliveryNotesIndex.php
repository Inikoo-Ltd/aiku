<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 13 May 2025 19:02:55 Malaysia Time, Plane KL-Bali
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UI;

use App\Actions\SysAdmin\User\GetUserCurrentEmployee;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Http\Resources\Dispatching\DeliveryNotesResource;
use App\Models\Dispatching\DeliveryNoteItem;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Group;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;

trait IsDeliveryNotesIndex
{
    use WithDeliveryNotesChannel;

    private Group|Warehouse|Shop|Order|Customer|CustomerClient $parent;
    private string $bucket;

    public function handle(Group|Warehouse|Shop|Order|Customer|CustomerClient $parent, $prefix = null, $bucket = 'all', $shopType = 'all', $isReturn = false, $replacementsOnly = false): LengthAwarePaginator
    {
        return $this->deliveryNotesQuery($parent, $prefix, $bucket, $shopType, $isReturn, $replacementsOnly)
            ->withPaginator($prefix, $this->getRecordsPerPage(), tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function deliveryNotesQuery(Group|Warehouse|Shop|Order|Customer|CustomerClient $parent, $prefix = null, $bucket = 'all', $shopType = 'all', $isReturn = false, $replacementsOnly = false): QueryBuilder
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereWith('delivery_notes.reference', $value)
                    ->orWhereWith('delivery_notes.tracking_number', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $currentSort = request('sort');

        // Ensure all / dispatched bucket order is not disturbed, otherwise would be hard to navigate
        $forceSortByPremiumDispatch = !in_array($bucket, ['all', 'dispatched']);

        // Returns are the ones needing attention, so they head every bucket whatever the sort asked for
        $forcedSorts = ['-is_returned'];

        if ($forceSortByPremiumDispatch) {
            $forcedSorts[] = '-is_priority';
        }

        if ($currentSort) {
            request()->merge([
                'sort'  => [
                    ...$forcedSorts,
                    ...(is_array($currentSort) ? $currentSort : [$currentSort]),
                ]
            ]);
        }

        $query = QueryBuilder::for(DeliveryNote::class);

        $query->leftjoin('customers', 'delivery_notes.customer_id', '=', 'customers.id');
        $query->leftjoin('organisations', 'delivery_notes.organisation_id', '=', 'organisations.id');
        $query->leftjoin('shops', 'delivery_notes.shop_id', '=', 'shops.id');
        $query->leftjoin('organisations as shop_organisations', 'shops.organisation_id', '=', 'shop_organisations.id');

        $this->whereDeliveryNotesChannel($query, $shopType);

        if ($bucket == 'unassigned') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::UNASSIGNED);
        } elseif ($bucket == 'queued') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::QUEUED);
        } elseif ($bucket == 'handling') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::HANDLING);
        } elseif ($bucket == 'handling_blocked') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::HANDLING_BLOCKED);
        } elseif ($bucket == 'picked') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::PICKED);
        } elseif ($bucket == 'packed') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::PACKED);
        } elseif ($bucket == 'packing') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::PACKING);
        } elseif ($bucket == 'finalised') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::FINALISED);
        } elseif ($bucket == 'inWarehouse') {
            $query->whereNotIn('delivery_notes.state', [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED]);
        } elseif ($bucket == 'dispatched') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED);
        } elseif ($bucket == 'cancelled') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::CANCELLED);
        } elseif ($bucket == 'dispatched_today') {
            $query->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED)
                ->where('delivery_notes.dispatched_at', '>=', Carbon::now($parent instanceof Group ? 'UTC' : ($parent->organisation->timezone?->name ?? 'UTC'))->startOfDay()->utc());
        }

        $query->leftJoin('delivery_note_order', 'delivery_note_order.delivery_note_id', '=', 'delivery_notes.id');
        $query->leftJoin('orders', 'orders.id', 'delivery_note_order.order_id');

        if ($parent instanceof Warehouse) {
            $query->where('delivery_notes.warehouse_id', $parent->id);
        } elseif ($parent instanceof Group) {
            $query->where('delivery_notes.group_id', $parent->id);
        } elseif ($parent instanceof Order) {
            $query->where('delivery_note_order.order_id', $parent->id);
        } elseif ($parent instanceof Customer) {
            $query->where('delivery_notes.customer_id', $parent->id);
            if (!$replacementsOnly) {
                $query->whereNot('delivery_notes.type', DeliveryNoteTypeEnum::REPLACEMENT);
            }
        } elseif ($parent instanceof CustomerClient) {
            $query->where('delivery_notes.customer_client_id', $parent->id);
        } elseif ($parent instanceof Shop) {
            $query->where('delivery_notes.shop_id', $parent->id);
        } else {
            abort(419);
        }

        if ($replacementsOnly) {
            $query->where('delivery_notes.type', DeliveryNoteTypeEnum::REPLACEMENT);
        }


        $query->where('shops.is_aiku', true);

        $allowedFilters = [$globalSearch];

        if ($bucket == 'handling_blocked') {
            $allowedFilters[] = AllowedFilter::callback('ready_to_pick', function ($query, $value) {
                $ready   = self::readyToPickCountSql();
                $waiting = '(SELECT count(*) FROM delivery_note_items w WHERE w.delivery_note_id = delivery_notes.id AND w.has_waiting_warehouse)';
                match ($value) {
                    'all'   => $query->whereRaw("$ready > 0 AND $ready = $waiting"),
                    'some'  => $query->whereRaw("$ready > 0"),
                    'not_all' => $query->whereRaw("NOT ($ready > 0 AND $ready = $waiting)"),
                    default => null,
                };
            });
        }

        if ($bucket == 'dispatched') {
            $query->leftJoin('countries', 'delivery_notes.delivery_country_id', '=', 'countries.id');

            $allowedFilters[] = AllowedFilter::callback('country', function ($query, $value) {
                $query->where('delivery_notes.delivery_country_id', $value);
            });

            $allowedFilters[] = AllowedFilter::callback('shop', function ($query, $value) {
                $query->where('delivery_notes.shop_id', $value);
            });

            $allowedFilters[] = AllowedFilter::callback('shipper', function ($query, $value) {
                $query->whereRaw(
                    "delivery_notes.shipping_data @> ?::jsonb",
                    [json_encode([['shipper_slug' => $value]])]
                );
            });

            $allowedFilters[] = AllowedFilter::callback('weight_bracket', function ($query, $value) {
                $bracketRanges = [
                    'up_to_1kg'  => [0, 1000],
                    '1_to_3kg'   => [1001, 3000],
                    '3_to_6kg'   => [3001, 6000],
                    '6_to_10kg'  => [6001, 10000],
                    '10_to_20kg' => [10001, 20000],
                    '20_to_31kg' => [20001, 31000],
                    'over_31kg'  => [31001, null],
                ];
                $range = $bracketRanges[$value] ?? null;
                if (!$range) {
                    return;
                }
                if ($value === 'over_31kg') {
                    $query->where('delivery_notes.effective_weight', '>', 31000);
                } elseif ($range[0] === 0) {
                    $query->where('delivery_notes.effective_weight', '<=', $range[1]);
                } else {
                    $query->whereBetween('delivery_notes.effective_weight', $range);
                }
            });
        }

        // Subquery to count the number of picking sessions for each delivery note
        // Using a correlated subquery to ensure we only get one row per delivery note
        $pickingSessionsCountSubquery = function ($query) {
            $query->selectRaw('COALESCE(COUNT(picking_session_id), 0)')
                ->from('picking_session_has_delivery_notes')
                ->whereColumn('picking_session_has_delivery_notes.delivery_note_id', 'delivery_notes.id');
        };

        // Subquery to concatenate picking session IDs for each delivery note
        // Using STRING_AGG Postgres SQL function to concatenate values with comma separator
        // COALESCE is used to handle NULL values, returning an empty string if no picking sessions exist
        $pickingSessionIdsSubquery = function ($query) {
            $query->selectRaw("COALESCE(STRING_AGG(CAST(picking_session_id AS VARCHAR), ','), '')")
                ->from('picking_session_has_delivery_notes')
                ->whereColumn('picking_session_has_delivery_notes.delivery_note_id', 'delivery_notes.id');
        };

        $dateColumn = 'delivery_notes.date';

        $dateColumn = match($bucket) {
            'handling'     => 'delivery_notes.handling_at',
            'waiting'      => 'delivery_notes.blocked_at',
            'picked'       => 'delivery_notes.picked_at',
            'packing'      => 'delivery_notes.packing_at',
            'packed'       => 'delivery_notes.packed_at',
            'finalised'    => 'delivery_notes.finalised_at',
            'dispatched'   => 'delivery_notes.dispatched_at',
            default        => 'delivery_notes.date',
        };

        $selectColumns = [
            'delivery_notes.id',
            'delivery_notes.reference',
            'delivery_notes.date as date',
            "$dateColumn as last_modified_date",
            'delivery_notes.data',
            'delivery_notes.state',
            'delivery_notes.handled_in_aurora',
            'delivery_notes.is_premium_dispatch',
            'delivery_notes.has_extra_packing',
            'delivery_notes.created_at',
            'delivery_notes.updated_at',
            'delivery_notes.slug',
            'delivery_notes.type',
            'delivery_notes.number_items',
            'delivery_notes.number_items_composition_dirty',
            'delivery_notes.weight',
            'delivery_notes.effective_weight',
            'delivery_notes.estimated_weight',
            'delivery_notes.parcels',
            'customers.slug as customer_slug',
            'customers.name as customer_name',
            'customers.is_vip as is_customer_vip',
            'shops.name as shop_name',
            'shops.slug as shop_slug',
            'organisations.name as organisation_name',
            'organisations.slug as organisation_slug',
            'shop_organisations.slug as shop_organisation_slug',
            'delivery_notes.customer_notes',
            'delivery_notes.private_warehouse_note as internal_notes',
            'delivery_notes.public_notes',
            'delivery_notes.shipping_notes',
            'delivery_notes.shipping_data',
            'orders.in_warehouse_at',
            DB::raw('COALESCE(delivery_notes.collection_address_id, orders.collection_address_id) as collection_address_id'),
        ];

        if ($isReturn) {
            $selectColumns[] = 'delivery_notes.is_returned';
            $query
                ->where('delivery_notes.is_returned', true);
        }

        if ($bucket == 'dispatched') {
            $selectColumns[] = 'countries.name as country_name';
            $selectColumns[] = 'countries.code as country_code';
        }

        return $query
            ->defaultSort(
                // Ensure all / dispatched bucket order is not disturbed, otherwise would be hard to navigate
                $forceSortByPremiumDispatch ? [
                    '-delivery_notes.is_returned',
                    '-is_priority',
                    "$dateColumn",
                ] : [
                    '-delivery_notes.is_returned',
                    "-$dateColumn",
                ]
            )
            ->with(['trolleys', 'pickingSessionTrolleys'])
            ->select($selectColumns)
            ->selectRaw(
                "
                COALESCE(
                    DATE_PART('day', NOW() - orders.in_warehouse_at),
                    0
                ) as number_of_days_in_warehouse
            "
            )
            ->selectRaw("(delivery_notes.is_premium_dispatch OR delivery_notes.type = 'replacement') as is_priority")
            ->selectRaw(
                "(orders.collection_address_id IS NULL
                AND EXISTS (SELECT 1 FROM countries oc WHERE oc.id = organisations.country_id AND oc.code = 'GB')
                AND EXISTS (SELECT 1 FROM countries dc WHERE dc.id = delivery_notes.delivery_country_id AND dc.code NOT IN ('GB', 'IM'))) as is_export"
            )
            ->selectSub($pickingSessionsCountSubquery, 'picking_sessions_count')
            ->selectSub($pickingSessionIdsSubquery, 'picking_session_ids')
            ->selectRaw("(SELECT count(*) FROM delivery_note_items dni_w WHERE dni_w.delivery_note_id = delivery_notes.id AND dni_w.has_waiting_warehouse = true) as waiting_warehouse_count")
            ->selectRaw("(SELECT count(*) FROM delivery_note_items dni_c WHERE dni_c.delivery_note_id = delivery_notes.id AND dni_c.has_waiting_crm = true) as waiting_crm_count")
            ->when($bucket == 'handling_blocked', fn ($query) => $query
                ->selectRaw(self::readyToPickCountSql().' as ready_to_pick_count')
                ->selectRaw('(SELECT count(*) FROM delivery_note_items t WHERE t.delivery_note_id = delivery_notes.id) as items_count'))
            ->allowedSorts([
                'reference',
                'date',
                'number_items',
                'customer_name',
                'type',
                'effective_weight',
                'picking_sessions_count',
                'number_of_days_in_warehouse',
                'sort_picker',
                'sort_packer',
                'sort_trolleys',
                'is_premium_dispatch',
                'is_priority',
                'is_returned',
                'sort_picked_bays',
                'parcels'
            ])
            ->allowedFilters($allowedFilters)
            ->withBetweenDates(['date']);
    }

    private static function readyToPickCountSql(): string
    {
        return '(SELECT count(*) FROM delivery_note_items r WHERE r.delivery_note_id = delivery_notes.id AND '.DeliveryNoteItem::readyToPickSql('r').')';
    }

    protected function getRecordsPerPage(): ?int
    {
        return null;
    }

    public function tableStructure(Group|Warehouse|Shop|Order|Customer|CustomerClient $parent, $prefix = null, $bucket = 'all', $shopType = 'all', $isReturn = false): Closure
    {
        $employee = null;
        if (!request()->user() instanceof WebUser) {
            $employee = GetUserCurrentEmployee::run(request()->user()->permissionsHolder());
        }
        $pickerEmployee = null;
        if ($employee && (!$parent instanceof Warehouse || $parent->canBeWorkedInBy(request()->user()))) {
            $pickerEmployee = $employee->jobPositions()->where('name', 'Picker')->first();
        }

        return function (InertiaTable $table) use ($isReturn, $parent, $prefix, $bucket, $pickerEmployee, $shopType) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }


            $table->betweenDates(['date']);

            $noResults = __("No delivery notes found");
            $count     = 0;
            if ($parent instanceof Customer) {
                $count     = $parent->stats->number_delivery_notes;
                $noResults = __("Customer has no delivery notes");
            } elseif ($parent instanceof CustomerClient) {
                $count     = $parent->stats->number_delivery_notes;
                $noResults = __("This customer client hasn't place any delivery notes");
            } elseif ($parent instanceof Group) {
                $count = $parent->orderingStats->number_delivery_notes;
            } elseif ($parent instanceof Warehouse) {
                $count = $parent->organisation->orderingStats->number_delivery_notes;

                if ($shopType == 'dropshipping') {
                    if ($bucket == 'unassigned') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_unassigned;
                    } elseif ($bucket == 'queued') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_queued;
                    } elseif ($bucket == 'handling') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_handling;
                    } elseif ($bucket == 'handling_blocked') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_handling_blocked;
                    } elseif ($bucket == 'picked') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_packed;
                    } elseif ($bucket == 'packing') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_packed;
                    } elseif ($bucket == 'packed') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_packed;
                    } elseif ($bucket == 'finalised') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_finalised;
                    } elseif ($bucket == 'dispatched') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_dispatched;
                    } elseif ($bucket == 'cancelled') {
                        $count = $parent->organisation->orderingStats->number_dropshipping_shop_delivery_notes_state_cancelled;
                    }
                }
            } elseif ($parent instanceof Shop) {
                $count = $parent->orderingStats->number_delivery_notes;
            } elseif ($parent instanceof Order) {
                $noResults = __("No delivery notes has been created for this order");
                $count     = $parent->stats->number_delivery_notes ?? 0;
            }

            $dateColumn = match($bucket) {
                'handling'     => __('Handling At'),
                'waiting'      => __('Set as Waiting at'),
                'picked'       => __('Picked at'),
                'packing'      => __('Packing at'),
                'packed'       => __('Picked at'),
                'finalised'    => __('Finalised at'),
                'dispatched'   => __('Dispatched at'),
                default        => __('Submitted Date'),
            };

            $table
                ->withGlobalSearch()
                ->withEmptyState(
                    [
                        'title' => $noResults,
                        'count' => $count
                    ]
                );

            if ($bucket == 'handling_blocked' && $parent instanceof Warehouse) {
                $table->selectFilter('ready_to_pick', [
                    'all'  => __('Every waiting item ready'),
                    'some' => __('Some waiting items ready'),
                    'not_all' => __('Not ready yet'),
                ], __('Ready to pick'));
            }

            if ($bucket == 'dispatched' && $parent instanceof Warehouse) {
                $weightBracketOptions = [
                    'up_to_1kg'  => __('Up to').' 1 kg',
                    '1_to_3kg'   => '1-3 kg',
                    '3_to_6kg'   => '3-6 kg',
                    '6_to_10kg'  => '6-10 kg',
                    '10_to_20kg' => '10-20 kg',
                    '20_to_31kg' => '10-31 kg',
                    'over_31kg'  => __('Over').' 31 kg',
                ];

                $countryOptions = DB::table('delivery_notes')
                    ->join('countries', 'delivery_notes.delivery_country_id', '=', 'countries.id')
                    ->where('delivery_notes.warehouse_id', $parent->id)
                    ->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED->value)
                    ->distinct()
                    ->orderBy('countries.name')
                    ->select('countries.id', 'countries.name')
                    ->get()
                    ->mapWithKeys(fn ($c) => [(string) $c->id => $c->name])
                    ->all();

                $shopOptions = DB::table('delivery_notes')
                    ->join('shops', 'delivery_notes.shop_id', '=', 'shops.id')
                    ->where('delivery_notes.warehouse_id', $parent->id)
                    ->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED->value)
                    ->where('shops.is_aiku', true)
                    ->distinct()
                    ->orderBy('shops.name')
                    ->select('shops.id', 'shops.name')
                    ->get()
                    ->mapWithKeys(fn ($s) => [(string) $s->id => $s->name])
                    ->all();

                $shipperRows = DB::select("
                    SELECT DISTINCT ON (elem->>'shipper_slug')
                        elem->>'shipper_slug' as slug,
                        elem->>'shipper_label' as label
                    FROM delivery_notes, jsonb_array_elements(
                        CASE WHEN jsonb_typeof(shipping_data) = 'array' THEN shipping_data ELSE '[]'::jsonb END
                    ) as elem
                    WHERE warehouse_id = ?
                    AND state = ?
                    AND jsonb_typeof(shipping_data) = 'array'
                    AND shipping_data != '[]'::jsonb
                    AND elem->>'shipper_slug' IS NOT NULL
                    ORDER BY elem->>'shipper_slug', length(elem->>'shipper_label') DESC
                ", [$parent->id, DeliveryNoteStateEnum::DISPATCHED->value]);

                $shipperOptions = collect($shipperRows)
                    ->mapWithKeys(fn ($s) => [$s->slug => $s->label ?: $s->slug])
                    ->all();

                $table
                    ->selectFilter('country', $countryOptions, __('Country'))
                    ->selectFilter('shop', $shopOptions, __('Shop'))
                    ->selectFilter('shipper', $shipperOptions, __('Shipper'))
                    ->selectFilter('weight_bracket', $weightBracketOptions, __('Weight (DPD)'));
            }

            if ($bucket == 'all') {
                $table->column(key: 'state', label: '', type: 'icon');
            }

            $table->column(key: 'reference', label: __('Reference'), canBeHidden: false, sortable: true, searchable: true);

            if ($bucket == 'handling' || $bucket == 'handling_blocked' || $bucket == 'picked' || $bucket == 'packing') {
                $table->column(key: 'sort_trolleys', label: __('Trolleys'), canBeHidden: false, sortable: true, searchable: true);
            }

            if ($bucket == 'handling_blocked' || $bucket == 'picked' || $bucket == 'packing') {
                $table->column(key: 'sort_picked_bays', label: __('Picked bays'), canBeHidden: false, sortable: true, searchable: true);
            }

            $table->column(key: 'date', label: $dateColumn, canBeHidden: false, sortable: true, searchable: true, align: 'right');
            if (!$parent instanceof Customer) {
                $table->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, sortable: true, searchable: true);
            }
            if ($parent instanceof Group) {
                $table->column(key: 'organisation_name', label: __('Organisation'), canBeHidden: false, searchable: true);
                $table->column(key: 'shop_name', label: __('Shop'), canBeHidden: false, searchable: true);
            }
            $table->column(key: 'effective_weight', label: __('Weight'), canBeHidden: false, sortable: true, searchable: true, align: 'right');

            $table->column(key: 'parcels', label: __('Parcel'), canBeHidden: false, sortable: true, searchable: true);

            $table->column(key: 'number_items', label: __('Items'), canBeHidden: false, sortable: true, searchable: true);

            if ($bucket == 'handling_blocked') {
                $table->column(key: 'pick_progress', label: __('Picked · Ready · Waiting'), canBeHidden: false);
            }

            if ($bucket == 'handling' || $bucket == 'handling_blocked' || $bucket == 'picked' || $bucket == 'packing' || $bucket == 'packed' || $bucket == 'finalised') {
                $table->column(key: 'sort_picker', label: __('Picker'), canBeHidden: false, sortable: true, searchable: true);
            }

            if ($bucket == 'packing' || $bucket == 'packed' || $bucket == 'finalised') {
                $table->column(key: 'sort_packer', label: __('Packer'), canBeHidden: false, sortable: true, searchable: true);
            }

            if (in_array($bucket, ['all', 'dispatched_today', 'dispatched'])  && !$isReturn) {
                $table->column(key: 'delivery', label: __('Shipping'));
            }

            if ($bucket == 'dispatched') {
                $table->column(key: 'country', label: __('Country'));
                $table->column(key: 'weight_bracket', label: __('Weight Bracket'));
            }

            if ($bucket == 'unassigned' && $pickerEmployee) {
                $table->column(key: 'action', label: __('Action'), canBeHidden: false);
            }
        };
    }

    public function jsonResponse(LengthAwarePaginator $deliveryNotes): AnonymousResourceCollection
    {
        return DeliveryNotesResource::collection($deliveryNotes);
    }

}
