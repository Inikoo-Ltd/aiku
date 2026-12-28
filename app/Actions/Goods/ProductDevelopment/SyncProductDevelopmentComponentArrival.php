<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Enums\UI\Goods\ProductDevelopmentTabsEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Follows the "all components in" date of an in-house development (HELP-5355). The timeline works the date out
 * whenever it is shown; this compares it with what was last seen (data.components_arrival) and tells people once:
 * the members when the date moves, production ahead of it, buyer, purchasing and production when it passes with
 * components still missing, and everyone when the last one is in and Release to production starts.
 * ponytail: run every hour rather than hooked to every purchase order and goods-in writer, so a moved date can
 * take up to an hour to be notified; hook the writers if that is too slow.
 */
class SyncProductDevelopmentComponentArrival
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    public string $commandSignature = 'product-developments:components';

    public function handle(ProductDevelopment $productDevelopment): void
    {
        if ($productDevelopment->kind !== ProductDevelopmentKindEnum::RECIPE || $productDevelopment->status !== ProductDevelopmentStatusEnum::ACTIVE) {
            return;
        }

        self::ensureReleaseStage($productDevelopment);

        $arrival = ProductDevelopmentComponentArrival::of($productDevelopment);
        $seen    = $productDevelopment->data['components_arrival'] ?? [];
        $today   = Carbon::today();

        if ($arrival['date'] && ($seen['date'] ?? null) && $seen['date'] !== $arrival['date']) {
            $this->notify($productDevelopment, $this->members($productDevelopment), __('Components date moved: :code', ['code' => $productDevelopment->code]), __('All components of :name are now expected on :new instead of :old, set by :item.', [
                'name' => $productDevelopment->name,
                'new'  => $this->day($arrival['date']),
                'old'  => $this->day($seen['date']),
                'item' => $this->setBy($arrival['set_by']),
            ]));
        }

        $warningDays = self::warningDays($productDevelopment->group);
        if ($arrival['date'] && !$arrival['is_late'] && ($seen['warned_for'] ?? null) !== $arrival['date']
            && Carbon::parse($arrival['date'])->lte($today->copy()->addDays($warningDays))) {
            $this->notify($productDevelopment, $this->withRoles($productDevelopment, [ProductDevelopmentMemberRoleEnum::PRODUCTION]), __('Components due soon: :code', ['code' => $productDevelopment->code]), __('All components of :name are expected on :date: plan the first production run.', [
                'name' => $productDevelopment->name,
                'date' => $this->day($arrival['date']),
            ]));
            $seen['warned_for'] = $arrival['date'];
        }

        if ($arrival['is_late'] && ($seen['late_for'] ?? null) !== $arrival['date']) {
            $this->notify($productDevelopment, $this->withRoles($productDevelopment, [ProductDevelopmentMemberRoleEnum::BUYER, ProductDevelopmentMemberRoleEnum::PURCHASING, ProductDevelopmentMemberRoleEnum::PRODUCTION]), __('Components late: :code', ['code' => $productDevelopment->code]), __('All components of :name were expected on :date and not all have arrived. Latest: :item.', [
                'name' => $productDevelopment->name,
                'date' => $this->day($arrival['date']),
                'item' => $this->setBy($arrival['set_by']),
            ]));
            $seen['late_for'] = $arrival['date'];
        }

        if ($arrival['all_in']) {
            $this->startRelease($productDevelopment);
        }

        if (ProductDevelopmentReleaseChecklist::isStarted($productDevelopment)) {
            CreateProductDevelopmentTask::make()->handle($productDevelopment, CreateProductDevelopmentTask::PLAN_PRODUCTION);
        }

        $seen['date'] = $arrival['date'] ?? ($seen['date'] ?? null);
        $fresh        = $productDevelopment->fresh();
        if (($fresh->data['components_arrival'] ?? null) !== $seen) {
            $fresh->updateQuietly(['data' => [...($fresh->data ?? []), 'components_arrival' => $seen]]);
        }
    }

    /**
     * Release to production starts when the development has reached it and every component is in: production is
     * given the task to plan the first run, and every member is told.
     */
    private function startRelease(ProductDevelopment $productDevelopment): void
    {
        $started = $productDevelopment->stages()
            ->where('stage', ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION->value)
            ->where('position', $productDevelopment->current_position)
            ->where('state', ProductDevelopmentStageStateEnum::PENDING->value)
            ->update([
                'state'      => ProductDevelopmentStageStateEnum::IN_PROGRESS->value,
                'started_at' => now(),
                'due_at'     => Carbon::today()->addDays(ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION->defaultDurationDays())->toDateString(),
            ]);
        if (!$started) {
            return;
        }

        $this->notify($productDevelopment, $this->members($productDevelopment), __('All components in: :code', ['code' => $productDevelopment->code]), __('Every component of :name has arrived: production can start.', ['name' => $productDevelopment->name]));
    }

    public static function warningDays(Group $group): int
    {
        return (int) (Arr::get($group->settings, 'product_development.components_warning_days') ?: config('product_development.components_warning_days'));
    }

    public static function ensureReleaseStage(ProductDevelopment $productDevelopment): void
    {
        $release = ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION;
        if ($productDevelopment->stages()->where('stage', $release->value)->exists()) {
            return;
        }

        $previousDue = $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::ARTWORK_TO_SUPPLIER->value)->value('due_at');

        $productDevelopment->stages()->create([
            'position'     => $release->position(),
            'sub_position' => $release->subPosition(),
            'stage'        => $release,
            'role'         => $release->roleFor(ProductDevelopmentKindEnum::RECIPE),
            'state'        => ProductDevelopmentStageStateEnum::PENDING,
            'due_at'       => $previousDue ? Carbon::parse($previousDue)->addDays($release->defaultDurationDays()) : null,
        ]);
        $productDevelopment->unsetRelation('stages');
    }

    /**
     * @return Collection<int, User>
     */
    private function members(ProductDevelopment $productDevelopment): Collection
    {
        return $productDevelopment->members()->with('user')->get()->pluck('user');
    }

    /**
     * @param array<int, ProductDevelopmentMemberRoleEnum> $roles
     *
     * @return Collection<int, User>
     */
    private function withRoles(ProductDevelopment $productDevelopment, array $roles): Collection
    {
        $notifier = NotifyProductDevelopmentUsers::make();

        return collect($roles)->flatMap(fn (ProductDevelopmentMemberRoleEnum $role) => $notifier->usersWithRole($productDevelopment, $role));
    }

    /**
     * @param Collection<int, User|null> $users
     */
    private function notify(ProductDevelopment $productDevelopment, Collection $users, string $title, string $body): void
    {
        NotifyProductDevelopmentUsers::run(
            $productDevelopment,
            $users->filter(fn (?User $user) => $user?->status && $this->canViewProductDevelopment($user, $productDevelopment)),
            UserNotificationEnum::PRODUCT_DEVELOPMENT_COMPONENTS,
            $title,
            $body,
            ProductDevelopmentTabsEnum::BUYERS_LIST->value,
        );
    }

    private function day(string $date): string
    {
        return Carbon::parse($date)->isoFormat('D MMM YYYY');
    }

    /**
     * @param array{code: string, name: string|null, supplier: string|null}|null $setBy
     */
    private function setBy(?array $setBy): string
    {
        if (!$setBy) {
            return '';
        }

        return $setBy['supplier'] ? __(':item, from :supplier', ['item' => $setBy['name'] ?: $setBy['code'], 'supplier' => $setBy['supplier']]) : ($setBy['name'] ?: $setBy['code']);
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        ProductDevelopment::query()
            ->where('kind', ProductDevelopmentKindEnum::RECIPE->value)
            ->where('status', ProductDevelopmentStatusEnum::ACTIVE->value)
            ->each(fn (ProductDevelopment $productDevelopment) => $this->handle($productDevelopment));

        return 0;
    }
}
