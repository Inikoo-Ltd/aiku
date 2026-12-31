<?php

/*
 * Author Louis Perez
 * Created on 17-11-2026-10h-05m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Fulfilment;

use App\Enums\Fulfilment\Pallet\PalletTypeEnum;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Inventory\Location;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Throwable;

trait WithMobileFulfilmentOutbound
{
    use WithMobileFulfilment;

    public const int MAX_ID = 2147483647;
    public const int MAX_PER_PAGE = 100;
    public const int DEFAULT_PER_PAGE = 25;
    public const int CARRIER_LOCK_SECONDS = 180;
    public const int CARRIER_LOCK_WAIT_SECONDS = 150;
    public const int REQUEST_WAIT_SECONDS = 10;

    protected function ensureCanViewFulfilment(User $user, Warehouse $warehouse): void
    {
        $this->ensureFulfilmentAccess($user, $warehouse, self::canViewFulfilment($user, $warehouse));
    }

    protected function underLock(string $model, int $id, Closure $callback, int $lockSeconds = 10, int $waitSeconds = 5): mixed
    {
        try {
            return Cache::lock("mobile-fulfilment:$model:$id", $lockSeconds)->block($waitSeconds, $callback);
        } catch (LockTimeoutException) {
            $this->refuseState(__('Someone else is changing this right now. Try again in a moment.'));
        }
    }

    /**
     * The id counts as used only once the work is done. While the first copy is busy the next one waits for it, and a copy
     * that was stopped halfway frees the id by itself.
     *
     * @throws Throwable
     */
    protected function oncePerRequest(User $user, ?string $clientRequestId, Closure $work, Closure $repeat): mixed
    {
        if ($clientRequestId === null) {
            return $work();
        }

        $cacheKey = 'mobile-fulfilment-request:'.$user->id.':'.strtolower($clientRequestId);

        try {
            return Cache::lock($cacheKey.':busy', self::CARRIER_LOCK_SECONDS)->block(self::REQUEST_WAIT_SECONDS, function () use ($cacheKey, $work, $repeat) {
                if (Cache::has($cacheKey)) {
                    return $repeat();
                }

                $answer = $work();
                Cache::put($cacheKey, true, now()->addDay());

                return $answer;
            });
        } catch (LockTimeoutException) {
            abort(503, __('This is still being saved. Try again in a moment.'));
        }
    }

    /**
     * @param array<int, string> $sorts
     * @return array<int, string>
     */
    protected function sortOptions(array $sorts): array
    {
        return collect($sorts)->flatMap(fn (string $sort) => [$sort, '-'.$sort])->all();
    }

    /**
     * @param array{per_page?: int|string|null} $filters
     */
    protected function perPage(array $filters): int
    {
        return min((int) ($filters['per_page'] ?? 0), self::MAX_PER_PAGE) ?: self::DEFAULT_PER_PAGE;
    }

    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
            'per_page'     => $paginator->perPage(),
            'total'        => $paginator->total(),
        ];
    }

    /**
     * @return array{id: int, name: string|null}|null
     */
    protected function userReference(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->contact_name ?: $user->username] : null;
    }

    /**
     * @return array{id: int, name: string|null}|null
     */
    protected function customerReference(?FulfilmentCustomer $fulfilmentCustomer): ?array
    {
        return $fulfilmentCustomer ? ['id' => $fulfilmentCustomer->id, 'name' => $fulfilmentCustomer->customer?->name] : null;
    }

    /**
     * @return array{id: int, code: string}|null
     */
    protected function locationReference(?Location $location): ?array
    {
        return $location ? ['id' => $location->id, 'code' => $location->code] : null;
    }

    protected function palletTypeLabel(PalletTypeEnum $type): string
    {
        return match ($type) {
            PalletTypeEnum::PALLET   => __('Pallet'),
            PalletTypeEnum::BOX      => __('Box'),
            PalletTypeEnum::OVERSIZE => __('Oversize'),
        };
    }
}
