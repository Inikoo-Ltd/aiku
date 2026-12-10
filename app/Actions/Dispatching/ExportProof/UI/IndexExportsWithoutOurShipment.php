<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\ExportProof\UI;

use App\Actions\Accounting\UI\ShowAccountingDashboard;
use App\Actions\Dispatching\ExportProof\AttachOrderExportProof;
use App\Actions\OrgAction;
use App\Actions\Ordering\UI\ShowOrderingDashboard;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Shop;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Zero-rated exports the customer's own courier took (Order::scopeExportedWithoutOurShipment), with their proof of export (INI-726)
 */
class IndexExportsWithoutOurShipment extends OrgAction
{
    private const string HAS_PROOF_SQL = "exists (select 1 from model_has_attachments where model_has_attachments.model_type = 'Order' and model_has_attachments.model_id = orders.id and model_has_attachments.scope = '".Order::EXPORT_PROOF_ATTACHMENT_SCOPE."')";

    public const string ACCOUNTING_ROUTE = 'grp.org.accounting.export_proof.index';

    public const string SHOP_ROUTE = 'grp.org.shops.show.ordering.export_proof.index';

    public function authorize(ActionRequest $request): bool
    {
        if (isset($this->shop)) {
            return $request->user()->authTo(["orders.{$this->shop->id}.view", "accounting.{$this->organisation->id}.view"]);
        }

        return $request->user()->authTo("accounting.{$this->organisation->id}.view");
    }

    /**
     * HMRC's proof of export applies to UK organisations only
     */
    public static function appliesTo(Organisation $organisation): bool
    {
        return $organisation->country?->code === 'GB';
    }

    public static function canView(User $user, Order $order): bool
    {
        return $user->authTo(["accounting.$order->organisation_id.view", "orders.$order->shop_id.view"]);
    }

    /**
     * Accounts people land on the whole organisation's list in Accounting, everyone else on the list of the order's shop
     */
    public static function urlFor(User $user, Order $order): string
    {
        if ($user->authTo("accounting.$order->organisation_id.view")) {
            return route(self::ACCOUNTING_ROUTE, [$order->organisation->slug]);
        }

        return route(self::SHOP_ROUTE, [$order->organisation->slug, $order->shop->slug]);
    }

    public function handle(Organisation $organisation): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('orders.reference', $value)
                    ->orWhereStartWith('customers.name', $value);
            });
        });

        return QueryBuilder::for(Order::class)
            ->exportedWithoutOurShipment()
            ->where('orders.organisation_id', $organisation->id)
            ->when(isset($this->shop), fn ($query) => $query->where('orders.shop_id', $this->shop->id))
            ->leftJoin('customers', 'customers.id', 'orders.customer_id')
            ->leftJoin('shops', 'shops.id', 'orders.shop_id')
            ->leftJoin('addresses', 'addresses.id', 'orders.delivery_address_id')
            ->leftJoin('currencies', 'currencies.id', 'orders.currency_id')
            ->select([
                'orders.id',
                'orders.slug',
                'orders.reference',
                'orders.shop_id',
                'orders.organisation_id',
                'orders.dispatched_at',
                'orders.total_amount',
                'shops.slug as shop_slug',
                'customers.name as customer_name',
                'addresses.country_code',
                'currencies.code as currency_code',
                DB::raw(self::HAS_PROOF_SQL.' as has_proof'),
            ])
            ->defaultSorts(['has_proof', '-dispatched_at'])
            ->allowedFilters([$globalSearch])
            ->allowedSorts(['reference', 'customer_name', 'country_code', 'total_amount', 'dispatched_at', 'has_proof'])
            ->withPaginator(null, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(int $count): Closure
    {
        return function (InertiaTable $table) use ($count) {
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('Export'), __('Exports')])
                ->withEmptyState([
                    'title' => __('Every zero-rated export left with our own shipment'),
                    'count' => $count,
                ])
                ->column(key: 'reference', label: __('Order'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'dispatched_at', label: __('Dispatched'), canBeHidden: false, sortable: true)
                ->column(key: 'customer_name', label: __('Customer'), canBeHidden: false, sortable: true)
                ->column(key: 'country_code', label: __('Country'), canBeHidden: false, sortable: true)
                ->column(key: 'total_amount', label: __('Total'), canBeHidden: false, sortable: true, align: 'right')
                ->column(key: 'has_proof', label: __('Proof of export'), canBeHidden: false, sortable: true)
                ->column(key: 'due_by', label: __('Proof due by'), canBeHidden: false)
                ->defaultSort('has_proof');
        };
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($organisation);
    }

    public function inOrganisation(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation);
    }

    public function htmlResponse(LengthAwarePaginator $orders, ActionRequest $request): Response
    {
        $proofs = DB::table('model_has_attachments')
            ->join('media', 'media.id', 'model_has_attachments.media_id')
            ->where('model_has_attachments.model_type', 'Order')
            ->whereIn('model_has_attachments.model_id', $orders->getCollection()->pluck('id'))
            ->where('model_has_attachments.scope', Order::EXPORT_PROOF_ATTACHMENT_SCOPE)
            ->select(['model_has_attachments.model_id', 'model_has_attachments.caption', 'media.ulid', 'media.file_name'])
            ->get()
            ->groupBy('model_id');

        $user = $request->user();
        $orders->getCollection()->transform(function (Order $order) use ($proofs, $user) {
            $order->proofs     = ($proofs[$order->id] ?? collect())->map(fn ($proof) => [
                'ulid'    => $proof->ulid,
                'caption' => $proof->caption ?: $proof->file_name,
            ])->values();
            $order->due_by     = $order->dispatched_at?->copy()->addMonths(3)->toDateString();
            $order->can_attach = AttachOrderExportProof::canAttach($user, $order);

            return $order;
        });

        return Inertia::render(
            'Org/Dispatching/ExportsWithoutOurShipment',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),
                'title'       => __('Exports without proof'),
                'pageHead'    => [
                    'title' => __('Exports without proof'),
                    'model' => isset($this->shop) ? __('Orders') : __('Accounting'),
                    'icon'  => [
                        'icon'  => ['fal', 'fa-passport'],
                        'title' => __('Exports without proof'),
                    ],
                ],
                'intro'       => __('These zero-rated orders left the UK without a shipment of ours. HMRC accepts the 0% only with a proof of export (customs export declaration with its MRN, a CMR or an air waybill) obtained within 3 months of the sale.'),
                'data'        => $orders,
            ]
        )->table($this->tableStructure($orders->total()));
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            isset($this->shop)
                ? ShowOrderingDashboard::make()->getBreadcrumbs($routeParameters)
                : ShowAccountingDashboard::make()->getBreadcrumbs('grp.org.accounting.dashboard', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => $routeName,
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Exports without proof'),
                        'icon'  => 'fal fa-passport',
                    ],
                ],
            ]
        );
    }
}
