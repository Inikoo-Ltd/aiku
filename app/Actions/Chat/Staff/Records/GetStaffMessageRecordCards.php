<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Records;

use App\Actions\Chat\Staff\OpenStaffContextConversation;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Helpers\Ticket;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Live cards for aiku links in Verba and Slack messages (INI-732). The reader's own screen sends the links it found
 * in text it already shows, so the server never reads a message body to build a card. Each link is matched to an
 * aiku page, the record is found from that page's last route parameter, and the card is returned only when the
 * reader may open that record on its own page: the check uses the record's own shop or organisation, never the
 * one written in the link, so an edited link cannot widen what a card shows. Anything the reader may not open,
 * or that does not exist, gets no card, so a card never tells that a record exists.
 */
class GetStaffMessageRecordCards
{
    use AsAction;

    public const int MAX_URLS = 20;

    /**
     * Last route parameter of an aiku show page => record kind.
     */
    private const array KINDS = [
        'order'         => Order::class,
        'customer'      => Customer::class,
        'product'       => Product::class,
        'orgStock'      => OrgStock::class,
        'purchaseOrder' => PurchaseOrder::class,
        'staffTask'     => StaffTask::class,
        'ticket'        => Ticket::class,
    ];

    /** @var array<int, list<int>> */
    private array $warehouseIds = [];

    /**
     * @param  iterable<string>  $urls
     * @return array<string, array<string, mixed>>
     */
    public function handle(User $viewer, iterable $urls): array
    {
        $wanted = [];
        foreach (collect($urls)->unique()->take(self::MAX_URLS) as $url) {
            if ($target = $this->target((string) $url)) {
                $wanted[$target[0]][$target[1]][] = $url;
            }
        }

        $cards = [];
        foreach ($wanted as $class => $keys) {
            foreach ($this->records($class, array_keys($keys)) as $key => $record) {
                if (!$this->mayOpen($viewer, $record)) {
                    continue;
                }
                $card = $this->card($record) + ['actions' => $this->actions($viewer, $record)];
                foreach ($keys[$key] as $url) {
                    $cards[$url] = $card + ['url' => $url];
                }
            }
        }

        return $cards;
    }

    /**
     * @return array{0: class-string, 1: string}|null
     */
    private function target(string $url): ?array
    {
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || !$this->isAikuHost($parts['host'] ?? '')) {
            return null;
        }

        try {
            /** @var Route $route */
            $route = app('router')->getRoutes()->match(Request::create($url));
        } catch (Throwable) {
            return null;
        }

        $name = (string) $route->getName();
        if (!str_starts_with($name, 'grp.') || str_starts_with($name, 'grp.api.') || !str_ends_with($name, '.show') || !in_array('GET', $route->methods(), true)) {
            return null;
        }

        $parameters = $route->parameters();
        $last       = array_key_last($parameters);
        if ($last === null || !isset(self::KINDS[$last]) || !is_string($parameters[$last]) || $parameters[$last] === '') {
            return null;
        }

