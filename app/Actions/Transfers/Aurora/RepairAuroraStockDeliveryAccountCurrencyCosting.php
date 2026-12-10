<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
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

class RepairAuroraStockDeliveryAccountCurrencyCosting
{
    use AsAction;

    public string $commandSignature = 'repair:aurora_stock_delivery_account_currency_costing {organisations?*} {--N|dry_run}';

    public string $commandDescription = 'Give the stock deliveries costed in Aurora the extra costs Aurora kept in the organisation currency and the exchange rate Aurora costed them at';

    /**
     * @return array{deliveries: int, rates: int, lines: int, org_extra: float, org_net_before: float, org_net_after: float}
     */
    public function handle(Organisation $organisation, bool $dryRun = false): array
    {
        $organisationSource = new AuroraOrganisationService();
        $organisationSource->initialisation($organisation);

        return $this->fillFromAurora(
            $organisation,
            fn (array $deliveryKeys) => DB::connection('aurora')
                ->table('Supplier Delivery Dimension')
                ->whereIn('Supplier Delivery Key', $deliveryKeys)
                ->select(['Supplier Delivery Key as key', 'Supplier Delivery Currency Exchange as rate', 'Supplier Delivery AC Extra Costs Amount as ac_extra'])
                ->get()
                ->keyBy('key'),
            fn (array $deliveryKeys) => DB::connection('aurora')
                ->table('Purchase Order Transaction Fact')
                ->whereIn('Supplier Delivery Key', $deliveryKeys)
                ->select(['Purchase Order Transaction Fact Key as key', 'Supplier Delivery Extra Cost Account Currency Amount as ac_extra'])
                ->get()
                ->keyBy('key'),
            $dryRun
        );
    }

    /**
     * Aurora kept a delivery's extra costs twice: in the supplier currency and in the organisation currency (AC), and
     * staff often filled only the AC one. Where aiku has no extra on a line or delivery, the AC extra is converted back
     * to the delivery currency at Aurora's own costing rate. That rate also replaces the import's market rate, so the
     * organisation amounts match what Aurora costed. Deliveries costed in aiku and stock movements are not touched:
     * the stock values imported from Aurora already include these costs.
     *
     * @param  Closure(array<int, string>): Collection<int|string, object{rate: numeric|null, ac_extra: numeric|null}>  $auroraDeliveries
     * @param  Closure(array<int, string>): Collection<int|string, object{ac_extra: numeric|null}>  $auroraLines
     *
     * @return array{deliveries: int, rates: int, lines: int, org_extra: float, org_net_before: float, org_net_after: float}
     */
    public function fillFromAurora(Organisation $organisation, Closure $auroraDeliveries, Closure $auroraLines, bool $dryRun = false): array
    {
        $totals = ['deliveries' => 0, 'rates' => 0, 'lines' => 0, 'org_extra' => 0.0, 'org_net_before' => 0.0, 'org_net_after' => 0.0];

        $orgIsGroupCurrency = $organisation->currency_id === $organisation->group->currency_id;

        StockDelivery::where('organisation_id', $organisation->id)
            ->where('is_costed', true)
            ->whereNotNull('source_id')
            ->where('currency_id', '!=', $organisation->currency_id)
            ->whereDoesntHave('costs', fn ($query) => $query->whereNotNull('amount'))
            ->chunkById(200, function ($stockDeliveries) use ($auroraDeliveries, $auroraLines, $orgIsGroupCurrency, $dryRun, &$totals) {
                $keys       = $stockDeliveries->map(fn (StockDelivery $stockDelivery) => explode(':', $stockDelivery->source_id)[1])->all();
                $deliveries = $auroraDeliveries($keys);
                $lines      = $auroraLines($keys);

                foreach ($stockDeliveries as $stockDelivery) {
                    $auroraDelivery = $deliveries->get(explode(':', $stockDelivery->source_id)[1] ?? null);
                    $rate           = (float) ($auroraDelivery->rate ?? 0);
                    if ($rate <= 0) {
                        continue;
                    }

                    $changed = $this->repairDelivery($stockDelivery, $rate, (float) $auroraDelivery->ac_extra, $orgIsGroupCurrency, $dryRun, $totals);

                    foreach ($stockDelivery->items()->whereNotNull('source_id')->get() as $item) {
                        $line    = $lines->get(explode(':', $item->source_id)[1] ?? null);
                        $changed = $this->repairItem($item, $rate, (float) ($line->ac_extra ?? 0), $orgIsGroupCurrency, $dryRun, $totals) || $changed;
                    }

                    if ($changed) {
                        $totals['deliveries']++;
                    }
                }
            });

        return $totals;
    }

