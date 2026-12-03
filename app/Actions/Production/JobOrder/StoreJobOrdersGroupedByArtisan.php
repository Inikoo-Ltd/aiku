<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Sep 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\JobOrder;

use App\Actions\Production\Artisan\PickDepartmentArtisans;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Models\Production\Artefact;
use App\Models\Production\JobOrder;
use App\Models\Production\Production;
use Lorisleiva\Actions\Concerns\AsObject;

class StoreJobOrdersGroupedByArtisan
{
    use AsObject;

    /**
     * @param  array<int, array{artefact: Artefact, quantity: float|int, batch_code?: string|null, expiry_date?: string|null, period_after_opening?: string|null, steps?: array<int, string>|null, repack_from?: int|null, after?: callable(JobOrder): void, fill?: array<string, mixed>|null, order?: string|null}>  $lines  quantity in SKOs, as the boards ask for it
     * @param  string|null  $plannedFor  Y-m-d: each line becomes its own job order on that day's plan, with no operator named
     * @return array<int, JobOrder>
     */
    public function handle(Production $production, array $lines, ?int $employeeId = null, ?string $plannedFor = null): array
    {
        $byArtisan      = [];
        $departmentPicks = $employeeId || $plannedFor ? [] : PickDepartmentArtisans::run($production);
        foreach ($lines as $index => $line) {
            $artefact  = $line['artefact'];
            $artisanId = $plannedFor
                ? "planned-$index"
                : ($employeeId ?? $artefact->artisans()->first()?->id ?? $departmentPicks[$artefact->artefact_department_id] ?? 0);

            $byArtisan[$artisanId][] = $line;
        }

        $jobOrders = [];
        foreach ($byArtisan as $artisanId => $artisanLines) {
            $jobOrder = StoreJobOrder::make()->action($production, $plannedFor
                ? ['date' => now(), 'planned_for' => $plannedFor]
                : ['date' => now(), 'employee_id' => $artisanId ?: null]);

            foreach ($artisanLines as $line) {
                StoreJobOrderItem::make()->action($jobOrder, [
                    'artefact_id' => $line['artefact']->id,
                    'quantity'    => self::unitsFor($line),
                    'data'        => $this->getRunData($jobOrder, $line),
                ]);
                if (isset($line['after'])) {
                    $line['after']($jobOrder);
                }
            }

            $jobOrders[] = $jobOrder;
        }

        return $jobOrders;
    }

    /**
     * The units a line is raised for.
     *
     * @param  array<string, mixed>  $line
     */
    public static function unitsFor(array $line): int
    {
        return isset($line['fill']) ? (int) ceil((float) $line['quantity']) : BatchedUnitsForDemand::run(
            (float) $line['quantity'],
            $line['artefact']->orgStock?->packed_in,
            isset($line['steps']) || isset($line['repack_from']) || isset($line['repack_sources']) ? null : $line['artefact']->recommended_batch_size
        );
    }

    /**
     * What this making of the artefact is called and how long it keeps. A batch code typed while the
     * run was prepared wins; otherwise the job order's own reference names the batch, which is the
     * only name guaranteed to be unique. Both travel with the item to the shelf when it is received.
     *
     * @param  array{artefact: Artefact, quantity: float|int, batch_code?: string|null, expiry_date?: string|null, period_after_opening?: string|null}  $line
     * @return array<string, string|float|null>
     */
    private function getRunData(JobOrder $jobOrder, array $line): array
    {
        return array_filter([
            'fill'        => $line['fill'] ?? null,
            'order'       => isset($line['fill']) ? null : ($line['order'] ?? null),
            'demand_skos' => (float) $line['quantity'],
            'batch_code'  => ($line['batch_code'] ?? null) ?: $jobOrder->reference.'-'.$line['artefact']->code,
            'expiry_date' => ($line['expiry_date'] ?? null) ?: null,
            'period_after_opening' => ($line['period_after_opening'] ?? null) ?: null,
            'steps'       => $line['steps'] ?? null,
            'repack_from' => $line['repack_from'] ?? null,
            'repack_quantity' => $line['repack_quantity'] ?? null,
            'repack_sources' => $line['repack_sources'] ?? null,
        ], fn ($value, $key) => !in_array($key, ['fill', 'order', 'period_after_opening', 'steps', 'repack_from', 'repack_quantity', 'repack_sources']) || $value !== null, ARRAY_FILTER_USE_BOTH);
    }
}
