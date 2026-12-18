<?php

/*
 * Author Louis Perez
 * Created on 17-12-2026-10h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\Goods\ProductDevelopment\NotifyProductDevelopmentUsers;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentComponentStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Enums\UI\Goods\ProductDevelopmentTabsEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Hands the buyer's list over to purchasing: once the last component is approved for purchasing, the development's
 * Purchasing members are told it is ready, with a link to it. Called on the approval that completes the list, so a
 * component taken back and approved again hands it over again.
 */
class NotifyProductDevelopmentBuyersListReady
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    public function handle(ProductDevelopment $productDevelopment, User $approvedBy): bool
    {
        $components = $productDevelopment->components()->get(['id', 'trade_unit_id', 'status']);
        if ($components->isEmpty() || $components->contains(fn ($component) => $component->status !== ProductDevelopmentComponentStatusEnum::APPROVED)) {
            return false;
        }

        $notifier   = NotifyProductDevelopmentUsers::make();
        $purchasing = $notifier->usersWithRole($productDevelopment, ProductDevelopmentMemberRoleEnum::PURCHASING)
            ->filter(fn (User $user) => $this->canViewProductDevelopment($user, $productDevelopment));
        if ($purchasing->isEmpty()) {
            return false;
        }

        $count = $components->pluck('trade_unit_id')->unique()->count();
        $notifier->handle(
            $productDevelopment,
            $purchasing,
            UserNotificationEnum::PRODUCT_DEVELOPMENT_BUYERS_LIST,
            __("Buyer's list ready: :code", ['code' => $productDevelopment->code]),
            trans_choice(
                ':count component of :name is approved for purchasing. Check stock and purchase orders, and order what is still outstanding.|All :count components of :name are approved for purchasing. Check stock and purchase orders, and order what is still outstanding.',
                $count,
                ['count' => $count, 'name' => $productDevelopment->name]
            ),
            ProductDevelopmentTabsEnum::BUYERS_LIST->value,
            except: $approvedBy,
        );

        return true;
    }
}
