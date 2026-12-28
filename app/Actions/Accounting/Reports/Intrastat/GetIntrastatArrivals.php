<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 28 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Reports\Intrastat;

use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Models\Helpers\Country;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * HELP-5393. The checked lines of the deliveries that reached an organisation from suppliers and partners in other
 * EU countries, dated the day the goods arrived. Tariff code, origin and weight are those of the item itself, never
 * of the products sold with it: a gift set carries the codes of everything inside. A line without a cost takes its
 * value from the partner's invoice, and stays at zero when there is none.
 */
class GetIntrastatArrivals
{
    use AsObject;

    private const array ARRIVED_STATES = [
        StockDeliveryStateEnum::CHECKED,
        StockDeliveryStateEnum::BOOKING_IN,
        StockDeliveryStateEnum::BOOKED_IN,
        StockDeliveryStateEnum::PLACED,
    ];

    /**
     * @return Collection<int, object{stock_delivery_id: int, delivery_reference: string, arrived_at: string, country_id: int, country_code: string, org_stock_id: int, org_stock_code: string, quantity: float, value: float, invoice_reference: string|null, tariff_code: string|null, origin_country_code: string|null, net_weight: float|null, gross_weight: float|null, content_weight: float|null}>
     */
    public function handle(Organisation $organisation, string $from, string $to): Collection
    {
        $lines = $this->receivedLines($organisation, $from, $to)
            ->join('org_stocks as os', 'os.id', '=', 'sdi.org_stock_id')
            ->leftJoinLateral(
                DB::table('model_has_trade_units as mhtu')
                    ->join('trade_units as tu', 'tu.id', '=', 'mhtu.trade_unit_id')
                    ->leftJoin('countries as origin', 'origin.id', '=', 'tu.origin_country_id')
                    ->where('mhtu.model_type', 'OrgStock')
                    ->whereColumn('mhtu.model_id', 'os.id')
                    ->selectRaw("CASE WHEN COUNT(DISTINCT COALESCE(tu.tariff_code, '')) = 1 THEN NULLIF(REPLACE(MIN(tu.tariff_code), ' ', ''), '') END as tariff_code")
                    ->selectRaw("CASE WHEN COUNT(DISTINCT COALESCE(origin.code, '')) = 1 THEN MIN(origin.code) END as origin_country_code")
                    ->selectRaw('CASE WHEN BOOL_AND(tu.net_weight > 0) THEN SUM(tu.net_weight * mhtu.quantity) END as net_weight')
                    ->selectRaw('CASE WHEN BOOL_AND(tu.gross_weight > 0) THEN SUM(tu.gross_weight * mhtu.quantity) END as gross_weight')
                    ->selectRaw('CASE WHEN BOOL_AND(tu.marketing_weight > 0) THEN SUM(tu.marketing_weight * mhtu.quantity) END as content_weight'),
                'item'
            )
            ->whereIn('sd.state', self::ARRIVED_STATES)
            ->whereIn('sdi.state', [StockDeliveryItemStateEnum::CHECKED, StockDeliveryItemStateEnum::PLACED])
            ->where('sdi.unit_quantity_checked', '>', 0)
            ->orderBy('sd.id')
            ->orderBy('sdi.id')
            ->select([
                'sd.id as stock_delivery_id',
                'sd.reference as delivery_reference',
                'sd.invoice_id',
                'opar.partner_id',
                'c.id as country_id',
                'c.code as country_code',
                'os.id as org_stock_id',
                'os.code as org_stock_code',
                'sdi.stock_id',
                'sdi.unit_quantity as expected_quantity',
                'sdi.unit_quantity_checked as quantity',
                'sdi.org_net_amount as value',
                'item.tariff_code',
                'item.origin_country_code',
            ])
            ->selectRaw('COALESCE(sd.received_at, sd.checked_at) as arrived_at')
            ->selectRaw('item.net_weight / COALESCE(NULLIF(os.packed_in, 0), 1) as net_weight')
            ->selectRaw('item.gross_weight / COALESCE(NULLIF(os.packed_in, 0), 1) as gross_weight')
            ->selectRaw('item.content_weight / COALESCE(NULLIF(os.packed_in, 0), 1) as content_weight')
            ->get();

        $lines->groupBy('stock_delivery_id')->each(fn (Collection $deliveryLines) => $this->valueLines($deliveryLines, $organisation));

        return $lines;
    }

    /**
     * @return Collection<string, int> lines that arrived but nobody has checked yet, by delivery reference
     */
    public function uncheckedLines(Organisation $organisation, string $from, string $to): Collection
    {
        return $this->receivedLines($organisation, $from, $to)
            ->whereIn('sd.state', [StockDeliveryStateEnum::RECEIVED, ...self::ARRIVED_STATES])
            ->where('sdi.state', StockDeliveryItemStateEnum::RECEIVED)
            ->groupBy('sd.id', 'sd.reference')
            ->orderBy('sd.id')
            ->selectRaw('sd.reference, COUNT(*) as lines')
            ->pluck('lines', 'reference');
    }

