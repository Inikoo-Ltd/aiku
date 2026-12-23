<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Costing;

use App\Actions\Goods\ProductDevelopment\NotifyProductDevelopmentUsers;
use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\Traits\AsUniqueUntilProcessingAction;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * Keeps the cost history of an in-house development and tells when its approved costing no longer holds (HELP-5382).
 * The cost itself is always worked out live; this compares it with the last one recorded, writes down what moved it
 * and who did it, and marks an approved costing out of date. It runs after everything done in the development
 * (RecordProductDevelopmentActivity::record), after a recipe change in Production, and hourly for costs that change
 * in Aiku by themselves. Those move by fractions of a penny every week with the exchange rates, so a cost change alone
 * counts only once it moves the SKU by a penny.
 */
class SyncProductDevelopmentCosting implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    public const float SMALLEST_COST_CHANGE = 0.01;

    public int $jobUniqueFor = 600;

    public function getJobUniqueId(ProductDevelopment $productDevelopment): string
    {
        return (string) $productDevelopment->id;
    }

    public static function isFor(ProductDevelopment $productDevelopment): bool
    {
        return $productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE
            && $productDevelopment->status !== ProductDevelopmentStatusEnum::CANCELLED;
    }

    public static function dispatchForArtefact(int $artefactId): void
    {
        ProductDevelopment::whereIn('id', ProductDevelopmentItem::where('artefact_id', $artefactId)->select('product_development_id'))
            ->get()
            ->filter(fn (ProductDevelopment $productDevelopment) => self::isFor($productDevelopment))
            ->each(fn (ProductDevelopment $productDevelopment) => static::dispatch($productDevelopment, auth()->user() instanceof User ? auth()->id() : null)->afterCommit());
    }

    public function handle(ProductDevelopment $productDevelopment, ?int $userId = null): void
    {
        if (!self::isFor($productDevelopment)) {
            return;
        }

        $user    = $userId ? User::find($userId) : null;
        $outdate = DB::transaction(function () use ($productDevelopment, $user) {
            $locked   = ProductDevelopment::lockForUpdate()->findOrFail($productDevelopment->id);
            $snapshot = self::snapshot(CalculateProductDevelopmentCosting::run($locked));
            $costing  = $locked->costing;

            $this->recordChanges($locked, $costing['recorded'] ?? null, $snapshot, $user);
            $costing['recorded'] = $this->nextRecorded($costing['recorded'] ?? null, $snapshot);

            $approval = $costing['approval'] ?? null;
            $changes  = $approval && empty($approval['out_of_date_at']) ? self::approvalChanges($approval['snapshot'], $snapshot) : [];
            if ($changes !== []) {
                $costing['approval']['out_of_date_at'] = now()->toIso8601String();
                $costing['approval']['changes']        = $changes;
                RecordProductDevelopmentActivity::record($locked, RecordProductDevelopmentActivity::COSTING_OUT_OF_DATE, [], ['by' => $user?->contact_name ?: $user?->username, 'currency' => $snapshot['currency'], 'changes' => $changes]);
            }

            if ($costing != $locked->costing) {
                $locked->updateQuietly(['costing' => $costing]);
            }

            return $changes !== [];
        });

        if ($outdate) {
            NotifyProductDevelopmentUsers::run(
                $productDevelopment,
                self::costingPeople($productDevelopment),
                UserNotificationEnum::PRODUCT_DEVELOPMENT_TASK,
                __('The approved costing of :code is out of date', ['code' => $productDevelopment->code]),
                __('Something it was approved with has changed. Open the Costing tab to see what, and approve it again.'),
                tab: 'costing',
            );
        }
    }

    /**
     * @return iterable<User>
     */
    public static function costingPeople(ProductDevelopment $productDevelopment): iterable
    {
        $people = NotifyProductDevelopmentUsers::make()->usersWithRole($productDevelopment, ProductDevelopmentMemberRoleEnum::COSTING);

        return $people->isNotEmpty() ? $people : [$productDevelopment->owner];
    }

    /**
     * What the cost is made of, small enough to keep and compare.
     *
     * @param array<string, mixed> $costing
     *
     * @return array{currency: string, skus: array<int|string, array<string, mixed>>}
     */
    public static function snapshot(array $costing): array
    {
        return [
            'currency' => $costing['currency'],
            'skus'     => collect($costing['skus'])->mapWithKeys(fn (array $sku) => [$sku['id'] => [
                'code'   => $sku['code'],
                'total'  => $sku['total']['cost'],
                'labour' => $sku['labour']['cost'],
                'margin' => $sku['margin'],
                'rrp'    => $sku['rrp']['is_manual'] ? $sku['rrp']['amount'] : null,
                'lines'  => collect($sku['lines'])->mapWithKeys(fn (array $line) => [$line['key'] => [
                    'code'     => $line['section'] ?? $line['code'],
                    'quantity' => $line['quantity'],
                    'cost'     => $line['unit_cost'],
                    'status'   => $line['status'],
                ]])->all(),
            ]])->all(),
        ];
    }

    /**
     * What changed on one SKU between two snapshots. Costs that move by themselves, with a price or an exchange rate, count
     * only once one of them, or all together, moves the SKU by a penny, and next to another change only the former.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     *
     * @return array<int, array<string, mixed>>
     */
    public static function skuChanges(array $old, array $new): array
    {
        $changes = $costs = $smallCosts = [];
        foreach (array_keys($old['lines'] + $new['lines']) as $key) {
            $before = $old['lines'][$key] ?? null;
            $after  = $new['lines'][$key] ?? null;
            if (!$before || !$after) {
                if ($key !== CalculateProductDevelopmentCosting::INGREDIENTS_KEY || ($before['cost'] ?? $after['cost'] ?? null) !== null) {
                    $changes[] = ['type' => $after ? 'added' : 'removed', 'about' => $after['code'] ?? $before['code'], 'old' => null, 'new' => null];
                }

                continue;
            }
            if (abs($before['quantity'] - $after['quantity']) > 0.0000001) {
                $changes[] = ['type' => 'quantity', 'about' => $after['code'], 'old' => $before['quantity'], 'new' => $after['quantity']];
            }
            $costMove = abs((float) $before['cost'] - (float) $after['cost']);
            if ($costMove > 0.0000001) {
                $change = ['type' => 'cost', 'about' => $after['code'], 'old' => $before['cost'], 'new' => $after['cost']];
                match (true) {
                    $before['cost'] === null || $after['cost'] === null                     => $changes[]    = $change,
                    round($costMove * $after['quantity'], 6) >= self::SMALLEST_COST_CHANGE => $costs[]      = $change,
                    default                                                                 => $smallCosts[] = $change,
                };
            }
        }
        foreach (['labour', 'margin', 'rrp'] as $field) {
            if ($old[$field] !== $new[$field] && ($old[$field] === null || $new[$field] === null || abs($old[$field] - $new[$field]) > 0.0000001)) {
                $changes[] = ['type' => $field, 'about' => null, 'old' => $old[$field], 'new' => $new[$field]];
            }
        }
        if ($changes !== []) {
            return [...$changes, ...$costs];
        }

        return $costs !== [] || abs(round($new['total'] - $old['total'], 6)) >= self::SMALLEST_COST_CHANGE ? [...$costs, ...$smallCosts] : [];
    }

    /**
     * @param array<string, mixed> $approved
     * @param array<string, mixed> $current
     *
     * @return array<int, array<string, mixed>>
     */
    public static function approvalChanges(array $approved, array $current): array
    {
        $changes = [];
        foreach (array_keys($approved['skus'] + $current['skus']) as $itemId) {
            $before = $approved['skus'][$itemId] ?? null;
            $after  = $current['skus'][$itemId] ?? null;
            if (!$before || !$after) {
                $changes[] = ['sku' => $after['code'] ?? $before['code'], 'type' => $after ? 'sku_added' : 'sku_removed', 'about' => null, 'old' => null, 'new' => null];

                continue;
            }
            foreach (self::skuChanges($before, $after) as $change) {
                $changes[] = ['sku' => $after['code'], ...$change];
            }
            foreach ($after['lines'] as $key => $line) {
                if ($line['status'] !== CalculateProductDevelopmentCosting::CONFIRMED && isset($before['lines'][$key])) {
                    $changes[] = ['sku' => $after['code'], 'type' => 'unconfirmed', 'about' => $line['code'], 'old' => null, 'new' => null];
                }
            }
        }

        return $changes;
    }

    /**
     * The changes in words for the Costing tab and the activity: what changed, before and after, said once when it is
     * the same on several SKUs.
     *
     * @param array<int, array<string, mixed>> $changes
     *
     * @return array<int, array{label: string, old: string|null, new: string|null}>
     */
    public static function describe(array $changes, string $currency): array
    {
        $money = fn (mixed $amount) => $amount === null ? null : Number::currency((float) $amount, $currency, precision: max(2, strlen(rtrim(substr(number_format((float) $amount, 4, '.', ''), -4), '0'))));

        return collect($changes)
            ->map(function (array $change) use ($money) {
                $about = (string) ($change['about'] ?? '');

                return ['sku' => $change['sku'] ?? null, ...match ($change['type']) {
                    'sku_added'   => ['label' => '', 'old' => null, 'new' => __('SKU added')],
                    'sku_removed' => ['label' => '', 'old' => null, 'new' => __('SKU removed')],
                    'added'       => ['label' => $about, 'old' => null, 'new' => __('added')],
                    'removed'     => ['label' => $about, 'old' => null, 'new' => __('removed')],
                    'unconfirmed' => ['label' => $about, 'old' => null, 'new' => __('no longer confirmed')],
                    'quantity'    => ['label' => __(':material quantity per unit', ['material' => $about]), 'old' => (string) $change['old'], 'new' => (string) $change['new']],
                    'cost'        => ['label' => __(':material unit cost', ['material' => $about]), 'old' => $money($change['old']) ?? __('missing'), 'new' => $money($change['new']) ?? __('missing')],
                    'margin'      => ['label' => __('Margin %'), 'old' => $change['old'] !== null ? $change['old'].'%' : null, 'new' => $change['new'] !== null ? $change['new'].'%' : __('taken off')],
                    'rrp'         => ['label' => __('RRP set by hand'), 'old' => $money($change['old']), 'new' => $money($change['new']) ?? __('calculated')],
                    default       => ['label' => __('Labour'), 'old' => $money($change['old']), 'new' => $money($change['new']) ?? __('taken off')],
                }];
            })
            ->groupBy(fn (array $row) => json_encode([$row['label'], $row['old'], $row['new']]))
            ->map(function (Collection $rows) {
                $skus = $rows->pluck('sku')->filter()->unique();
                $skus = $skus->count() > 3 ? __(':count SKUs', ['count' => $skus->count()]) : $skus->implode(', ');

                return ['label' => implode(' · ', array_filter([$skus, $rows[0]['label']])), 'old' => $rows[0]['old'], 'new' => $rows[0]['new']];
            })
            ->values()
            ->all();
    }

    /**
     * One entry of the cost history in words: what changed, then the old and new cost of each SKU.
     *
     * @param array<int, array{sku: string, old: float, new: float, changes: array<int, array<string, mixed>>}> $skus
     *
     * @return array{0: string, 1: array<int, array{label: string, old: string|null, new: string|null}>}
     */
    public static function sentence(array $skus, string $currency): array
    {
        $money = fn (float $amount) => Number::currency($amount, $currency, precision: 3);
        $moved = collect($skus)->filter(fn (array $sku) => round($sku['old'], 3) !== round($sku['new'], 3));
        if (count($skus) === 1) {
            $sku = $skus[0];

            return [
                $moved->isEmpty() ? __('Costing of :sku changed', ['sku' => $sku['sku']]) : __('Cost of :sku went from :old to :new', ['sku' => $sku['sku'], 'old' => $money($sku['old']), 'new' => $money($sku['new'])]),
                self::describe($sku['changes'], $currency),
            ];
        }

        $changes = collect($skus)->flatMap(fn (array $sku) => array_map(fn (array $change) => ['sku' => $sku['sku'], ...$change], $sku['changes']))->all();

        return [
            $moved->isEmpty() ? __('Costing of :count SKUs changed', ['count' => count($skus)]) : __('Cost of :count SKUs changed', ['count' => count($skus)]),
            [...self::describe($changes, $currency), ...$moved->map(fn (array $sku) => ['label' => __(':sku cost', ['sku' => $sku['sku']]), 'old' => $money($sku['old']), 'new' => $money($sku['new'])])->values()],
        ];
    }

    private function recordChanges(ProductDevelopment $productDevelopment, ?array $recorded, array $snapshot, ?User $user): void
    {
        $skus = [];
        foreach ($recorded ? $snapshot['skus'] : [] as $itemId => $sku) {
            $before  = $recorded['skus'][$itemId] ?? null;
            $changes = $before ? self::skuChanges($before, $sku) : [];
            if ($changes !== []) {
                $skus[] = ['sku' => $sku['code'], 'old' => $before['total'], 'new' => $sku['total'], 'changes' => $changes];
            }
        }

        if ($skus !== []) {
            RecordProductDevelopmentActivity::record($productDevelopment, RecordProductDevelopmentActivity::COSTING_CHANGED, [], ['currency' => $snapshot['currency'], 'skus' => $skus, 'by' => $user?->contact_name ?: $user?->username]);
        }
    }

    /**
     * A SKU whose cost only moved by less than a penny keeps the snapshot it had, so small moves add up instead of being
     * forgotten one by one.
     *
     * @return array<string, mixed>
     */
    private function nextRecorded(?array $recorded, array $snapshot): array
    {
        $skus = [];
        foreach ($snapshot['skus'] as $itemId => $sku) {
            $before        = $recorded['skus'][$itemId] ?? null;
            $isUnchanged   = $before && self::skuChanges($before, $sku) === [];
            $skus[$itemId] = $isUnchanged ? $before : $sku;
        }

        return ['currency' => $snapshot['currency'], 'skus' => $skus];
    }
}
