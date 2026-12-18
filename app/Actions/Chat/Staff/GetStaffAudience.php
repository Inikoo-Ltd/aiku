<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\DeliveryNote;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Inventory\PickingSession;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

class GetStaffAudience
{
    use AsAction;

    public const AUDIENCES = ['crm', 'warehouse'];

    public const ACTIVE_WITHIN_MINUTES = 15;

    public static function label(string $audience): string
    {
        return match ($audience) {
            'crm'       => __('CRM'),
            'warehouse' => __('Warehouse'),
        };
    }

    public static function isActive(int $userId): bool
    {
        $lastActive = Cache::get("staff-last-active:{$userId}");

        return $lastActive && $lastActive >= now()->subMinutes(self::ACTIVE_WITHIN_MINUTES)->timestamp;
    }

    /**
     * @return Collection<int, User>
     */
    public function handle(string $audience, DeliveryNote|Order|PickingSession|ReturnDeliveryNote $context): Collection
    {
        foreach ($this->shopScopes($context) as $shop) {
            $users = $this->pickFromLists(
                Arr::get($shop->settings ?? [], "staff_chat.{$audience}_user_ids", []),
                Arr::get($shop->settings ?? [], "staff_chat.{$audience}_backup_user_ids", []),
            );
            if ($users->isNotEmpty()) {
                return $users;
            }
        }

        if ($audience === 'warehouse') {
            $organisation = Organisation::find($context->organisation_id);
            $users        = $this->pickFromLists(
                Arr::get($organisation?->settings ?? [], "staff_chat.{$audience}_user_ids", []),
                Arr::get($organisation?->settings ?? [], "staff_chat.{$audience}_backup_user_ids", []),
            );
            if ($users->isNotEmpty()) {
                return $users;
            }
        }

        if ($context instanceof PickingSession) {
            return $this->handlePickingSession($audience, $context);
        }

        [$scope, $roles] = match ($audience) {
            'crm'       => [Shop::find($context->shop_id), [RolesEnum::CUSTOMER_SERVICE_CLERK, RolesEnum::CUSTOMER_SERVICE_CALLER, RolesEnum::CUSTOMER_SERVICE_SUPERVISOR]],
            'warehouse' => [
                $context instanceof Order ? Warehouse::where('organisation_id', $context->organisation_id)->first() : Warehouse::find($context->warehouse_id),
                [RolesEnum::DISPATCH_CLERK, RolesEnum::DISPATCH_SUPERVISOR, RolesEnum::STOCK_CONTROLLER],
            ],
        };

        if (!$scope) {
            return new Collection();
        }

        $roleNames = array_map(fn (RolesEnum $role) => RolesEnum::getRoleName($role->value, $scope), $roles);

        return User::where('status', true)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $roleNames))
            ->get();
    }

    /**
     * Whether this person answers the audience's questions about this record (INI-635): on its lists, active or not, or
     * holding its roles. They are not offered to ask themselves.
     */
    public static function answersFor(User $user, string $audience, DeliveryNote|Order|PickingSession|ReturnDeliveryNote $context): bool
    {
        $self   = new self();
        $scopes = $self->shopScopes($context);
        if ($audience === 'warehouse' && ($organisation = Organisation::find($context->organisation_id))) {
            $scopes[] = $organisation;
        }
        foreach ($scopes as $scope) {
            $listed = [...Arr::get($scope->settings ?? [], "staff_chat.{$audience}_user_ids", []), ...Arr::get($scope->settings ?? [], "staff_chat.{$audience}_backup_user_ids", [])];
            if (in_array($user->id, array_map('intval', $listed), true)) {
                return true;
            }
        }

        $roles = $audience === 'crm'
            ? [RolesEnum::CUSTOMER_SERVICE_CLERK, RolesEnum::CUSTOMER_SERVICE_CALLER, RolesEnum::CUSTOMER_SERVICE_SUPERVISOR]
            : [RolesEnum::DISPATCH_CLERK, RolesEnum::DISPATCH_SUPERVISOR, RolesEnum::STOCK_CONTROLLER];
        $roleScopes = $audience === 'crm'
            ? $self->shopScopes($context)
            : array_filter([$context instanceof Order ? Warehouse::where('organisation_id', $context->organisation_id)->first() : Warehouse::find($context->warehouse_id)]);
        $roleNames = collect($roleScopes)->flatMap(fn ($scope) => array_map(fn (RolesEnum $role) => RolesEnum::getRoleName($role->value, $scope), $roles))->all();

        return $roleNames !== [] && $user->roles()->whereIn('name', $roleNames)->exists();
    }

    /**
     * Someone who answers both sides (a customer service clerk who also works in the warehouse, HELP-5238) asks either
     * side, unless they would be asking only themselves.
     *
     * @param  list<array{key: string, label: string}>  $audiences
     * @return list<array{key: string, label: string}>
     */
    public static function offeredTo(User $user, array $audiences, DeliveryNote|Order|PickingSession|ReturnDeliveryNote $context): array
    {
        $answers = collect(self::AUDIENCES)->mapWithKeys(fn (string $audience) => [$audience => self::answersFor($user, $audience, $context)]);

        return array_values(array_filter($audiences, function (array $audience) use ($user, $context, $answers) {
            if (!$answers[$audience['key']]) {
                return true;
            }

            if ($answers->except($audience['key'])->contains(false)) {
                return false;
            }

            return self::run($audience['key'], $context)->pluck('id')->all() !== [$user->id];
        }));
    }

    /**
     * The V·Ops chats already started about this record, finished ones too (INI-635), so the button can say there was one.
     * Audience keys and ulids only, never words.
     *
     * @return list<array{audience: string, ulid: string}>
     */
    public static function existingChats(DeliveryNote|Order|PickingSession|ReturnDeliveryNote $context): array
    {
        $prefix = 'ctx:'.class_basename($context).':'.$context->id.':';

        return \App\Models\Chat\StaffConversation::where('context_type', class_basename($context))->where('context_id', $context->id)->whereNotNull('dm_key')->orderBy('id')->get(['ulid', 'dm_key'])
            ->filter(fn ($conversation) => str_starts_with($conversation->dm_key, $prefix))
            ->map(fn ($conversation) => ['audience' => substr($conversation->dm_key, strlen($prefix)), 'ulid' => $conversation->ulid])
            ->values()->all();
    }

    /**
     * @return array<int, Shop>
     */
    private function shopScopes(DeliveryNote|Order|PickingSession|ReturnDeliveryNote $context): array
    {
        if ($context instanceof PickingSession) {
            return Shop::whereIn('id', $context->deliveryNotes()->pluck('shop_id')->unique())->get()->all();
        }

        $shop = Shop::find($context->shop_id);

        return $shop ? [$shop] : [];
    }

    private function pickFromLists(array $primaryIds, array $backupIds): Collection
    {
        if (!empty($primaryIds)) {
            $activePrimary = User::whereIn('id', $primaryIds)->where('status', true)->get()->filter(fn (User $user) => self::isActive($user->id));
            if ($activePrimary->isNotEmpty()) {
                return $activePrimary->values();
            }
        }

        if (!empty($backupIds)) {
            $activeBackup = User::whereIn('id', $backupIds)->where('status', true)->get()->filter(fn (User $user) => self::isActive($user->id));
            if ($activeBackup->isNotEmpty()) {
                return $activeBackup->values();
            }
        }

        $allIds = array_unique(array_merge($primaryIds, $backupIds));
        if (empty($allIds)) {
            return new Collection();
        }

        return User::whereIn('id', $allIds)->where('status', true)->get();
    }

    private function handlePickingSession(string $audience, PickingSession $context): Collection
    {
        if ($audience === 'warehouse') {
            $warehouse = Warehouse::find($context->warehouse_id);
            if (!$warehouse) {
                return new Collection();
            }
            $roleNames = array_map(
                fn (RolesEnum $role) => RolesEnum::getRoleName($role->value, $warehouse),
                [RolesEnum::DISPATCH_CLERK, RolesEnum::DISPATCH_SUPERVISOR, RolesEnum::STOCK_CONTROLLER]
            );

            return User::where('status', true)
                ->whereHas('roles', fn ($query) => $query->whereIn('name', $roleNames))
                ->get();
        }

        $shops = Shop::whereIn('id', $context->deliveryNotes()->pluck('shop_id')->unique())->get();
        if ($shops->isEmpty()) {
            return new Collection();
        }

        $roleNames = [];
        foreach ($shops as $shop) {
            foreach ([RolesEnum::CUSTOMER_SERVICE_CLERK, RolesEnum::CUSTOMER_SERVICE_CALLER, RolesEnum::CUSTOMER_SERVICE_SUPERVISOR] as $role) {
                $roleNames[] = RolesEnum::getRoleName($role->value, $shop);
            }
        }

        return User::where('status', true)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $roleNames))
            ->get();
    }
}
