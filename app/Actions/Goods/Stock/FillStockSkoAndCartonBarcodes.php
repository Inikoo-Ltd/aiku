<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\Stock;

use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Goods\Stock;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Internal barcodes follow the unit EAN: the SKO barcode is the unit EAN plus "N" and the carton
 * barcode the unit EAN plus "C". Only empty ones are filled, a barcode already set (by hand, from
 * the supplier carton, or from Aurora) is never replaced. Runs whenever an org stock gets its unit
 * EAN, so a new SKO is born with both, and as stocks:fill_sko_barcodes for the stocks left empty.
 *
 * The unit EAN must be a valid EAN-13 that every live org stock of the stock agrees on. A barcode
 * another stock already answers to is skipped and reported: a scan has to name exactly one stock.
 * Discontinued stocks are left out.
 */
class FillStockSkoAndCartonBarcodes
{
    use AsAction;

    public const string SKO_SUFFIX = 'N';
    public const string CARTON_SUFFIX = 'C';

    public string $commandSignature = 'stocks:fill_sko_barcodes
        {--apply : Write the barcodes, without this the command only reports what it would do}';

    /**
     * @return array{sko: ?string, carton: ?string, skipped: list<string>}
     */
    public function handle(Stock $stock, bool $apply = true): array
    {
        $result = ['sko' => null, 'carton' => null, 'skipped' => []];

        if ($stock->state == StockStateEnum::DISCONTINUED) {
            return $result;
        }

        $unitEan = $this->agreedUnitEan($stock);

        if (blank($stock->barcode)) {
            $liveOrgStockBarcode = $stock->orgStocks()
                ->where('state', '!=', OrgStockStateEnum::DISCONTINUED)
                ->whereNotNull('barcode')
                ->where('barcode', '!=', '')
                ->value('barcode');

            if ($liveOrgStockBarcode) {
                $result['skipped'][] = "SKO: org stocks carry $liveOrgStockBarcode, run stocks:repair_sko_barcodes";
            } elseif ($unitEan) {
                $sko      = $unitEan.self::SKO_SUFFIX;
                $repair   = new RepairStocksSkoBarcodes();
                $conflict = $repair->conflictingHolder($stock, $sko);

                if ($conflict) {
                    $result['skipped'][] = "SKO: $sko already used by $conflict";
                } else {
                    if ($apply) {
                        $repair->handle($stock, $sko, false);
                    }
                    $result['sko'] = $sko;
                }
            }
        }

        if (blank($stock->carton_barcode) && $unitEan) {
            $carton   = $unitEan.self::CARTON_SUFFIX;
            $conflict = FillStocksCartonBarcodes::make()->conflictingHolder($stock, $carton);

            if ($conflict) {
                $result['skipped'][] = "carton: $carton already used by $conflict";
            } elseif (!$apply || FillStocksCartonBarcodes::make()->handle($stock, $carton)) {
                $result['carton'] = $carton;
            }
        }

        return $result;
    }

    public function agreedUnitEan(Stock $stock): ?string
    {
        $unitBarcodes = $stock->orgStocks()
            ->where('state', '!=', OrgStockStateEnum::DISCONTINUED)
            ->pluck('unit_barcode')
            ->map(fn (?string $unitBarcode) => blank($unitBarcode) ? null : trim($unitBarcode))
            ->filter()
            ->unique();

        if ($unitBarcodes->count() !== 1 || !static::isValidEan13($unitBarcodes->first())) {
            return null;
        }

        return $unitBarcodes->first();
    }

    public static function isValidEan13(string $number): bool
    {
        if (!preg_match('/^\d{13}$/', $number)) {
            return false;
        }

        $sum = 0;
        for ($position = 0; $position < 12; $position++) {
            $sum += (int)$number[$position] * ($position % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int)$number[12];
    }

    public function asCommand(Command $command): int
    {
        $apply   = $command->option('apply');
        $skos    = 0;
        $cartons = 0;
        $skipped = [];

        Stock::where('state', '!=', StockStateEnum::DISCONTINUED)
            ->where(
                fn ($query) => $query
                    ->whereNull('barcode')->orWhere('barcode', '')
                    ->orWhereNull('carton_barcode')->orWhere('carton_barcode', '')
            )
            ->whereHas(
                'orgStocks',
                fn ($query) => $query
                    ->where('state', '!=', OrgStockStateEnum::DISCONTINUED)
                    ->whereNotNull('unit_barcode')
                    ->where('unit_barcode', '!=', '')
            )
            ->chunkById(500, function ($stocks) use ($apply, $command, &$skos, &$cartons, &$skipped) {
                foreach ($stocks as $stock) {
                    $result = $this->handle($stock, $apply);

                    foreach ($result['skipped'] as $message) {
                        $skipped[] = "$stock->code: $message, skipped";
                    }

                    if ($result['sko']) {
                        $command->line("$stock->code SKO -> {$result['sko']}");
                        $skos++;
                    }

                    if ($result['carton']) {
                        $command->line("$stock->code carton -> {$result['carton']}");
                        $cartons++;
                    }
                }
            });

        foreach ($skipped as $message) {
            $command->warn($message);
        }

        $command->info(
            ($apply ? "$skos SKO and $cartons carton barcodes filled" : "$skos SKO and $cartons carton barcodes would be filled")
            .', '.count($skipped).' skipped'
            .($apply ? '' : ', run with --apply')
        );

        return 0;
    }
}
