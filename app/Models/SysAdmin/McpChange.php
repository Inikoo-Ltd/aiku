<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\SysAdmin;

use App\Models\Web\Webpage;
use App\Models\Comms\Mailshot;
use App\Actions\Production\WorkArea\WithWorkAreaAuthorisation;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\OrgPartner;
use App\Models\Production\Production;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

/**
 * Every change an AI assistant makes through the MCP, with the state before and after, so it
 * can be reverted by RevertMcpChange.
 *
 * @property int $id
 * @property int $group_id
 * @property int $user_id
 * @property McpChangeTypeEnum $type
 * @property string $tool
 * @property string $label
 * @property string|null $request_text
 * @property array<array-key, mixed> $before
 * @property array<array-key, mixed> $after
 * @property array<array-key, mixed> $data
 * @property \Illuminate\Support\Carbon|null $reverted_at
 * @property int|null $reverted_by_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\SysAdmin\User|null $user
 * @property-read \App\Models\SysAdmin\User|null $revertedBy
 * @method static \Illuminate\Database\Eloquent\Builder<static>|McpChange newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|McpChange newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|McpChange query()
 * @mixin \Eloquent
 */
class McpChange extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'data' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'type'        => McpChangeTypeEnum::class,
            'before'      => 'array',
            'after'       => 'array',
            'data'        => 'array',
            'reverted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by_id');
    }

    /**
     * The emails a mailshot_schedule change put on the schedule, with their time. Undoing only takes emails off it. A
     * change that also moved or cancelled one cannot be undone: nobody would see what goes out, to whom and when.
     *
     * @return array<int, string>
     */
    public function newlyScheduledMailshots(): array
    {
        $scheduledBefore = fn (int $id): ?string => $this->before['mailshots'][$id]['scheduled_at'] ?? null;
        $changed         = collect($this->after['mailshots'] ?? [])->filter(fn (array $mailshot, int $id) => $mailshot['scheduled_at'] !== $scheduledBefore($id));

        return $changed->contains(fn (array $mailshot, int $id) => $scheduledBefore($id) !== null) ? [] : $changed->map(fn (array $mailshot) => $mailshot['scheduled_at'])->all();
    }

    public function canBeRevertedBy(User $user): bool
    {
        if ($this->reverted_at || !$this->type->canBeReverted()) {
            return false;
        }

        if ($this->type === McpChangeTypeEnum::MAILSHOT_SCHEDULE && !$this->newlyScheduledMailshots()) {
            return false;
        }

        setPermissionsTeamId($user->group_id);

        if ($user->authTo('sysadmin.edit')) {
            return true;
        }

        if (!$user->{$this->type->userSwitch()}) {
            return false;
        }

        if (in_array($this->type, [McpChangeTypeEnum::MASTER_PRICES, McpChangeTypeEnum::MASTER_PRE_ORDER, McpChangeTypeEnum::STARTER_PACK, McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES])) {
            return $user->authTo('masters.edit');
        }

        if ($this->type === McpChangeTypeEnum::OFFERS) {
            $shopIds = data_get($this->data, 'target.shop_ids', []);

            return $shopIds && collect($shopIds)->every(fn (int $shopId) => $user->authTo(["discounts.$shopId.edit", "supervisor-discounts.$shopId"]));
        }

        if ($this->type === McpChangeTypeEnum::WEBPAGE_CONTENT) {
            $shop = Webpage::find(data_get($this->data, 'target.webpage_id'))?->shop;

            return $shop && $user->authTo(array_filter([
                'group-webmaster.view',
                "supervisor-web.$shop->id",
                "web.$shop->id.edit",
                $shop->fulfilment ? "supervisor-fulfilment-shop.{$shop->fulfilment->id}" : null,
                $shop->fulfilment ? "fulfilment-shop.{$shop->fulfilment->id}.edit" : null,
            ]));
        }

        if ($this->type === McpChangeTypeEnum::MAILSHOT_SCHEDULE) {
            $shopIds = data_get($this->data, 'target.shop_ids', []);

            return $shopIds && collect($shopIds)->every(fn (int $shopId) => $user->authTo(["marketing.$shopId.edit", "supervisor-marketing.$shopId"]));
        }

        if ($this->type === McpChangeTypeEnum::MAILSHOT_CONTENT) {
            $shopId = Mailshot::find(data_get($this->data, 'target.mailshot_id'))?->shop_id;

            return $shopId && $user->authTo(["marketing.$shopId.edit", "supervisor-marketing.$shopId"]);
        }

        if ($this->type === McpChangeTypeEnum::STOCK_DELIVERY_COSTS) {
            $organisationId = data_get($this->data, 'organisation_id');
            $stockDelivery  = StockDelivery::find(data_get($this->data, 'target.stock_delivery_id'));

            if ($organisationId && Arr::has($stockDelivery?->data ?? [], 'costing_reopened')) {
                return $stockDelivery->canUpdateCosting($user);
            }

            return $organisationId && $user->authTo(["procurement.$organisationId.edit", "accounting.$organisationId.edit"]);
        }

        $productionId = data_get($this->data, 'target.production_id');
        if (in_array($this->type, [McpChangeTypeEnum::PRODUCTION_RECORD, McpChangeTypeEnum::PRODUCTION_RECIPE])) {
            $production = $productionId ? Production::find($productionId) : null;

            return $production && $production->canBeSetUpBy($user);
        }

        if ($this->type === McpChangeTypeEnum::PRODUCTION_SETUP) {
            $production = $productionId ? Production::find($productionId) : null;

            return $production && WithWorkAreaAuthorisation::canManageWorkAreas($user, $production);
        }

        if ($this->type === McpChangeTypeEnum::PARTNER_SHOPPING_LIST) {
            $organisationId = OrgPartner::find(data_get($this->data, 'target.org_partner_id'))?->organisation_id;

            return $organisationId && $user->authTo("procurement.$organisationId.edit");
        }

        if ($this->type === McpChangeTypeEnum::ORG_STOCK_AUTO_ORDERING) {
            $organisationId = data_get($this->data, 'target.organisation_id');

            return $organisationId && $user->authTo("procurement.$organisationId.edit");
        }

        if (in_array($this->type, [McpChangeTypeEnum::STOCK_LOCATIONS, McpChangeTypeEnum::ORG_STOCK_FLAGS])) {
            $organisation = Organisation::find(data_get($this->data, 'target.organisation_id'));

            return $organisation && $user->authTo(WarehousePermissionsEnum::getStockEditPermissionNames($organisation));
        }

        if ($this->type === McpChangeTypeEnum::TRADE_UNIT_PROPERTIES) {
            return $user->authTo('goods.edit');
        }

        if (in_array($this->type, [McpChangeTypeEnum::PRODUCT_PACKAGING, McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING, McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE])) {
            return $user->authTo(['goods.edit', 'compliance.edit']);
        }

        return true;
    }
}