    private function receivedLines(Organisation $organisation, string $from, string $to): Builder
    {
        $euCountryIds = Country::whereIn('code', Country::getCountryCodesInEU())->where('id', '!=', $organisation->country_id)->pluck('id');

        return DB::connection('aiku_no_sticky')->table('stock_delivery_items as sdi')
            ->join('stock_deliveries as sd', 'sd.id', '=', 'sdi.stock_delivery_id')
            ->leftJoin('org_suppliers as osup', fn ($join) => $join->on('osup.id', '=', 'sd.parent_id')->where('sd.parent_type', 'OrgSupplier'))
            ->leftJoin('suppliers as sup', 'sup.id', '=', 'osup.supplier_id')
            ->leftJoin('addresses as addr', 'addr.id', '=', 'sup.address_id')
            ->leftJoin('org_partners as opar', fn ($join) => $join->on('opar.id', '=', 'sd.parent_id')->where('sd.parent_type', 'OrgPartner'))
            ->leftJoin('organisations as partner', 'partner.id', '=', 'opar.partner_id')
            ->join('countries as c', 'c.id', '=', DB::raw('COALESCE(addr.country_id, partner.country_id)'))
            ->where('sd.organisation_id', $organisation->id)
            ->whereNull('sd.deleted_at')
            ->whereNull('sdi.deleted_at')
            ->whereIn('c.id', $euCountryIds)
            ->whereBetween(DB::raw('COALESCE(sd.received_at, sd.checked_at)'), [$from, $to]);
    }

    private function valueLines(Collection $lines, Organisation $organisation): void
    {
        $invoice         = $this->partnerInvoice($lines->first(), $organisation);
        $invoicedByStock = $invoice && $lines->contains(fn (object $line) => (float) $line->value <= 0) ? $this->invoicedByStock($invoice->id) : collect();
        $expectedByStock = $lines->groupBy('stock_id')->map(fn (Collection $stockLines) => $stockLines->sum(fn (object $line) => $this->expectedQuantity($line)));

        foreach ($lines as $line) {
            $expected = $this->expectedQuantity($line);
            $value    = (float) $line->value;

            if ($value <= 0) {
                $value = (float) $invoicedByStock->get($line->stock_id, 0) * $expected / $expectedByStock[$line->stock_id];
            }

            $line->quantity          = (float) $line->quantity;
            $line->value             = $value * min(1, $line->quantity / $expected);
            $line->invoice_reference = $invoice?->reference;
        }
    }

    private function expectedQuantity(object $line): float
    {
        return (float) $line->expected_quantity > 0 ? (float) $line->expected_quantity : (float) $line->quantity;
    }

    /**
     * Deliveries made before October 2026 are not linked to the partner's invoice, but carry its number in their
     * reference, like "AWG00121 (EUi255833)".
     */
    private function partnerInvoice(object $line, Organisation $organisation): ?object
    {
        if (!$line->partner_id) {
            return null;
        }

        preg_match_all('/[A-Za-z0-9-]{5,}/', $line->delivery_reference, $references);

        return DB::connection('aiku_no_sticky')->table('invoices')
            ->where('organisation_id', $line->partner_id)
            ->where('currency_id', $organisation->currency_id)
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->where('in_process', false)
            ->whereNull('deleted_at')
            ->when(
                $line->invoice_id,
                fn ($query) => $query->where('id', $line->invoice_id),
                fn ($query) => $query->whereIn('reference', $references[0])
            )
            ->orderBy('id')
            ->first(['id', 'reference']);
    }

    /**
     * @return Collection<int, string> net amount by stock id, only of products made of a single stock
     */
    private function invoicedByStock(int $invoiceId): Collection
    {
        $singleStockProducts = DB::table('product_has_org_stocks as phos')
            ->join('org_stocks as os', 'os.id', '=', 'phos.org_stock_id')
            ->groupBy('phos.product_id')
            ->havingRaw('COUNT(*) = 1')
            ->select('phos.product_id')
            ->selectRaw('MIN(os.stock_id) as stock_id');

        return DB::connection('aiku_no_sticky')->table('invoice_transactions as it')
            ->joinSub($singleStockProducts, 'sold', 'sold.product_id', '=', 'it.model_id')
            ->where('it.invoice_id', $invoiceId)
            ->where('it.model_type', 'Product')
            ->whereNull('it.deleted_at')
            ->groupBy('sold.stock_id')
            ->selectRaw('sold.stock_id, SUM(it.net_amount) as net_amount')
            ->pluck('net_amount', 'stock_id');
    }
}
