<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Transaction\UI;

use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Catalogue\Product\Json\WithVariantColumns;
use App\Actions\OrgAction;
use App\Actions\Traits\WithMarginData;
use Illuminate\Support\Facades\DB;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Accounting\Invoice;
use App\Models\CRM\Customer;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\Shop;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Helpers\Media;
use App\Models\Web\Webpage;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;

class IndexTransactions extends OrgAction
{
    use WithMarginData;
    use WithVariantColumns;

    public function handle(Organisation|Shop|Customer|Order|Invoice|Asset $parent, $prefix = null, bool $withMargins = false, bool $withShelfQuantity = false): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('assets.code', $value)
                    ->orWhereStartWith('assets.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = QueryBuilder::for(Transaction::class);

        if (class_basename($parent) == 'Organisation') {
            $query->where('transactions.organisation_', $parent->id);
        } elseif (class_basename($parent) == 'Shop') {
            $query->where('transactions.shop_id', $parent->id);
        } elseif (class_basename($parent) == 'Customer') {
            $query->where('transactions.customer_id', $parent->id);
        } elseif (class_basename($parent) == 'Order') {
            $query->where('transactions.order_id', $parent->id);
        } elseif (class_basename($parent) == 'Invoice') {
            $query->where('transactions.invoice_id', $parent->id);
        } elseif (class_basename($parent) == 'Asset') {
            $query->where('transactions.asset_id', $parent->id);
        }

        $query->whereIn('transactions.model_type', ['Product', 'Service']);

        $query->leftJoin('assets', 'transactions.asset_id', '=', 'assets.id');
        $query->leftJoin('products', function ($join) {
            $join->on('assets.model_id', '=', 'products.id')
                ->where('assets.model_type', 'Product');
        });
        $query->leftJoin('orders', 'transactions.order_id', '=', 'orders.id');
        $query->leftJoin('currencies', 'orders.currency_id', '=', 'currencies.id');
        $query->leftJoin('upcoming_transactions', 'transactions.id', '=', 'upcoming_transactions.transaction_id');

        /*
         * The line was charged at the price held on its historic asset, which is a snapshot taken
         * when it was added. Reading the price off the product instead showed whatever it costs
         * today, so repackaging something into an outer made every earlier order look as though
         * it had been undercharged.
         */
        $query->leftJoin('historic_assets', 'transactions.historic_asset_id', '=', 'historic_assets.id');

        $transactions = $query->defaultSort('transactions.id')
            ->select([
                'transactions.id',
                'transactions.state',
                'transactions.status',
                'transactions.is_follow_on',
                'transactions.quantity_ordered',
                'transactions.quantity_bonus',
                'transactions.quantity_picked',
                'transactions.quantity_dispatched',
                'transactions.quantity_fail',
                'transactions.quantity_cancelled',
                'transactions.gross_amount',
                'transactions.label as transaction_label',
                'transactions.net_amount',
                'transactions.model_type as model_type',
                'transactions.created_at',
                'transactions.is_gift',
                'transactions.discretionary_offer',
                'transactions.discretionary_offer_label',
                'transactions.is_cut_view',
                'assets.code as asset_code',
                'assets.name as asset_name',
                'assets.type as asset_type',
                'products.id as product_id',
                DB::raw('COALESCE(historic_assets.price, products.price) as price'),
                DB::raw('COALESCE(historic_assets.units, products.units) as product_units'),

                /*
                 * The line keeps the quantity and price agreed against the pack size it was
                 * ordered at, so repacking the product afterwards leaves the warehouse shipping
                 * a different pack size for the same money. Nothing repricies it, it is flagged.
                 */
                DB::raw('CASE WHEN historic_assets.units IS NOT NULL AND historic_assets.units <> products.units THEN products.units END as units_changed_to'),
                'products.slug as product_slug',
                'products.unit as product_unit',
                $this->getVariantOptionLabelColumn(),
                'products.image_id as product_image_id',
                'products.available_quantity as available_quantity',
                'products.is_on_demand',
                'currencies.code as currency_code',
                'orders.id as order_id',
                'transactions.offers_data',
                'upcoming_transactions.public_notes as upcoming_transaction_public_notes',
                'upcoming_transactions.private_notes as upcoming_transaction_private_notes',
                'upcoming_transactions.type as upcoming_transaction_type',
                DB::raw("(
                    SELECT STRING_AGG(DISTINCT bc.code, ', ')
                    FROM delivery_note_items dni2
                    JOIN pickings p ON p.delivery_note_item_id = dni2.id
                    JOIN batch_codes bc ON bc.id = p.batch_code_id
                    WHERE dni2.transaction_id = transactions.id
                    AND p.batch_code_id IS NOT NULL
                ) as batch_codes"),
                DB::raw("(
                    SELECT jsonb_object_agg(trade_units.id, jsonb_build_object('number', trade_units.un_number, 'shipping_name', trade_units.proper_shipping_name))
                    FROM model_has_trade_units
                    JOIN trade_units ON trade_units.id = model_has_trade_units.trade_unit_id
                    WHERE model_has_trade_units.model_type = 'Product'
                    AND model_has_trade_units.model_id = products.id
                    AND trade_units.un_number IS NOT NULL
                    AND trade_units.un_number <> 'None'
                ) as un_numbers")
            ])
            ->when($withShelfQuantity, fn ($q) => $q->selectSub(ProductHydrateAvailableQuantity::shelfQuantityQuery(), 'shelf_quantity'))
            ->when($withMargins, fn ($q) => $q->addSelect([
                'transactions.org_net_amount',
                DB::raw($this->actualCostSql('transactions.id').' as margin_actual_cost'),
                DB::raw($this->estimatedCostSql('transactions.quantity_ordered', 'transactions.data').' as margin_estimated_cost'),
                'transactions.quantity_picked as margin_quantity_picked',
                'transactions.quantity_ordered as margin_quantity_ordered',
            ]))
            ->allowedSorts(['asset_code', 'asset_name', 'net_amount', 'quantity_ordered'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();

        $rows       = $transactions->getCollection();
        $images     = Media::whereIn('id', $rows->pluck('product_image_id')->filter()->unique())->get()->keyBy('id');
        $productIds = $rows->where('model_type', 'Product')->pluck('product_id')->filter()->unique();
        $webpages   = Webpage::where('model_type', 'Product')->whereIn('model_id', $productIds)->with('website')->get()->keyBy('model_id');
        foreach ($rows as $transaction) {
            $transaction->setRelation('productImage', $images->get($transaction->product_image_id));
            $transaction->setRelation('productWebpage', $transaction->model_type === 'Product' ? $webpages->get($transaction->product_id) : null);
        }

        return $transactions;
    }

    private function orderHasBatchCodes(Order $order): bool
    {
        return DB::table('pickings')
            ->join('delivery_note_items', 'delivery_note_items.id', '=', 'pickings.delivery_note_item_id')
            ->join('transactions', 'transactions.id', '=', 'delivery_note_items.transaction_id')
            ->where('transactions.order_id', $order->id)
            ->whereNotNull('pickings.batch_code_id')
            ->exists();
    }

    public function tableStructure(Organisation|Shop|Customer|Order|Invoice|Asset|CustomerClient $parent, $tableRows = null, $prefix = null, bool $withMargins = false, bool $canEdit = true): Closure
    {
        return function (InertiaTable $table) use ($parent, $prefix, $tableRows, $withMargins, $canEdit) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            $table->withFooterRows($tableRows);
            $table
                ->withEmptyState(
                    [
                        'title' => __("No transactions found"),
                    ]
                );

            $table->column(key: 'image', label: '', canBeHidden: false);
            $table->column(key: 'asset_code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'asset_name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true);
            $table->column(key: 'price', label: __('Price'), canBeHidden: false, sortable: true, searchable: true, type: 'currency');

            $table->column(key: 'quantity_ordered', label: __('Quantity'), canBeHidden: false, sortable: true, searchable: true, type: 'number');
            if ($parent instanceof Order && $this->orderHasBatchCodes($parent)) {
                $table->column(key: 'batch_codes', label: __('Batch Codes'), canBeHidden: false);
            }
            $table->column(key: 'net_amount', label: __('Net'), canBeHidden: false, sortable: true, searchable: true, type: 'currency');
            if ($withMargins) {
                $table->column(key: 'margin', label: __('Profit margin'), canBeHidden: false, align: 'right');
            }
            if (
                $canEdit
                && $parent instanceof Order
                && (
                    (!isset($parent->platform) || $parent->platform->type === PlatformTypeEnum::MANUAL)
                    && !in_array($parent->state, [OrderStateEnum::CANCELLED, OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED])
                )

            ) {
                $table->column(key: 'actions', label: __('Action'), canBeHidden: false, searchable: true);
            }
        };
    }


}