        return [self::KINDS[$last], $parameters[$last]];
    }

    private function isAikuHost(string $host): bool
    {
        $host = strtolower($host);

        return $host !== '' && in_array($host, array_filter([
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            strtolower(request()->getHost()),
        ]), true);
    }

    /**
     * @param  class-string  $class
     * @param  list<string>  $keys
     * @return Collection<string, mixed>
     */
    private function records(string $class, array $keys): Collection
    {
        /** @var \Illuminate\Database\Eloquent\Model $model */
        $model  = new $class();
        $column = $model->getRouteKeyName();

        $with = match ($class) {
            Order::class         => ['currency', 'shop'],
            Customer::class      => ['shop'],
            Product::class       => ['currency', 'shop'],
            PurchaseOrder::class => ['currency'],
            StaffTask::class, Ticket::class => ['assignee'],
            default              => [],
        };

        return $class::query()->with($with)->whereIn($column, $keys)->get()->keyBy($column);
    }

    private function mayOpen(User $viewer, mixed $record): bool
    {
        return match (true) {
            $record instanceof Order         => $viewer->authTo(["orders.$record->shop_id.view", "accounting.$record->organisation_id.view"]),
            $record instanceof Customer      => $record->shop_id && $viewer->authTo(["crm.$record->shop_id.view", "accounting.$record->organisation_id.view"]),
            $record instanceof Product       => $viewer->authTo(["products.$record->shop_id.view", "web.$record->shop_id.view", 'group-webmaster.view', "accounting.$record->organisation_id.view"]),
            $record instanceof OrgStock      => $viewer->authTo($this->stockViewPermissions($record->organisation_id)),
            $record instanceof PurchaseOrder => $viewer->authTo("procurement.$record->organisation_id.view"),
            $record instanceof Ticket, $record instanceof StaffTask => $record->isVisibleTo($viewer),
            default                          => false,
        };
    }

    /**
     * Buttons the reader may press on the card (INI-732 phase 2). Each one calls the record's existing endpoint,
     * which checks again on the server, so this list only decides what is shown.
     *
     * @return list<array<string, mixed>>
     */
    private function actions(User $viewer, mixed $record): array
    {
        return match (true) {
            $record instanceof Order => OpenStaffContextConversation::make()->contextCanBeViewedBy($record, $viewer)
                ? [['key' => 'ask', 'audience' => 'warehouse', 'context_type' => 'Order', 'context_id' => $record->id], ['key' => 'ask', 'audience' => 'crm', 'context_type' => 'Order', 'context_id' => $record->id]]
                : [],
            $record instanceof StaffTask => $record->canBeClaimedBy($viewer) ? [['key' => 'claim', 'reference' => $record->reference]] : [],
            $record instanceof Ticket => Ticket::canBeAssignedBy($viewer) && $record->status->isOpen() && $record->assignee_id !== $viewer->id
                ? [['key' => 'assign_me', 'ticket_id' => $record->id, 'user_id' => $viewer->id]]
                : [],
            default => [],
        };
    }

    /**
     * The same list ShowOrgStock checks through WithInventoryAuthorisation.
     *
     * @return list<string>
     */
    private function stockViewPermissions(int $organisationId): array
    {
        $this->warehouseIds[$organisationId] ??= Warehouse::where('organisation_id', $organisationId)->pluck('id')->all();

        $permissions = ["inventory.$organisationId.view", "accounting.$organisationId.view"];
        foreach ($this->warehouseIds[$organisationId] as $warehouseId) {
            $permissions[] = "supervisor-stocks.$warehouseId.view";
            $permissions[] = "stocks.$warehouseId.view";
            $permissions[] = "fulfilment.$warehouseId.view";
        }

        return $permissions;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(mixed $record): array
    {
        return match (true) {
            $record instanceof Order => [
                'kind'     => 'order',
                'title'    => $record->reference,
                'subtitle' => $record->company_name ?: $record->contact_name,
                'context'  => $record->shop?->name,
                'status'   => OrderStateEnum::labels()[$record->state->value] ?? null,
                'amount'   => ['value' => (float) $record->total_amount, 'currency' => $record->currency?->code],
                'date'     => $record->date?->toIso8601String(),
            ],
            $record instanceof Customer => [
                'kind'     => 'customer',
                'title'    => $record->name ?: ($record->company_name ?: $record->contact_name),
                'subtitle' => $record->reference,
                'context'  => $record->shop?->name,
                'status'   => CustomerStateEnum::labels()[$record->state->value] ?? null,
            ],
            $record instanceof Product => [
                'kind'     => 'product',
                'title'    => $record->code,
                'subtitle' => $record->name,
                'context'  => $record->shop?->name,
                'status'   => ProductStateEnum::labels()[$record->state->value] ?? null,
                'amount'   => $record->price === null ? null : ['value' => (float) $record->price, 'currency' => $record->currency?->code],
                'figures'  => [['label' => __('Available'), 'value' => $record->available_quantity]],
            ],
            $record instanceof OrgStock => [
                'kind'     => 'org_stock',
                'title'    => $record->code,
                'subtitle' => $record->name,
                'status'   => OrgStockStateEnum::labels()[$record->state->value] ?? null,
                'figures'  => [
                    ['label' => __('In locations'), 'value' => $record->quantity_in_locations === null ? null : (float) $record->quantity_in_locations],
                    ['label' => __('Available'), 'value' => (float) $record->quantity_available],
                ],
            ],
            $record instanceof PurchaseOrder => [
                'kind'     => 'purchase_order',
                'title'    => $record->reference,
                'subtitle' => $record->parent_name,
                'status'   => PurchaseOrderStateEnum::labels()[$record->state->value] ?? null,
                'amount'   => $record->cost_total > 0 ? ['value' => (float) $record->cost_total, 'currency' => $record->currency?->code] : null,
                'date'     => $record->date?->toIso8601String(),
            ],
            $record instanceof Ticket => [
                'kind'     => 'ticket',
                'title'    => $record->reference,
                'subtitle' => $record->subject,
                'status'   => TicketStatusEnum::labels()[$record->status->value] ?? null,
                'context'  => $record->assignee?->contact_name,
            ],
            $record instanceof StaffTask => [
                'kind'     => 'task',
                'title'    => $record->reference,
                'subtitle' => $record->subject,
                'status'   => StaffTaskStatusEnum::labels()[$record->status->value] ?? null,
                'context'  => $record->assignee?->contact_name,
            ],
        };
    }

    public function asController(Request $request): array
    {
        $data = $request->validate(['urls' => ['required', 'array', 'max:'.self::MAX_URLS], 'urls.*' => ['string', 'max:2000']]);

        return ['cards' => (object) $this->handle($request->user(), $data['urls'])];
    }
}
