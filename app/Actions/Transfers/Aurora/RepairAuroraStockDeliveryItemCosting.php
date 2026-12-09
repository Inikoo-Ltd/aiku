<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 16:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Transfers\Aurora;

use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Models\SysAdmin\Organisation;
use App\Transfers\AuroraOrganisationService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

class RepairAuroraStockDeliveryItemCosting
{
    use AsAction;

    public string $commandSignature = 'repair:aurora_stock_delivery_item_costing {organisations?*} {--N|dry_run}';

    public string $commandDescription = 'Fill the empty line costs of the stock deliveries costed in Aurora with the items and extra costs Aurora gave each line';

    /**
     * @return array{deliveries: int, lines: int, org_items: float, org_extra: float}
     */
    public function handle(Organisation $organisation, bool $dryRun = false): array
    {
        $organisationSource = new AuroraOrganisationService();
        $organisationSource->initialisation($organisation);

        return $this->fillFromAurora($organisation, fn (array $deliveryKeys) => DB::connection('aurora')
            ->table('Purchase Order Transaction Fact')
            ->whereIn('Supplier Delivery Key', $deliveryKeys)
            ->select(['Purchase Order Transaction Fact Key as key', 'Supplier Delivery Net Amount as items', 'Supplier Delivery Extra Cost Amount as extra'])
            ->get()
            ->keyBy('key'), $dryRun);
    }

    /**
     * Fills only lines whose costs are all empty, on costed deliveries imported from Aurora, so nothing aiku
     * costed is changed. Amounts are in the delivery's currency, as Aurora kept them; stock values are not touched.
     *
     * @param  Closure(array<int, string>): Collection<int|string, object{items: numeric|null, extra: numeric|null}>  $auroraLines  Aurora lines by Purchase Order Transaction Fact key, for the given Supplier Delivery keys
     *
     * @return array{deliveries: int, lines: int, org_items: float, org_extra: float}
     */
    public function fillFromAurora(Organisation $organisation, Closure $auroraLines, bool $dryRun = false): array
    {
        $totals = ['deliveries' => 0, 'lines' => 0, 'org_items' => 0.0, 'org_extra' => 0.0];

        StockDelivery::where('organisation_id', $organisation->id)
            ->where('is_costed', true)
            ->whereNotNull('source_id')
            ->whereHas('items', fn ($query) => $this->withEmptyCosts($query))
            ->chunkById(200, function ($stockDeliveries) use ($auroraLines, $dryRun, &$totals) {
                $lines = $auroraLines($stockDeliveries->map(fn (StockDelivery $stockDelivery) => explode(':', $stockDelivery->source_id)[1])->all());

                foreach ($stockDeliveries as $stockDelivery) {
                    $filled = false;

                    $this->withEmptyCosts($stockDelivery->items()->whereNotNull('source_id'))
                        ->get()
                        ->each(function (StockDeliveryItem $item) use ($lines, $dryRun, &$totals, &$filled) {
                            $rate = (float) ($item->org_exchange ?: 1);
                            $line = $lines->get(explode(':', $item->source_id)[1] ?? null);
                            if (!$line || ($line->items === null && $line->extra === null)) {
                                return;
                            }

                            $items = round((float) $line->items, 2);
                            $extra = round((float) $line->extra, 2);

                            if (!$dryRun) {
                                $item->updateQuietly([
                                    'cost_items' => $items,
                                    'cost_extra' => $extra,
                                    'cost_total' => $items + $extra,
                                ]);
                            }
                            $totals['lines']++;
                            $totals['org_items'] += $items * $rate;
                            $totals['org_extra'] += $extra * $rate;
                            $filled = true;
                        });

                    if ($filled) {
                        $totals['deliveries']++;
                    }
                }
            });

        return $totals;
    }

    private function withEmptyCosts($query)
    {
        foreach (['cost_items', 'cost_extra', 'cost_shipping', 'cost_duties'] as $column) {
            $query->whereNull($column);
        }

        return $query->where('cost_tax', 0)->where('cost_total', 0);
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $dryRun = (bool) $command->option('dry_run');

        $query = Organisation::query()
            ->where('type', OrganisationTypeEnum::SHOP->value)
            ->whereNotNull('source');
        if ($command->argument('organisations')) {
            $query->whereIn('slug', $command->argument('organisations'));
        }

        foreach ($query->get() as $organisation) {
            if (!Arr::get($organisation->source, 'db_name')) {
                continue;
            }
            $totals = $this->handle($organisation, $dryRun);
            $command->info(sprintf(
                '%s: %d lines on %d stock deliveries %s; items %s %s, extra %s %s',
                $organisation->slug,
                $totals['lines'],
                $totals['deliveries'],
                $dryRun ? 'would be filled' : 'filled',
                number_format($totals['org_items'], 2),
                $organisation->currency->code,
                number_format($totals['org_extra'], 2),
                $organisation->currency->code,
            ));
        }

        return 0;
    }
}
