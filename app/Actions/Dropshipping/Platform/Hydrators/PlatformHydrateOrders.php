<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 01 Jun 2024 19:53:53 Central European Summer Time, Mijas Costa, Spain
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Platform\Hydrators;

use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Dropshipping\Platform;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class PlatformHydrateOrders implements ShouldBeUnique
{
    use AsAction;

    public string $jobQueue = 'hydrators-slave';

    public function getJobUniqueId(?int $platformId): string
    {
        if (!$platformId) {
            $platformId = 'empty';
        }

        return $platformId;
    }

    public function handle(?int $platformId): void
    {
        if (!$platformId) {
            return;
        }

        $platform = Platform::find($platformId);
        if (!$platform) {
            return;
        }

        $groups = DB::connection('aiku_no_sticky')->table('orders')
            ->selectRaw('state, handing_type, deleted_at is null as is_live, count(*) as total')
            ->where('platform_id', $platformId)
            ->groupByRaw('1, 2, 3')
            ->get();

        $liveGroups = $groups->where('is_live', true);

        $stats = [
            'number_orders' => (int) $groups->sum('total'),
        ];

        foreach (['state' => OrderStateEnum::class, 'handing_type' => OrderHandingTypeEnum::class] as $field => $enum) {
            foreach ($enum::cases() as $case) {
                $stats["number_orders_{$field}_".$case->snake()] = (int) $liveGroups->where($field, $case->value)->sum('total');
            }
        }

        $platform->stats()->update($stats);
    }
}