    /**
     * @param  array{deliveries: int, rates: int, lines: int, org_extra: float, org_net_before: float, org_net_after: float}  $totals
     */
    private function repairDelivery(StockDelivery $stockDelivery, float $rate, float $acExtra, bool $orgIsGroupCurrency, bool $dryRun, array &$totals): bool
    {
        $data = [];

        if (abs((float) $stockDelivery->org_exchange - $rate) > 1e-9) {
            $data['org_exchange'] = $rate;
            if ($orgIsGroupCurrency) {
                $data['grp_exchange'] = $rate;
            }
            $totals['rates']++;
        }

        if ((float) $stockDelivery->cost_extra == 0 && $acExtra > 0) {
            $extra              = round($acExtra / $rate, 2);
            $data['cost_extra'] = $extra;
            $data['cost_total'] = round((float) $stockDelivery->cost_items + $extra + (float) $stockDelivery->cost_shipping + (float) $stockDelivery->cost_duties, 2);
        }

        if ($data && !$dryRun) {
            $stockDelivery->updateQuietly($data);
        }

        return $data !== [];
    }

    /**
     * @param  array{deliveries: int, rates: int, lines: int, org_extra: float, org_net_before: float, org_net_after: float}  $totals
     */
    private function repairItem(StockDeliveryItem $item, float $rate, float $acExtra, bool $orgIsGroupCurrency, bool $dryRun, array &$totals): bool
    {
        $data   = [];
        $orgNet = round((float) $item->net_amount * $rate, 2);

        $totals['org_net_before'] += (float) $item->org_net_amount;
        $totals['org_net_after']  += $orgNet;

        if (abs((float) $item->org_exchange - $rate) > 1e-9) {
            $data['org_exchange']     = $rate;
            $data['org_net_amount']   = $orgNet;
            $data['org_gross_amount'] = round((float) $item->gross_amount * $rate, 2);
            if ($orgIsGroupCurrency) {
                $data['grp_exchange']     = $rate;
                $data['grp_net_amount']   = $data['org_net_amount'];
                $data['grp_gross_amount'] = $data['org_gross_amount'];
            }
        }

        if ((float) $item->cost_extra == 0 && $acExtra > 0) {
            $extra              = round($acExtra / $rate, 2);
            $data['cost_extra'] = $extra;
            $data['cost_total'] = round((float) $item->cost_items + $extra + (float) $item->cost_shipping + (float) $item->cost_duties + (float) $item->cost_tax, 2);
            $totals['lines']++;
            $totals['org_extra'] += $acExtra;
        }

        if ($data && !$dryRun) {
            $item->updateQuietly($data);
        }

        return $data !== [];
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
            $code   = $organisation->currency->code;
            $command->info(sprintf(
                '%s: %d stock deliveries %s (%d new rates); extra on %d lines %s %s; goods %s -> %s %s',
                $organisation->slug,
                $totals['deliveries'],
                $dryRun ? 'would change' : 'changed',
                $totals['rates'],
                $totals['lines'],
                number_format($totals['org_extra'], 2),
                $code,
                number_format($totals['org_net_before'], 2),
                number_format($totals['org_net_after'], 2),
                $code,
            ));
        }

        return 0;
    }
}
