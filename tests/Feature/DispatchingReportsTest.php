<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\Trolley\AttachTrolleyToPickingSession;
use App\Actions\Dispatching\Trolley\StoreTrolley;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Goods\Stock;
use App\Models\Helpers\Address;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('dispatching an intra-EU delivery note queues the intrastat export time series', function () {
    [$deliveryNote] = finalisedDeliveryNote($this);
    $france = \App\Models\Helpers\Country::where('code', 'FR')->first();
    $deliveryNote->update(['delivery_country_id' => $france->id]);

    Queue::fake();
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh());

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);
    Queue::assertPushed(
        \App\Jobs\BoundedUniqueUntilProcessingJobDecorator::class,
        fn ($job) => $job->getAction() instanceof \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords
            && $job->delay >= \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::DEBOUNCE_SECONDS
    );
    Queue::assertNotPushed(
        \App\Jobs\BoundedUniqueUntilProcessingJobDecorator::class,
        fn ($job) => $job->getAction() instanceof \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords
    );
    expect(\App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::makeJob($deliveryNote->organisation_id, \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY, '2026-03-10', '2026-03-10'))
        ->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing::class);
});

test('intrastat export keeps each nature of transaction on its own line, adds up the rest and rebuilds the window', function () {
    $tariffCode = '99'.random_int(10000000, 99999999);
    $product    = StoreProduct::make()->action($this->product->family, array_merge(
        Product::factory()->definition(),
        ['trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 10]
    ));
    DB::table('products')->where('id', $product->id)->update(['tariff_code' => $tariffCode]);

    $country = \App\Models\Helpers\Country::whereIn('code', ['FR', 'DE'])->where('id', '!=', $this->organisation->country_id)->firstOrFail();
    $lines   = [
        'order'       => ['type' => DeliveryNoteTypeEnum::ORDER, 'quantity' => 10, 'revenue' => 100],
        'replacement' => ['type' => DeliveryNoteTypeEnum::REPLACEMENT, 'quantity' => 2, 'revenue' => 20],
        'second'      => ['type' => DeliveryNoteTypeEnum::ORDER, 'quantity' => 5, 'revenue' => 50],
    ];
    $taxCategoryId = null;
    foreach ($lines as $name => $line) {
        [$deliveryNote, $item] = finalisedDeliveryNote($this);
        $product->orgStocks()->syncWithoutDetaching([$item->org_stock_id => ['quantity' => 1]]);
        $taxCategoryId ??= DB::table('transactions')->where('id', $item->transaction_id)->value('tax_category_id');
        DB::table('transactions')->where('id', $item->transaction_id)->update(['tax_category_id' => $taxCategoryId]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'               => DeliveryNoteStateEnum::DISPATCHED->value,
            'type'                => $line['type']->value,
            'dispatched_at'       => '2026-03-10 10:00:00',
            'delivery_country_id' => $country->id,
        ]);
        DB::table('delivery_note_items')->where('id', $item->id)->update([
            'quantity_dispatched'     => $line['quantity'],
            'org_revenue_amount'      => $line['revenue'],
            'estimated_picked_weight' => 100,
        ]);
        $lines[$name]['delivery_note_id'] = $deliveryNote->id;
    }

    $orderNature = $this->shop->type === \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING ? '12' : '11';
    $daily       = \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY;
    $process     = fn (\App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum $frequency = \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY) => \App\Actions\Accounting\Reports\IntrastatExportTimeSeries\ProcessIntrastatExportTimeSeriesRecords::run($this->organisation->id, $frequency, '2026-03-10', '2026-03-10');
    $lineOf      = fn (string $frequency) => DB::table('intrastat_export_time_series_records as record')
        ->join('intrastat_export_time_series as series', 'series.id', '=', 'record.intrastat_export_time_series_id')
        ->where('series.tariff_code', $tariffCode)
        ->where('record.frequency', $frequency)
        ->orderBy('series.nature_of_transaction')
        ->get(['series.nature_of_transaction', 'record.nature_of_transaction as record_nature', 'record.delivery_note_type', 'record.quantity', 'record.value_org_currency', 'record.weight', 'record.delivery_notes_count', 'record.period'])
        ->map(fn ($row) => (array) $row)
        ->all();

    $legacySeriesId = DB::table('intrastat_export_time_series')->insertGetId([
        'organisation_id' => $this->organisation->id, 'tariff_code' => $tariffCode, 'country_id' => $country->id, 'tax_category_id' => $taxCategoryId,
        'frequency' => $daily->value, 'data' => '[]', 'number_records' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('intrastat_export_time_series_records')->insert([
        'intrastat_export_time_series_id' => $legacySeriesId, 'organisation_id' => $this->organisation->id, 'frequency' => 'D', 'period' => '2026-03-10',
        'from' => '2026-03-10 00:00:00', 'to' => '2026-03-10 23:59:59', 'quantity' => 12, 'nature_of_transaction' => '21',
    ]);

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $process();
    $queriesOfOneRun = $queries;

    $expectedDaily = [
        ['nature_of_transaction' => $orderNature, 'record_nature' => $orderNature, 'delivery_note_type' => 'order', 'quantity' => '15.00', 'value_org_currency' => '150.00', 'weight' => 200, 'delivery_notes_count' => 2, 'period' => '2026-03-10'],
        ['nature_of_transaction' => '21', 'record_nature' => '21', 'delivery_note_type' => 'replacement', 'quantity' => '2.00', 'value_org_currency' => '20.00', 'weight' => 100, 'delivery_notes_count' => 1, 'period' => '2026-03-10'],
    ];
    expect($lineOf('D'))->toBe($expectedDaily)
        ->and($queriesOfOneRun)->toBeLessThan(15)
        ->and(DB::table('intrastat_export_time_series')->where('id', $legacySeriesId)->value('number_records'))->toBe(0);

    $process(\App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::MONTHLY);
    expect($lineOf('M'))->toBe(array_map(fn (array $line) => [...$line, 'period' => '2026-03'], $expectedDaily));

    $rowVersions = fn () => DB::table('intrastat_export_time_series_records as record')
        ->join('intrastat_export_time_series as series', 'series.id', '=', 'record.intrastat_export_time_series_id')
        ->where('series.tariff_code', $tariffCode)
        ->where('record.frequency', 'D')
        ->orderBy('record.id')
        ->selectRaw('record.xmin::text as row_version')
        ->pluck('row_version')
        ->all();
    $versionsBeforeRerun = $rowVersions();

    $process();
    expect($lineOf('D'))->toBe($expectedDaily)
        ->and($rowVersions())->toBe($versionsBeforeRerun);

    DB::table('delivery_notes')->whereIn('id', [$lines['second']['delivery_note_id'], $lines['replacement']['delivery_note_id']])->update(['state' => DeliveryNoteStateEnum::CANCELLED->value]);
    $process();

    $replacementSeries = DB::table('intrastat_export_time_series')->where('tariff_code', $tariffCode)->where('frequency', $daily->value)->where('nature_of_transaction', '21')->first();
    expect($lineOf('D'))->toBe([[...$expectedDaily[0], 'quantity' => '10.00', 'value_org_currency' => '100.00', 'weight' => 100, 'delivery_notes_count' => 1]])
        ->and($replacementSeries->number_records)->toBe(0)
        ->and($replacementSeries->from)->toBeNull();
});

test('intrastat arrivals count a placed partner delivery once, by the item itself, valued from the partner invoice', function () {
    $countryId = fn (string $code) => \App\Models\Helpers\Country::where('code', $code)->value('id');
    $company   = function (string $code) use ($countryId) {
        $organisation = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
            'code' => 'IA'.random_int(10000, 99999),
            'name' => 'Intrastat company',
            'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
        ] + \App\Models\SysAdmin\Organisation::factory()->definition());
        DB::table('organisations')->where('id', $organisation->id)->update(['country_id' => $countryId($code), 'currency_id' => $this->shop->currency_id]);

        return $organisation->refresh();
    };
    [$buyer, $seller] = [$company('ES'), $company('SK')];
    $orgPartner       = \App\Models\Procurement\OrgPartner::updateOrCreate(['group_id' => $this->group->id, 'organisation_id' => $buyer->id, 'partner_id' => $seller->id], ['status' => true]);

    $sellerStock = $this->product->orgStocks()->firstOrFail();
    $this->product->orgStocks()->sync([$sellerStock->id => ['quantity' => 1]]);
    $tradeUnitId = $this->product->tradeUnits()->firstOrFail()->id;
    DB::table('products')->where('id', $this->product->id)->update(['tariff_code' => '1211908690, 3307410000']);
    DB::table('trade_units')->where('id', $tradeUnitId)->update(['tariff_code' => '3307410000', 'origin_country_id' => $countryId('IN'), 'net_weight' => 100, 'gross_weight' => 120, 'marketing_weight' => 100]);

    $buyerStockId = DB::table('org_stocks')->insertGetId([...collect((array) DB::table('org_stocks')->find($sellerStock->id))->except(['id', 'source_id'])->all(), 'organisation_id' => $buyer->id, 'slug' => 'ia-'.Str::random(8), 'packed_in' => 4]);
    DB::table('model_has_trade_units')->insert(['model_type' => 'OrgStock', 'model_id' => $buyerStockId, 'trade_unit_id' => $tradeUnitId, 'quantity' => 4]);

    $invoiceReference = 'IAi'.random_int(100000, 999999);
    $ids              = ['group_id' => $this->group->id, 'organisation_id' => $seller->id, 'shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'tax_category_id' => DB::table('tax_categories')->value('id'), 'data' => '{}'];
    $invoiceId        = DB::table('invoices')->insertGetId([...$ids, 'slug' => Str::lower($invoiceReference), 'reference' => $invoiceReference, 'type' => 'invoice', 'in_process' => false, 'currency_id' => $this->shop->currency_id, 'payment_data' => '{}', 'date' => '2025-12-18']);
    DB::table('invoice_transactions')->insert([...$ids, 'invoice_id' => $invoiceId, 'date' => '2025-12-18', 'model_type' => 'Product', 'model_id' => $this->product->id, 'net_amount' => 100]);

    $deliveryIds = ['group_id' => $this->group->id, 'organisation_id' => $buyer->id, 'data' => '{}'];
    $deliveryId  = DB::table('stock_deliveries')->insertGetId([...$deliveryIds, 'slug' => 'ia-'.Str::random(8), 'reference' => "PO1 ($invoiceReference)New", 'parent_type' => 'OrgPartner', 'parent_id' => $orgPartner->id, 'parent_code' => 'SK', 'parent_name' => 'Partner', 'currency_id' => $this->shop->currency_id, 'cost_data' => '{}', 'state' => 'placed', 'date' => '2026-01-26', 'received_at' => '2026-01-26 10:00:00', 'checked_at' => '2026-02-09 10:00:00']);
    foreach ([[30, 30], [10, 8]] as [$expected, $checked]) {
        DB::table('stock_delivery_items')->insert([...$deliveryIds, 'stock_delivery_id' => $deliveryId, 'org_stock_id' => $buyerStockId, 'stock_id' => $sellerStock->stock_id, 'state' => 'placed', 'unit_quantity' => $expected, 'unit_quantity_checked' => $checked, 'org_net_amount' => 0]);
    }

    $process = fn () => \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords::run($buyer->id, \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY, '2026-01-26', '2026-01-26');
    $records = fn () => DB::table('intrastat_import_time_series_records as record')
        ->join('intrastat_import_time_series as series', 'series.id', '=', 'record.intrastat_import_time_series_id')
        ->where('record.organisation_id', $buyer->id)
        ->get(['series.tariff_code', 'record.period', 'record.quantity', 'record.value_org_currency', 'record.weight', 'record.supplier_deliveries_count', 'record.invoices_count'])
        ->map(fn ($row) => (array) $row)->all();
    $aeat    = fn (string $dates) => \App\Actions\Accounting\Reports\Intrastat\ExportIntrastatArrivalsAeat::make()->handle($buyer, ['between' => ['from' => $dates]]);

    $process();
    expect($records())->toBe([['tariff_code' => '3307410000', 'period' => '2026-01-26', 'quantity' => '38.00', 'value_org_currency' => '95.00', 'weight' => 4560, 'supplier_deliveries_count' => 1, 'invoices_count' => 1]])
        ->and($aeat('20260101-20260131')['lines'])->toBe(['SK;29;DAP;11;3;;33074100;IN;1;3,8;;95,00;95,00;'])
        ->and($aeat('20260101-20260131')['errors'])->toBe([])
        ->and($aeat('20260201-20260228')['lines'])->toBe([])
        ->and($aeat('20260101-20260228')['errors'])->toHaveCount(1)
        ->and($aeat('2026-01-01')['errors'])->toHaveCount(1)
        ->and($aeat('20260101-202601')['lines'])->toBe([]);

    $this->actingAs($this->adminGuest->getUser())
        ->get(route('grp.org.reports.intrastat.imports.export-aeat', ['organisation' => $buyer->slug, 'between' => ['from' => '20260101-20260131'], 'check' => 1]))
        ->assertOk()->assertJson(['errors' => [], 'rows' => 2]);
    $download = $this->get(route('grp.org.reports.intrastat.imports.export-aeat', ['organisation' => $buyer->slug, 'between' => ['from' => '20260101-20260131']]))->assertOk();
    expect($download->headers->get('content-disposition'))->toContain('intrastat_aeat_arrivals_');

    Queue::fake();
    \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords::dispatchForStockDelivery(\App\Models\GoodsIn\StockDelivery::find($deliveryId));
    Queue::assertPushed(\App\Jobs\BoundedUniqueUntilProcessingJobDecorator::class, count(\App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::cases()));

    $uniqueId = fn (string $date) => \App\Actions\Accounting\Reports\IntrastatImportTimeSeries\ProcessIntrastatImportTimeSeriesRecords::make()->getJobUniqueId($buyer->id, \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::YEARLY, $date, $date);
    expect($uniqueId('2026-10-19'))->toBe($uniqueId('2026-10-28'));

    DB::table('stock_delivery_items')->where('stock_delivery_id', $deliveryId)->update(['state' => 'received']);
    expect($aeat('20260101-20260131')['errors'])->toBe(["PO1 ($invoiceReference)New: 2 items received but not checked yet"]);
    DB::table('stock_delivery_items')->where('stock_delivery_id', $deliveryId)->update(['state' => 'placed']);

    DB::table('invoices')->where('id', $invoiceId)->update(['reference' => 'OTHER'.$invoiceId]);
    expect($aeat('20260101-20260131')['lines'])->toBe([])
        ->and($aeat('20260101-20260131')['summary'])->toBe(['no cost on the delivery and no partner invoice for it' => 2]);

    DB::table('stock_deliveries')->where('id', $deliveryId)->update(['state' => 'cancelled']);
    $process();
    expect($records())->toBe([]);
});

test('intrastat export redo works a year of dispatches at a time', function () {
    expect(\App\Actions\Accounting\Reports\IntrastatExportTimeSeries\RedoIntrastatExportTimeSeries::make()->yearSlices('2024-11-05', '2026-02-01'))->toBe([
        ['2024-11-05', '2024-12-31'],
        ['2025-01-01', '2025-12-31'],
        ['2026-01-01', '2026-02-01'],
    ]);
});

test('tariff codes table surfaces items with no tariff code or origin', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect($rows->total())->toBeGreaterThan(0)
        ->and((bool) $rows->first()->is_incomplete)->toBeTrue()
        ->and($rows->first()->tariff_code)->toBeNull()
        ->and(json_decode($rows->first()->offenders, true))->not->toBeEmpty();
});

test('UI dispatch hub pickers/packers live view', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.backlog', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]).'?tab=pickers');
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('pickers_current.data')
            ->has('packers_current.data')
            ->etc()
    );
});

test('UI dispatch reports accept date range and channel', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.reports', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]).'?between[date]=20260801-20260828&channel=wholesale');
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('pickers.data')
            ->has('packers.data')
            ->etc()
    );
});

test('UI orders at gate index', function () {
    $response = get(route('grp.org.warehouses.show.dispatching.gate', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]));
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/OrdersAtGate')
            ->has('data.data')
            ->etc()
    );
});

test('delivery note tariff codes use the organisation override for the national digits', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $tradeUnit                         = $deliveryNoteItem->orgStock->tradeUnits->first();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, [
        'tariff_code'       => '3304 99 0000',
        'origin_country_id' => $this->organisation->country_id,
    ]);
    \App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride::make()->action($tradeUnit, $this->organisation, $this->user, [
        'national_extension' => '9100',
        'reason'             => 'National customs classifies it differently',
    ]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    $row = $rows->firstWhere('tariff_code', '3304999100');
    expect($row)->not->toBeNull()
        ->and((bool) $row->is_incomplete)->toBeFalse();
});

test('delivery note tariff codes describe a code by its export name, falling back to the official heading (HELP-3823)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $tradeUnit                         = $deliveryNoteItem->orgStock->tradeUnits->first();

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, [
        'tariff_code'       => '3307 41 0000',
        'origin_country_id' => $this->organisation->country_id,
    ]);

    $heading = \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '330741'], ['section' => 'VI', 'level' => 6, 'description' => 'Agarbatti and other odoriferous preparations which operate by burning']);
    $named   = \App\Models\Helpers\TariffCode::firstOrCreate(['hs_code' => '3307410000'], ['section' => 'VI', 'level' => 10, 'description' => 'Agarbatti']);
    $named->update(['name' => 'Incense sticks for home fragrance', 'name_i8n' => ['sk' => 'Vonné tyčinky']]);
    $heading->update(['name' => null]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $row = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->firstWhere('tariff_code', '3307 41 0000');
    expect($row->description)->toBe('Incense sticks for home fragrance')
        ->and($row->description_sk)->toBe('Vonné tyčinky')
        ->and($row->description_es)->toBe('Incense sticks for home fragrance');

    $export = new \App\Exports\Dispatching\DeliveryNoteTariffCodesExport($deliveryNote, ['tariff_code', 'description'], 'sk');
    expect($export->array())->toContain(['3307 41 0000', 'Vonné tyčinky']);

    $named->update(['name' => null, 'name_i8n' => null]);
    expect(\App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->firstWhere('tariff_code', '3307 41 0000')->description)
        ->toBe($heading->description);
});

test('delivery note tariff codes leave out free lines such as gold reward gifts (HELP-5152)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $partCode                          = $deliveryNoteItem->orgStock->code;

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $parts = fn () => \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote)->getCollection()->pluck('parts')->implode(', ');

    DB::table('transactions')->where('id', $deliveryNoteItem->transaction_id)->update(['net_amount' => 12.5]);
    expect($parts())->toContain($partCode);

    DB::table('transactions')->where('id', $deliveryNoteItem->transaction_id)->update(['net_amount' => 0]);
    expect($parts())->not->toContain($partCode);
});

test('a two-part product splits its transaction amount between the parts by cost instead of counting it twice (HELP-3131)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();
    $transaction                       = $deliveryNoteItem->transaction;
    $transaction->update(['net_amount' => 40]);

    $pouchStock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $pouchStock    = UpdateStock::make()->action($pouchStock, ['state' => StockStateEnum::ACTIVE]);
    $pouchOrgStock = StoreOrgStock::make()->action($this->organisation, $pouchStock);
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $pouchOrgStock->id,
        'transaction_id'    => $transaction->id,
        'quantity_required' => 10,
    ]);

    $deliveryNoteItem->orgStock->update(['current_supplier_sku_cost' => 3, 'sku_commercial_value' => 9]);
    $pouchOrgStock->update(['current_supplier_sku_cost' => 1, 'sku_commercial_value' => 0]);

    foreach ([[$deliveryNoteItem->orgStock, '3304990000'], [$pouchOrgStock, '4202390010']] as [$orgStock, $tariffCode]) {
        \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($orgStock->tradeUnits->first(), [
            'tariff_code'       => $tariffCode,
            'origin_country_id' => $this->organisation->country_id,
        ]);
    }

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(30.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(10.0);

    $pouchOrgStock->update(['sku_commercial_value' => 1]);
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);
    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(36.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(4.0);

    $pouchOrgStock->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    $deliveryNoteItem->orgStock->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);
    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(20.0)
        ->and((float) $rows->firstWhere('tariff_code', '4202390010')->amount)->toBe(20.0);
});

test('a delivery note item with nothing required does not break the tariff codes page (HELP-3277)', function () {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($deliveryNoteItem->id)->delete();
    $deliveryNoteItem->transaction->update(['net_amount' => 40]);
    $deliveryNoteItem->update(['quantity_required' => 0]);
    $deliveryNoteItem->orgStock->update(['sku_commercial_value' => 9, 'current_supplier_sku_cost' => 3, 'sku_value' => 2]);

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($deliveryNoteItem->orgStock->tradeUnits->first(), [
        'tariff_code'       => '3304990000',
        'origin_country_id' => $this->organisation->country_id,
    ]);

    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    $rows = \App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNoteTariffCodes::run($deliveryNote);

    expect((float) $rows->firstWhere('tariff_code', '3304990000')->amount)->toBe(40.0);
});

test('EPR flow lines classify received stock deliveries and dispatched delivery notes by country, per trade unit with its packaging family', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EPR-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Jar '.Str::random(6), 'material' => 'Glass', 'material_id_code' => 'GL 70', 'material_category' => 'glass', 'weight_g' => 120, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update(['packaging_family_id' => $family->id]);

    $stock    = StoreStock::make()->action($this->group, Stock::factory()->definition());
    $orgStock = StoreOrgStock::make()->action($this->organisation, $stock);
    $orgStock->update(['packed_in' => 6]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 6]]);

    $homeCountryId    = $this->organisation->country_id;
    $foreignCountryId = \App\Models\Helpers\Country::whereKeyNot($homeCountryId)->orderBy('id')->value('id');

    $supplier    = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($this->group, \App\Models\SupplyChain\Supplier::factory()->definition());
    $supplier->address->update(['country_id' => $foreignCountryId]);
    $orgSupplier = \App\Models\Procurement\OrgSupplier::where('supplier_id', $supplier->id)->where('organisation_id', $this->organisation->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($this->organisation, $supplier);
    $stockDelivery     = \App\Actions\GoodsIn\StockDelivery\StoreStockDelivery::make()->action($orgSupplier, ['reference' => 'EPR-'.uniqid(), 'date' => '2001-03-01'], strict: false);
    $stockDeliveryItem = \App\Actions\GoodsIn\StockDeliveryItem\StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 30], strict: false);
    $stockDelivery->update(['state' => 'placed', 'received_at' => '2001-03-04 10:00:00']);
    $stockDeliveryItem->update(['state' => 'placed', 'unit_quantity_checked' => 30, 'unit_quantity_placed' => 30]);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'EPR'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => '2001-03-05',
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $deliveryNoteItem = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $this->order->transactions()->first()->id,
        'quantity_required' => 4,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-03-05 12:00:00', 'delivery_country_id' => $homeCountryId]);
    $deliveryNoteItem->update(['quantity_dispatched' => 4]);

    $build = fn () => \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'));
    $lines = fn () => \App\Models\Goods\EprFlowLine::where('organisation_id', $this->organisation->id)->whereBetween('date', ['2001-03-01', '2001-03-31'])->get();

    $build();
    $purchase = $lines()->firstWhere('source_type', 'StockDeliveryItem');
    $sale     = $lines()->firstWhere('source_type', 'DeliveryNoteItem');

    expect($lines())->toHaveCount(2)
        ->and($purchase->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::IMPORTED)
        ->and($purchase->source_id)->toBe($stockDeliveryItem->id)
        ->and($purchase->counterparty_country_id)->toBe($foreignCountryId)
        ->and($purchase->date->toDateString())->toBe('2001-03-04')
        ->and((float)$purchase->sko_quantity)->toBe(5.0)
        ->and((float)$purchase->quantity)->toBe(30.0)
        ->and($purchase->trade_unit_id)->toBe($tradeUnit->id)
        ->and($purchase->packaging_family_id)->toBe($family->id)
        ->and($sale->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::SOLD_DOMESTIC)
        ->and($sale->source_id)->toBe($deliveryNoteItem->id)
        ->and((float)$sale->sko_quantity)->toBe(4.0)
        ->and((float)$sale->quantity)->toBe(24.0);

    $ukReturn = fn (bool $countOwnBrandImports = false) => \App\Actions\Reports\GetUkPackagingReturn::run($this->organisation, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'), $countOwnBrandImports);

    expect($ukReturn()['lines'])->toBe([['activity' => 'IM', 'type' => 'HH', 'class' => 'P1', 'material' => 'GL', 'ram' => 'G', 'kg' => 3.6]])
        ->and($ukReturn()['submission_period'])->toBeNull()
        ->and(\App\Actions\Reports\GetUkPackagingReturn::make()->submissionPeriod(\Illuminate\Support\Carbon::parse('2026-07-01'), \Illuminate\Support\Carbon::parse('2026-12-31')))->toBe('2026-P4');

    $slovak = $this->organisation->replicate()->setRelation('country', \App\Models\Helpers\Country::where('code', 'SK')->firstOrFail());
    $slovak->id         = $this->organisation->id;
    $slovak->country_id = $slovak->country->id;
    $euReturn = \App\Actions\Reports\GetEuPackagingReturn::run($slovak, \Illuminate\Support\Carbon::parse('2001-03-01'), \Illuminate\Support\Carbon::parse('2001-03-31'));

    expect($euReturn['scheme'])->toBe('sk')
        ->and($euReturn['rows'])->toBe([['scheme_material' => 'Sklo', 'scheme_subcategory' => null, 'sales_kg' => 2.9, 'shipment_kg' => 0.0, 'inbound_kg' => 0.0, 'kg' => 2.9, 'previous_kg' => null, 'change' => null]])
        ->and($euReturn['domestic'])->toBeTrue()
        ->and(array_column($euReturn['schemes'], 'value'))->toBe(['sk', 'de', 'es', 'fr', 'it'])
        ->and(\App\Actions\Reports\ExportEuPackagingReturn::make()->handle($euReturn))->toBe([['2001-03-01', '2001-03-31', 'Sklo', null, 2.9, 0.0, 0.0, 2.9]])
        ->and(\App\Actions\Reports\GetEuPackagingReturn::make()->scheme($this->organisation->replicate()->setRelation('country', \App\Models\Helpers\Country::where('code', 'GB')->firstOrFail())))->toBeNull();

    $family->update(['brand_ownership' => \App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::OWN_BRAND]);
    $ownBrand = $ukReturn();

    expect($ownBrand['lines'])->toBe([['activity' => 'SO', 'type' => 'HH', 'class' => 'P1', 'material' => 'GL', 'ram' => 'G', 'kg' => 2.88]])
        ->and(collect($ownBrand['form'])->firstWhere('activity', 'SO')['cells']['GL']['kg'])->toEqual(3)
        ->and(collect($ukReturn(true)['lines'])->pluck('activity')->all())->toBe(['IM', 'SO'])
        ->and(\App\Actions\Reports\ExportUkPackagingReturn::make()->handle($this->organisation, $ownBrand))->toBe([[null, null, 'L', null, 'SO', 'HH', 'P1', 'GL', null, null, null, 3, null, null, 'G']]);

    expect($this->get(route('grp.org.reports.packaging.uk-return', [$this->organisation->slug, 'from' => '2001-03-01', 'to' => '2001-03-31']))->assertOk()->streamedContent())
        ->toBe(implode(',', \App\Actions\Reports\ExportUkPackagingReturn::COLUMNS)."\n,,L,,SO,HH,P1,GL,,,,3,,,G\n");

    $family->update(['is_product_itself' => true]);
    expect($ukReturn()['has_data'])->toBeFalse();
    $family->update(['is_product_itself' => false, 'brand_ownership' => \App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::UNKNOWN]);

    $deliveryNote->update(['delivery_country_id' => $foreignCountryId]);
    $supplier->address->update(['country_id' => $homeCountryId]);
    $build();

    expect($lines())->toHaveCount(2)
        ->and($lines()->firstWhere('source_type', 'DeliveryNoteItem')->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::EXPORTED)
        ->and($lines()->firstWhere('source_type', 'StockDeliveryItem')->activity)->toBe(\App\Enums\Goods\Packaging\EprActivityEnum::BOUGHT_DOMESTIC);

    $report = fn () => $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'completeness', 'from' => '2001-03-01', 'to' => '2001-03-31']));

    $tradeUnit->update(['gross_weight' => 300, 'net_weight' => 100]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Reports/PackagingReport')
        ->where('period', ['from' => '2001-03-01', 'to' => '2001-03-31'])
        ->where('completeness.has_data', true)
        ->where('completeness.summary.coverage', 100)
        ->where('completeness.rows', [])
        ->where('completeness.checks.0.key', 'legacy_top')
        ->where('completeness.checks.0.count', 0)
        ->where('completeness.checks.1.key', 'weight_mismatch')
        ->where('completeness.checks.1.count', 1)
        ->where('completeness.checks.1.rows.0.code', $orgStock->code)
        ->where('completeness.checks.1.rows.0.detail', 'Packaging 120 g, gross less net 200 g')
        ->where('completeness.checks.2.count', 0)
        ->where('completeness.checks.3.count', 0));

    $lid = \App\Models\Goods\PackagingComponent::create([
        'group_id' => $this->group->id, 'name' => 'Lid '.Str::random(6), 'packaging_level' => 'primary', 'material_category' => 'plastic', 'weight_g' => 5, 'signature' => sha1(Str::random()),
    ]);
    $family->components()->attach($lid->id, ['quantity' => 1, 'quantity_per_unit' => 1]);
    $family->update(['is_product_itself' => true]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('completeness.checks.2.key', 'plastic_without_polymer')
        ->where('completeness.checks.2.rows.0.detail', '5 g of plastic')
        ->where('completeness.checks.3.key', 'product_itself_not_glass')
        ->where('completeness.checks.3.rows.0.detail', 'plastic'));

    $family->components()->detach($lid->id);
    $family->update(['is_product_itself' => false]);

    $tradeUnit->update(['packaging_family_id' => null]);

    $report()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('completeness.summary.coverage', 0)
        ->where('completeness.summary.skos_by_status.no_packaging', 1)
        ->where('completeness.rows.0.code', $orgStock->code)
        ->where('completeness.rows.0.status', 'no_packaging')
        ->where('completeness.rows.0.trade_unit_slug', $tradeUnit->slug)
        ->where('completeness.rows.0.units_in', 5)
        ->where('completeness.rows.0.units_out', 4)
        ->where('completeness.rows.0.share', 100));
});

test('the UK packaging workbook loads as legacy packaging per trade unit, own brand by code prefix and glass of the Candles sheet left out', function () {
    $sko = function (string $code, int $units, ?string $tariff = null) {
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
        $orgStock  = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
        $orgStock->update(['code' => $code]);
        $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => $units]]);

        return $tradeUnit;
    };
    $prefix  = 'Lg'.Str::random(5);
    $bowl    = $sko("$prefix-01", 4);
    $candle  = $sko("X$prefix-02", 1);
    $nothing = $sko("X$prefix-03", 1);

    $book   = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet  = $book->getActiveSheet()->setTitle('Products');
    $sheet->fromArray([
        ['Sku', 'SKO description', 'Tariff code', 'SKO weight (Kg)', 'Units per SKO', 'Weight shown in website (Kg)', 'Locations', 'Plastic (G)', 'Glass (G)', 'Paper (G)', 'aluminium (G)', 'Steel (G)', 'Wood (G)', 'Other (G)'],
        ["$prefix-01", 'Bowls', '6912', null, 4, null, null, 8, 0, 100, 0, 0, 0, 0],
        ["X$prefix-02", 'Candle', null, null, 1, null, null, 0, 1000, 112, 0, 0, 0, 0],
        ["X$prefix-03", 'Nothing', null, null, 1, null, null, 0, 0, 0, 0, 0, 0, 0],
        ['NOT-IN-AIKU-'.$prefix, 'Missing', null, null, 1, null, null, 5, 0, 0, 0, 0, 0, 0],
    ]);
    $book->createSheet()->setTitle('AWA-Family')->fromArray([[$prefix]]);
    $book->createSheet()->setTitle('Candles')->fromArray([[mb_strtolower("X$prefix-0")]]);
    $path = tempnam(sys_get_temp_dir(), 'epr').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

    $stats = \App\Actions\Goods\Packaging\ImportLegacyUkPackaging::run($this->organisation, $path, true);
    unlink($path);

    $bowlFamily   = $bowl->refresh()->packagingFamily()->with('components')->first();
    $candleFamily = $candle->refresh()->packagingFamily()->with('components')->first();

    expect($stats['families'])->toBe(2)
        ->and($stats['no_weights'])->toBe(1)
        ->and($stats['candle_glass_removed'])->toBe(["X$prefix-02"])
        ->and($stats['sko_not_in_aiku'])->toBe(['NOT-IN-AIKU-'.$prefix])
        ->and($nothing->refresh()->packaging_family_id)->toBeNull()
        ->and($bowlFamily->source)->toBe(\App\Enums\Goods\Packaging\PackagingFamilySourceEnum::LEGACY_UK_2026)
        ->and($bowlFamily->brand_ownership)->toBe(\App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::OWN_BRAND)
        ->and($bowlFamily->components->mapWithKeys(fn ($component) => [$component->material_category->value => (float)$component->weight_g])->sortKeys()->all())->toBe(['paper_cardboard' => 25.0, 'plastic' => 2.0])
        ->and($candleFamily->brand_ownership)->toBe(\App\Enums\Goods\Packaging\PackagingBrandOwnershipEnum::UNBRANDED)
        ->and($candleFamily->components->map(fn ($component) => [$component->material_category->value, (float)$component->weight_g])->all())->toBe([['paper_cardboard', 112.0]]);

    \App\Actions\Goods\Packaging\ImportLegacyUkPackaging::make()->handle($this->organisation, (function () use ($book) {
        $path = tempnam(sys_get_temp_dir(), 'epr').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return $path;
    })(), true);

    expect($bowl->refresh()->packaging_family_id)->toBe($bowlFamily->id)
        ->and($bowlFamily->components()->count())->toBe(2);
});

test('shipment packaging is reported as used and lines added by hand join the UK return', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $orgStock  = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->update(['code' => 'Box'.Str::random(6)]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $this->post(route('grp.models.shipment_packaging.store', $this->organisation->id), ['code' => strtoupper($orgStock->code), 'material_category' => 'paper_cardboard', 'weight_g' => 400])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.shipment_packaging.store', $this->organisation->id), ['code' => 'NO-SUCH-'.Str::random(6), 'material_category' => 'paper_cardboard', 'weight_g' => 400])
        ->assertSessionHasErrors('code');

    $component = $tradeUnit->refresh()->packagingFamily->components()->sole();
    expect($orgStock->refresh()->is_shipment_packaging)->toBeTrue()
        ->and($component->packaging_level)->toBe(\App\Enums\Goods\Packaging\PackagingLevelEnum::SERVICE)
        ->and((float)$component->weight_g)->toBe(400.0);

    foreach ([['consumption', 'out', -50], ['return-consumption', 'in', 5]] as [$type, $flow, $quantity]) {
        DB::table('org_stock_movements')->insert([
            'group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'warehouse_id' => $this->warehouse->id, 'org_stock_id' => $orgStock->id,
            'date' => '2001-04-10 10:00:00', 'class' => 'movement', 'type' => $type, 'flow' => $flow, 'quantity' => $quantity, 'org_amount' => 0, 'grp_amount' => 0, 'data' => '{}',
        ]);
    }

    $from   = \Illuminate\Support\Carbon::parse('2001-04-01');
    $to     = \Illuminate\Support\Carbon::parse('2001-04-30');
    $built  = \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);
    $return = fn () => \App\Actions\Reports\GetUkPackagingReturn::run($this->organisation, $from, $to);

    expect($built['shipment_packaging'])->toBe(2)
        ->and($return()['lines'])->toBe([['activity' => 'PF', 'type' => 'HH', 'class' => 'P3', 'material' => 'PC', 'ram' => 'G', 'kg' => 18.0]])
        ->and(\App\Actions\Reports\GetEprShipmentPackaging::run($this->organisation, $from, $to))->toMatchArray([['id' => $orgStock->id, 'code' => $orgStock->code, 'name' => $orgStock->name, 'material_category' => 'paper_cardboard', 'weight_g' => 400.0, 'used' => 45.0, 'kg' => 18.0]]);

    $this->post(route('grp.models.epr_manual_line.store', $this->organisation->id), [
        'date_from' => '2001-04-01', 'date_to' => '2001-04-30', 'activity' => 'IM', 'packaging_type' => 'NH', 'packaging_class' => 'P2',
        'material_category' => 'paper_cardboard', 'kg' => 100, 'notes' => '2 x 40HC',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.epr_manual_line.store', $this->organisation->id), ['date_from' => '2001-04-30', 'date_to' => '2001-04-01', 'activity' => 'XX', 'packaging_type' => 'HH', 'packaging_class' => 'P1', 'material_category' => 'glass', 'kg' => -1])
        ->assertSessionHasErrors(['date_to', 'activity', 'kg']);

    $withManual = $return();
    expect(collect($withManual['lines'])->firstWhere('activity', 'IM'))->toMatchArray(['type' => 'NH', 'class' => 'P2', 'material' => 'PC', 'ram' => null, 'kg' => 100.0])
        ->and($withManual['manual_lines'])->toHaveCount(1)
        ->and($withManual['manual_lines'][0]['notes'])->toBe('2 x 40HC');

    $this->delete(route('grp.models.epr_manual_line.delete', [$this->organisation->id, $withManual['manual_lines'][0]['id']]))->assertRedirect();
    $this->delete(route('grp.models.shipment_packaging.delete', [$this->organisation->id, $orgStock->id]))->assertRedirect();

    expect($return()['manual_lines'])->toBe([])
        ->and($orgStock->refresh()->is_shipment_packaging)->toBeFalse()
        ->and($return()['lines'])->toBe([]);
});

test('distance selling scheme returns count consumer parcels, the exposure tab flags unregistered countries and a frozen return keeps its SKO lines', function () {
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EPX-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Bottle '.Str::random(6), 'material' => 'Glass', 'material_id_code' => 'GL 70', 'material_category' => 'glass', 'weight_g' => 100, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update(['packaging_family_id' => $family->id]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->update(['code' => 'EPX'.Str::random(6)]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $scheme  = $this->organisation->country->code === 'DE' ? \App\Enums\Goods\Packaging\EprSchemeEnum::FR : \App\Enums\Goods\Packaging\EprSchemeEnum::DE;
    $foreign = \App\Models\Helpers\Country::where('code', $scheme->countryCode())->firstOrFail();

    $dispatch = function (int $countryId, string $shopType, int $quantity) use ($orgStock) {
        $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
            'reference'        => 'EPX'.Str::random(6),
            'state'            => DeliveryNoteStateEnum::UNASSIGNED,
            'email'            => 'test@email.com',
            'phone'            => '+62081353890000',
            'date'             => '2001-05-05',
            'delivery_address' => new Address(Address::factory()->definition()),
            'warehouse_id'     => $this->warehouse->id,
        ]);
        $item = StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $this->order->transactions()->first()->id,
            'quantity_required' => $quantity,
        ]);
        $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-05-05 12:00:00', 'delivery_country_id' => $countryId, 'shop_type' => $shopType]);
        $item->update(['quantity_dispatched' => $quantity]);
    };
    $dispatch($foreign->id, 'dropshipping', 3);
    $dispatch($foreign->id, 'b2b', 5);
    $dispatch($this->organisation->country_id, 'b2b', 2);

    $from = \Illuminate\Support\Carbon::parse('2001-05-01');
    $to   = \Illuminate\Support\Carbon::parse('2001-05-31');
    \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);

    $return = \App\Actions\Reports\GetEuPackagingReturn::run($this->organisation, $from, $to, $scheme);
    expect($return['scheme'])->toBe($scheme->value)
        ->and($return['domestic'])->toBeFalse()
        ->and($return['kg'])->toEqual(0.3)
        ->and($return['trade_kg'])->toEqual(0.5)
        ->and($return['units'])->toEqual(3)
        ->and($return['rows'][0]['scheme_material'])->toBe(\App\Models\Goods\EprMaterialMapping::resolve($scheme, \App\Enums\Goods\Packaging\PackagingMaterialCategoryEnum::GLASS)->scheme_material)
        ->and(\App\Models\Goods\EprMaterialMapping::resolve(\App\Enums\Goods\Packaging\EprSchemeEnum::IT, \App\Enums\Goods\Packaging\PackagingMaterialCategoryEnum::PLASTIC, \App\Enums\Goods\Packaging\PackagingPolymerEnum::BIO)->scheme_material)->toBe('Plastica biodegradabile e compostabile');

    $exposure = fn () => \App\Actions\Reports\GetEprExposure::run($this->organisation->refresh(), $from, $to);
    $abroad   = fn () => collect($exposure()['countries'])->firstWhere('code', $foreign->code);

    expect($exposure()['countries'][0]['own'])->toBeTrue()
        ->and($exposure()['countries'][0]['kg'])->toEqual(0.2)
        ->and($abroad())->toMatchArray(['consumer_kg' => 0.3, 'trade_kg' => 0.5, 'kg' => 0.8, 'has_scheme' => true, 'unregistered' => true, 'months' => ['2001-05' => 0.8]])
        ->and($exposure()['abroad_consumer_kg'])->toEqual(0.3);

    $this->post(route('grp.models.epr_registration.update', $this->organisation->id), ['country_code' => $foreign->code, 'registration_number' => 'DE123', 'scheme_operator' => 'Op'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('grp.models.epr_registration.update', $this->organisation->id), ['country_code' => 'US', 'registration_number' => 'X'])->assertSessionHasErrors('country_code');
    expect($abroad()['unregistered'])->toBeFalse()
        ->and($abroad()['registration']['registration_number'])->toBe('DE123');

    $this->post(route('grp.models.epr_snapshot.store', $this->organisation->id), ['scheme' => $scheme->value, 'date_from' => '2001-05-01', 'date_to' => '2001-05-31', 'notes' => 'Submitted'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $snapshot = \App\Models\Goods\EprSnapshot::where('organisation_id', $this->organisation->id)->latest('id')->firstOrFail();

    expect((float)$snapshot->kg)->toBe(0.3)
        ->and($snapshot->lines()->orderBy('channel')->get()->map(fn ($line) => [$line->channel, $line->org_stock_code, (float)$line->weight_g, (float)$line->units, (float)$line->kg])->all())
        ->toBe([['consumer', $orgStock->code, 100.0, 3.0, 0.3], ['trade', $orgStock->code, 100.0, 5.0, 0.5]]);

    $family->components()->first()->update(['weight_g' => 999]);
    expect($this->get(route('grp.org.reports.packaging.snapshot', [$this->organisation->slug, $snapshot->id, 'part' => 'return']))->assertOk()->streamedContent())
        ->toContain('2001-05-01,2001-05-31,')
        ->toContain(',0.3,0,0,0.3')
        ->and($this->get(route('grp.org.reports.packaging.snapshot', [$this->organisation->slug, $snapshot->id]))->assertOk()->streamedContent())
        ->toStartWith(implode(',', \App\Actions\Reports\ExportEprSnapshot::LINE_COLUMNS))
        ->toContain($orgStock->code.',');

    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'snapshots']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('snapshots.0.id', $snapshot->id)
            ->where('snapshots.0.notes', 'Submitted')
            ->where('snapshots.0.lines', 2));
    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'eu_return', 'scheme' => $scheme->value, 'from' => '2001-05-01', 'to' => '2001-05-31']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('scheme', $scheme->value)->where('eu_return.trade_kg', 5));
});

test('monthly compliance report splits packaging, non-packaging, battery and electronics kg of goods sold into EU and non-EU countries', function () {
    $china     = \App\Models\Helpers\Country::where('code', 'CN')->firstOrFail();
    $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, \App\Models\Goods\TradeUnit::factory()->definition());
    $family    = \App\Actions\Goods\Packaging\StorePackagingFamilyFromComponents::run($this->group, 'EMC-'.Str::random(6), null, [
        ['packaging_level' => 'primary', 'name' => 'Box '.Str::random(6), 'material' => 'Paper', 'material_id_code' => 'PAP 21', 'material_category' => 'paper_cardboard', 'weight_g' => 100, 'quantity' => 1, 'quantity_per_unit' => 1],
    ]);
    $tradeUnit->update([
        'packaging_family_id' => $family->id,
        'origin_country_id'   => $china->id,
        'gross_weight'        => 200,
        'compliance'          => ['non_packaging_materials' => ['paper' => 5, 'pe' => 5], 'batteries' => ['type' => 'li'], 'electronics' => ['category' => '5.12.2']],
    ]);
    $orgStock = StoreOrgStock::make()->action($this->organisation, StoreStock::make()->action($this->group, Stock::factory()->definition()));
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'EMC'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => '2001-06-05',
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $item = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => $orgStock->id,
        'transaction_id'    => $this->order->transactions()->first()->id,
        'quantity_required' => 4,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => '2001-06-05 12:00:00', 'delivery_country_id' => $this->organisation->country_id, 'shop_type' => 'b2b']);
    $item->update(['quantity_dispatched' => 4]);

    $from = \Illuminate\Support\Carbon::parse('2001-06-01');
    $to   = \Illuminate\Support\Carbon::parse('2001-06-30');
    \App\Actions\Goods\Packaging\BuildEprFlowLines::run($this->organisation, $from, $to);

    $tiers = fn (string $flow, string $countryBy) => collect(\App\Actions\Reports\GetEprMonthlyCompliance::run($this->organisation, $from, $to, $flow, $countryBy)['months'][0]['tiers'] ?? [])->keyBy('tier');

    $byOrigin = $tiers('sold', 'origin');
    expect($byOrigin['packaging'])->toMatchArray(['eu' => 0.0, 'non_eu' => 0.4, 'unknown' => 0.0])
        ->and($byOrigin['non_packaging']['non_eu'])->toEqual(0.04)
        ->and($byOrigin['batteries']['non_eu'])->toEqual(0.8)
        ->and($byOrigin['electronics']['non_eu'])->toEqual(0.8)
        ->and($tiers('sold', 'supplier')['batteries']['unknown'])->toEqual(0.8)
        ->and($tiers('received', 'origin'))->toBeEmpty();

    $category = fn (string $tier, string $key) => collect($byOrigin[$tier]['categories'])->keyBy('category')[$key]['non_eu'];
    expect($category('packaging', 'paper_cardboard'))->toEqual(0.4)
        ->and($category('packaging', 'glass'))->toEqual(0.0)
        ->and(collect($byOrigin['packaging']['categories'])->pluck('category')->all())->toBe(array_keys(\App\Actions\Reports\GetEprMonthlyCompliance::categories()['packaging']))
        ->and($category('non_packaging', 'paper'))->toEqual(0.02)
        ->and($category('non_packaging', 'pe'))->toEqual(0.02)
        ->and($category('batteries', 'li'))->toEqual(0.8)
        ->and($category('batteries', 'znc'))->toEqual(0.0)
        ->and($category('electronics', '5.12.2'))->toEqual(0.8);

    $tradeUnit->update(['origin_country_id' => \App\Models\Helpers\Country::where('code', 'DE')->value('id')]);
    expect($tiers('sold', 'origin')['packaging'])->toMatchArray(['eu' => 0.4, 'non_eu' => 0.0, 'unknown' => 0.0]);

    $this->get(route('grp.org.reports.packaging', [$this->organisation->slug, 'tab' => 'compliance', 'from' => '2001-06-01', 'to' => '2001-06-30', 'country_by' => 'supplier']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('compliance.country_by', 'supplier')->where('compliance.months.0.month', '2001-06'));
});

test('a consolidated delivery note to a partner takes packed and finalised notes, makes frozen customs invoices per split once every note is invoiced, dispatches them together and can be voided (HELP-4482)', function () {
    $partnerCode  = 'PSHIP'.random_int(100, 999);
    $partner      = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        'code' => $partnerCode,
        'name' => $partnerCode,
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $orgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $partner->id],
        ['status' => true],
    );
    $orgPartner->update(['split_cosmetics' => true]);

    $partnerCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    $partnerCustomer->update(['as_organisation_id' => $partner->id]);

    $notes = collect([0, 1])->map(function (int $index) use ($partnerCustomer) {
        [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
        $deliveryNote->update(['customer_id' => $partnerCustomer->id]);
        $deliveryNote->setRelation('customer', $partnerCustomer);
        $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKED]);
        $deliveryNoteItem->update(['quantity_packed' => 7]);
        $deliveryNoteItem->orgStock->stock->update(['is_cosmetic' => $index === 1]);
        \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($deliveryNoteItem->orgStock->tradeUnits->first(), [
            'tariff_code'       => $index === 1 ? '3304 99 0000' : '3301 29 4900',
            'origin_country_id' => $this->organisation->country_id,
        ]);

        return $deliveryNote;
    });
    $noteIds = $notes->pluck('id')->all();
    $packedItem = $notes->first()->deliveryNoteItems()->first();
    $packedItem->replicate(['has_waiting_warehouse', 'has_waiting_crm'])->fill([
        'org_stock_id'      => $notes->last()->deliveryNoteItems()->first()->org_stock_id,
        'quantity_required' => 0,
        'quantity_picked'   => 0,
        'quantity_packed'   => 0,
    ])->save();
    \App\Models\Inventory\OrgStock::whereIn('id', $notes->map(fn ($note) => $note->deliveryNoteItems()->first()->org_stock_id))
        ->update(['sku_commercial_value' => 0, 'current_supplier_sku_cost' => 0, 'sku_value' => 0]);
    DB::table('model_has_trade_units')->where('model_type', 'OrgStock')->where('model_id', $notes->last()->deliveryNoteItems()->first()->org_stock_id)->update(['quantity' => 10]);
    $orgPartner->update(['customer_id' => \App\Models\CRM\Customer::query()->whereNotIn('id', $notes->pluck('customer_id'))->value('id')]);

    $invoiceFor = function ($note) {
        $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($note->orders()->first(), \App\Models\Accounting\Invoice::factory()->definition());
        $invoice->update(['in_process' => false, 'date' => now()]);

        return $invoice;
    };
    $firstInvoice = $invoiceFor($notes->first());
    $notes->first()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $references   = $notes->pluck('reference')->all();
    $prefix       = strtoupper(substr($this->organisation->code, 0, 3).$partnerCode);
    $warehouseRoute = [$this->organisation->slug, $this->warehouse->slug];

    expect(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner, $this->warehouse)->pluck('delivery_notes.id')->all())
        ->toEqualCanonicalizing($noteIds);

    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.create', [...$warehouseRoute, $orgPartner->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/CreatePartnerShipment')
            ->where('defaults.next_reference', $prefix.'-C0001')
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($noteIds)->sort()->values()->all()
                && collect($rows)->firstWhere('id', $noteIds[1])['is_invoiced'] === false
                && collect($rows)->firstWhere('id', $noteIds[0])['invoice'] === $firstInvoice->reference));

    $user = $this->adminGuest->getUser();
    $user->update(['can_use_mcp' => true, 'can_use_mcp_procurement' => false]);
    $truckTool = fn (array $arguments) => \App\Mcp\Servers\AikuServer::actingAs($user)->tool(\App\Mcp\Tools\PartnerCustomsInvoiceTool::class, [
        'organisation' => $this->organisation->slug,
        'partner'      => $partnerCode,
        ...$arguments,
    ]);
    $orgPartner->serialReferences()->firstOrCreate(['model' => \App\Enums\Helpers\SerialReference\SerialReferenceModelEnum::CUSTOMS_INVOICE], ['organisation_id' => $orgPartner->organisation_id, 'format' => $prefix.'%04d'])->update(['serial' => 74]);
    $truckTool(['delivery_notes' => $references])
        ->assertOk()
        ->assertSee(['"label":"Cosmetics"', '"label":"Non cosmetics"', '"not_found":[]', '"next_consolidated":"'.$prefix.'-C0001"', '"next_customs_invoice":"'.$prefix.'0075"', '"waiting_for_invoices":["'.$references[1].'"]']);
    $creation = [
        'delivery_notes' => $references,
        'date'           => '2026-11-03',
        'number_pallets' => 10,
        'create'         => true,
        'request_text'   => 'put these on a truck',
    ];
    $truckTool($creation)->assertHasErrors(['not enabled']);
    $user->update(['can_use_mcp_procurement' => true]);
    $truckTool($creation)->assertOk()->assertSee(['"consolidated":"'.$prefix.'-C0001"', '"waiting_for_invoices":["'.$references[1].' (Packed)"]', '"customs_invoices":[]']);

    $truck      = \App\Models\Dispatching\PartnerShipment::where('org_partner_id', $orgPartner->id)->sole();
    $truckRoute = [...$warehouseRoute, $truck->id];
    expect($truck->warehouse_id)->toBe($this->warehouse->id)
        ->and($truck->deliveryNotes()->pluck('delivery_notes.id')->all())->toEqualCanonicalizing($noteIds)
        ->and(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner)->exists())->toBeFalse()
        ->and(fn () => \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$noteIds[0]], 'date' => '2026-11-04']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasErrors('dispatch');
    expect($truck->refresh()->customsInvoices()->exists())->toBeFalse();

    $secondInvoice = $invoiceFor($notes->last());
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');
    $notes->last()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasNoErrors();
    $truck->refresh();
    $cosmeticInvoice = $truck->customsInvoices()->where('split', 'cosmetic')->sole();
    expect($truck->customs_invoiced_at)->not->toBeNull()
        ->and($truck->customsInvoices()->pluck('reference', 'split')->all())->toBe(['main' => $prefix.'0075', 'cosmetic' => $prefix.'0076'])
        ->and($truck->data['invoices'])->toEqualCanonicalizing([$firstInvoice->reference, $secondInvoice->reference])
        ->and($truck->data['delivery_notes'])->toEqualCanonicalizing($references)
        ->and(fn () => $truck->invoices()->attach($firstInvoice->id))->toThrow(\Illuminate\Database\QueryException::class);
    $this->post(route('grp.org.warehouses.show.dispatching.partner_shipments.customs', $truckRoute))->assertSessionHasErrors('customs');

    $lines = \App\Actions\Dispatching\PartnerShipment\GetPartnerShipmentCustomsLines::make()->handle($orgPartner, $noteIds);
    expect($lines->get('main')->pluck('tariff_code')->all())->toBe(['3301 29 4900'])
        ->and((float) $lines->get('main')->first()->units)->toBe(7.0)
        ->and((float) $lines->get('main')->first()->amount)->toBe(round((float) $packedItem->transaction->net_amount, 2))
        ->and((float) $lines->get('cosmetic')->first()->amount)->toBe(round((float) $notes->last()->deliveryNoteItems()->first()->transaction->net_amount, 2));

    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.index', $warehouseRoute))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/PartnerShipments')
            ->where('data.data', fn ($rows) => collect($rows)->where('reference', $prefix.'-C0001')->where('number_delivery_notes', 2)->count() === 1
                && collect(collect($rows)->firstWhere('reference', $prefix.'-C0001')['customs_invoices'])->pluck('reference')->all() === [$prefix.'0075', $prefix.'0076']));
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.show', $truckRoute))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Dispatching/PartnerShipment')
            ->where('truck.state', 'customs_ready')
            ->where('waiting', [])
            ->has('customsInvoices', 2)
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($noteIds)->sort()->values()->all()));
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $cosmeticInvoice->id]))
        ->assertOk()
        ->assertDownload($prefix.'0076.xlsx');
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', $truckRoute))
        ->assertOk()
        ->assertDownload($prefix.'-C0001.xlsx');
    $packingList = (new \App\Exports\Dispatching\PartnerShipmentPackingListExport($truck))->array();
    $sections    = collect($packingList)->filter(fn (array $row) => count($row) === 1)->pluck(0)->values()->all();
    expect(collect($packingList)->pluck(0)->all())->toContain(...$references)
        ->and(collect($packingList)->firstWhere(0, $references[1])[1])->toBe($secondInvoice->reference)
        ->and($sections)->toBe(['NON COSMETICS', 'COSMETICS'])
        ->and(collect($packingList)->first(fn (array $row) => ($row[1] ?? null) === $notes->last()->deliveryNoteItems()->first()->orgStock->code && count($row) === 5)[3])->toBe(7.0);
    foreach ([
        route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', [...$truckRoute, 'format' => 'pdf']),
        route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $cosmeticInvoice->id, 'format' => 'pdf']),
    ] as $pdfUrl) {
        $pdfResponse = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(substr($pdfResponse->getContent(), 0, 4))->toBe('%PDF');
    }

    $rows     = (new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice))->array();
    $headings = collect($rows)->first(fn (array $row) => ($row[0] ?? null) === 'Product references');
    $lineRow  = collect($rows)->first(fn (array $row) => in_array('3304 99 0000', $row, true));
    expect($rows[0][6])->toBe($prefix.'0076')
        ->and($rows[3][1])->toStartWith($notes->first()->customer->company_name ?: $partner->name)
        ->and($lineRow[array_search('Units', $headings, true)])->toBe(7.0)
        ->and(collect($rows)->contains(fn (array $row) => in_array('3301 29 4900', $row, true)))->toBeFalse();

    $notes->last()->deliveryNoteItems()->first()->orgStock->stock->update(['is_cosmetic' => false]);
    $notes->first()->shop->update(['identity_document_number' => 'CHANGED-'.$partnerCode]);
    $notes->first()->deliveryNoteItems()->first()->update(['quantity_packed' => 99]);
    $orgPartner->update(['split_cosmetics' => false]);
    app()->setLocale('es');
    expect((new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice->refresh()))->array())->toBe($rows);
    app()->setLocale('en');

    $change = \App\Models\SysAdmin\McpChange::where('type', \App\Enums\SysAdmin\McpChange\McpChangeTypeEnum::CUSTOMS_INVOICE)->latest('id')->firstOrFail();
    expect($change->data['after_text'])->toContain($prefix.'-C0001')
        ->and(fn () => \App\Actions\SysAdmin\McpChange\RevertMcpChange::make()->handle($change, $user))->toThrow(\Illuminate\Validation\ValidationException::class);

    $notes->last()->update(['state' => DeliveryNoteStateEnum::CANCELLED]);
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasErrors('dispatch');
    expect($truck->refresh()->dispatched_at)->toBeNull()
        ->and($notes->last()->refresh()->state)->toBe(DeliveryNoteStateEnum::CANCELLED);
    $notes->last()->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $otherWarehouse = \App\Models\Inventory\Warehouse::where('id', '!=', $this->warehouse->id)->first();
    if ($otherWarehouse) {
        $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', [$this->organisation->slug, $otherWarehouse->slug, $truck->id]))->assertNotFound();
    }
    $foreignWarehouse = \App\Models\Inventory\Warehouse::where('organisation_id', '!=', $this->organisation->id)->first();
    if ($foreignWarehouse) {
        $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.index', [$this->organisation->slug, $foreignWarehouse->slug]))->assertNotFound();
    }
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', $truckRoute))->assertSessionHasNoErrors();
    expect($truck->refresh()->dispatched_at)->not->toBeNull()
        ->and(DeliveryNote::whereIn('id', $noteIds)->pluck('state')->unique()->all())->toEqual([DeliveryNoteStateEnum::DISPATCHED]);

    expect(fn () => \App\Actions\Dispatching\DeliveryNote\UndispatchDeliveryNote::make()->handle($notes->first()->refresh()))
        ->toThrow(\Illuminate\Validation\ValidationException::class, $prefix.'-C0001');
    expect($notes->first()->refresh()->state)->toBe(DeliveryNoteStateEnum::DISPATCHED);

    $voidRoute = route('grp.org.warehouses.show.dispatching.partner_shipments.void', $truckRoute);
    $this->patch($voidRoute, ['void_reason' => ''])->assertSessionHasErrors('void_reason');
    $this->patch($voidRoute, ['void_reason' => 'wrong notes on the truck'])->assertSessionHasNoErrors();
    $truck->refresh();
    expect($truck->voided_at)->not->toBeNull()
        ->and($truck->voided_by_user_id)->toBe($user->id)
        ->and($truck->deliveryNotes()->exists())->toBeFalse()
        ->and($truck->invoices()->exists())->toBeFalse()
        ->and($truck->customsInvoices()->count())->toBe(2)
        ->and((new \App\Exports\Dispatching\PartnerShipmentCustomsInvoiceExport($cosmeticInvoice->refresh()))->array()[0][0])->toStartWith('VOID')
        ->and(\App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::eligibleDeliveryNotesQuery($orgPartner, $this->warehouse)->pluck('delivery_notes.id')->all())->toEqualCanonicalizing($noteIds);
    $this->patch($voidRoute, ['void_reason' => 'again'])->assertSessionHasErrors('void_reason');

    $secondTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => $noteIds, 'date' => '2026-11-05']);
    \App\Actions\Dispatching\PartnerShipment\StorePartnerCustomsInvoices::make()->handle($secondTruck);
    expect($secondTruck->reference)->toBe($prefix.'-C0002')
        ->and($secondTruck->customsInvoices()->pluck('reference')->all())->toBe([$prefix.'0077']);

    \App\Actions\Dispatching\PartnerShipment\VoidPartnerShipment::make()->handle($secondTruck, $user, 'test list flow');
    $this->get(route('grp.org.warehouses.show.dispatching.dispatched.delivery-notes.shop', [...$warehouseRoute, 'partners']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('truck', null));
    $putOnRoute = route('grp.org.warehouses.show.dispatching.partner_shipments.put_on', $warehouseRoute);
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[0]]])->assertRedirect();
    $listTruck = \App\Models\Dispatching\PartnerShipment::where('org_partner_id', $orgPartner->id)->latest('id')->first();
    expect($listTruck->reference)->toBe($prefix.'-C0003')
        ->and($listTruck->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$noteIds[0]]);
    DeliveryNote::whereIn('id', $noteIds)->update(['state' => DeliveryNoteStateEnum::FINALISED]);
    $this->get(route('grp.org.warehouses.show.dispatching.finalised.delivery-notes.shop', [...$warehouseRoute, 'partners']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('truck.trucks', fn ($trucks) => collect($trucks)->pluck('id')->contains($listTruck->id))
            ->where('data.data', fn ($rows) => collect($rows)->pluck('id')->intersect($noteIds)->count() === 2));
    $this->get(route('grp.org.warehouses.show.dispatching.finalised.delivery-notes.shop', [...$warehouseRoute, 'b2b']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->pluck('id')->intersect($noteIds)->isEmpty()));
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[1]], 'partner_shipment_id' => $listTruck->id])->assertRedirect();
    expect($listTruck->deliveryNotes()->pluck('delivery_notes.id')->sort()->values()->all())->toBe(collect($noteIds)->sort()->values()->all());
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[1]], 'partner_shipment_id' => $listTruck->id])->assertSessionHasErrors('delivery_note_ids');
    \App\Actions\Dispatching\PartnerShipment\StorePartnerCustomsInvoices::make()->handle($listTruck);
    $this->post($putOnRoute, ['delivery_note_ids' => [$noteIds[0]], 'partner_shipment_id' => $listTruck->id])->assertSessionHasErrors('partner_shipment_id');

    $otherCode    = 'PSHOX'.random_int(100, 999);
    $otherPartner = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        'code' => $otherCode,
        'name' => $otherCode,
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    $otherOrgPartner = \App\Models\Procurement\OrgPartner::firstOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $this->organisation->id, 'partner_id' => $otherPartner->id],
        ['status' => true],
    );
    $otherCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    $otherCustomer->update(['as_organisation_id' => $otherPartner->id]);
    [$otherNote] = handlingDeliveryNoteWithPicking($this);
    $otherNote->update(['customer_id' => $otherCustomer->id, 'state' => DeliveryNoteStateEnum::PACKED]);
    [$ownNote] = handlingDeliveryNoteWithPicking($this);
    $ownNote->update(['customer_id' => $partnerCustomer->id, 'state' => DeliveryNoteStateEnum::PACKED]);
    $trucksBefore = \App\Models\Dispatching\PartnerShipment::count();

    $this->post($putOnRoute, ['delivery_note_ids' => [$ownNote->id, $otherNote->id]])->assertSessionHasErrors('delivery_note_ids');
    expect(fn () => \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$ownNote->id, $otherNote->id], 'date' => '2026-11-06']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    $otherTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $otherOrgPartner, ['delivery_note_ids' => [$otherNote->id], 'date' => '2026-11-06']);
    $this->post($putOnRoute, ['delivery_note_ids' => [$ownNote->id], 'partner_shipment_id' => $otherTruck->id])->assertSessionHasErrors('partner_shipment_id');
    expect(\App\Models\Dispatching\PartnerShipment::count())->toBe($trucksBefore + 1)
        ->and($otherTruck->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$otherNote->id]);
    $listNotes = \App\Actions\Dispatching\PartnerShipment\PutDeliveryNotesOnPartnerShipment::listOptions($this->warehouse, 'packed', 'partners', true, [$ownNote->id, $otherNote->id])['notes'];
    expect($listNotes[$otherNote->id])->toBe([
        'reference' => $otherNote->reference,
        'partner'   => $otherCode,
        'truck'     => $otherTruck->reference,
        'truck_url' => route('grp.org.warehouses.show.dispatching.partner_shipments.show', [...$warehouseRoute, $otherTruck->id]),
    ])
        ->and($listNotes[$ownNote->id])->toBe(['reference' => $ownNote->reference, 'partner' => $partnerCode, 'truck' => null, 'truck_url' => null]);

    $orgPartner->update(['goods_out_location_id' => \App\Models\Inventory\Location::where('warehouse_id', $this->warehouse->id)->value('id')]);
    $this->get(route('grp.org.warehouses.show.dispatching.backlog', [...$warehouseRoute, 'tab' => 'consolidated']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.navigation.consolidated.number', \App\Models\Dispatching\PartnerShipment::where('warehouse_id', $this->warehouse->id)->whereNull('dispatched_at')->whereNull('voided_at')->count())
            ->where('consolidated.data', fn ($rows) => collect($rows)->pluck('reference')->contains($listTruck->reference)));
    $this->get(route('grp.org.shops.show.ordering.backlog', [$this->organisation->slug, $this->shop->slug, 'tab' => 'consolidated']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('backlog_filters', null)
            ->where('consolidated.data', fn ($rows) => collect($rows)->pluck('reference')->contains($listTruck->reference)));

    $csUser = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->group, \App\Models\SysAdmin\Guest::factory()->definition())->getUser();
    actingAsUserWithOnlyPermissions($csUser, ["orders.{$this->shop->id}.view"]);
    $listCustomsInvoice = $listTruck->customsInvoices()->first();
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.show', [...$warehouseRoute, $listTruck->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canWork', false)->where('canVoid', false));
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $listCustomsInvoice->id]))->assertOk();
    $this->get(route('grp.org.warehouses.show.dispatching.partner_shipments.packing_list', [...$warehouseRoute, $listTruck->id]))->assertOk();
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.void', [...$warehouseRoute, $listTruck->id]), ['void_reason' => 'not mine'])->assertForbidden();
    $this->patch(route('grp.org.warehouses.show.dispatching.partner_shipments.dispatch', [...$warehouseRoute, $listTruck->id]))->assertForbidden();
    actingAsUserWithOnlyPermissions($csUser, []);
    $this->get(route('grp.org.warehouses.show.dispatching.customs_invoices.export', [...$warehouseRoute, $listCustomsInvoice->id]))->assertForbidden();
    \Pest\Laravel\actingAs($user);

    \App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote::make()->handle($otherNote->refresh(), $user, modifyOrder: false);
    expect($otherTruck->deliveryNotes()->exists())->toBeFalse();

    $openTruck = \App\Actions\Dispatching\PartnerShipment\StorePartnerShipment::make()->action($this->warehouse, $orgPartner, ['delivery_note_ids' => [$ownNote->id], 'date' => '2026-11-07']);
    \App\Actions\Dispatching\PartnerShipment\VoidPartnerShipment::make()->handle($openTruck, $user, 'opened by mistake');
    expect($openTruck->refresh()->data['delivery_notes'])->toBe([$ownNote->reference])
        ->and($openTruck->deliveryNotes()->exists())->toBeFalse();

});

test('dispatch hub dropshipping and marketplace rows count picked and packing delivery notes', function () {
    $this->organisation->orderingStats->update([
        'number_dropshipping_shop_delivery_notes_state_picked'  => 7,
        'number_dropshipping_shop_delivery_notes_state_packing' => 3,
        'number_external_shop_delivery_notes_state_picked'      => 5,
        'number_external_shop_delivery_notes_state_packing'     => 2,
    ]);
    $this->warehouse->refresh();

    $dropshipping = \App\Actions\UI\Dispatch\GetDispatchHubDropshippingWidget::run($this->warehouse);
    $marketplace  = \App\Actions\UI\Dispatch\GetDispatchHubExternalWidget::run($this->warehouse);
    $stats        = $this->organisation->orderingStats->refresh();

    expect($dropshipping['picked'])->toBe(7)
        ->and($dropshipping['packing'])->toBe(3)
        ->and($dropshipping['cases'])->toHaveKeys(['picked', 'packing'])
        ->and($dropshipping['total'])->toBe(
            $stats->number_dropshipping_shop_delivery_notes_state_unassigned
            + $stats->number_dropshipping_shop_delivery_notes_state_queued
            + $stats->number_dropshipping_shop_delivery_notes_state_handling
            + $stats->number_dropshipping_shop_delivery_notes_state_handling_blocked
            + 7 + 3
            + $stats->number_dropshipping_shop_delivery_notes_state_packed
            + $stats->number_dropshipping_shop_delivery_notes_state_finalised
        )
        ->and($marketplace['total'])->toBe(
            $stats->number_external_shop_delivery_notes_state_unassigned
            + $stats->number_external_shop_delivery_notes_state_queued
            + $stats->number_external_shop_delivery_notes_state_handling
            + $stats->number_external_shop_delivery_notes_state_handling_blocked
            + 5 + 2
            + $stats->number_external_shop_delivery_notes_state_packed
            + $stats->number_external_shop_delivery_notes_state_finalised
        );
});

test('dispatch hub pickers now counts the trolleys of their picking sessions (INI-292)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);

    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    StartPickPickingSession::run($pickingSession, []);
    $trolley = StoreTrolley::make()->handle($this->warehouse, ['name' => 'trolley_ps_'.Str::random(4)]);
    AttachTrolleyToPickingSession::make()->handle($trolley, $pickingSession->refresh());

    $pickers = get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]).'?tab=pickers')
        ->assertOk()->viewData('page')['props']['pickers_current']['data'];

    expect(collect($pickers)->pluck('trolleys')->flatten(1)->pluck('slug')->all())->toContain($trolley->slug);
});

test('dispatch capacity says when a warehouse is over and how many workers would bring it back', function () {
    $capacity = \App\Actions\Dispatching\Capacity\GetWarehouseCapacity::make();

    $row = fn (array $overrides) => [
        'in_per_day' => 100.0, 'out_per_day' => 100.0, 'picked_per_day' => 100.0, 'packed_per_day' => 100.0, 'late_backlog' => 0, 'late_to_pick' => 0, 'late_to_pack' => 0,
        'picks_per_picker_day' => 20.0, 'packs_per_packer_day' => 20.0, ...$overrides,
    ];

    $wholesale = $capacity->assess($row(['in_per_day' => 131.0, 'out_per_day' => 106.0, 'picked_per_day' => 108.0, 'packed_per_day' => 106.0, 'late_backlog' => 380, 'late_to_pick' => 342, 'late_to_pack' => 18, 'picks_per_picker_day' => 18.4, 'packs_per_packer_day' => 17.3]));
    expect($wholesale['status'])->toBe('over')
        ->and($wholesale['gap_per_day'])->toBe(25.0)
        ->and($wholesale['bottleneck'])->toBe('picking')
        ->and($wholesale['extra_picks_per_day'])->toBe(92)
        ->and($wholesale['extra_packs_per_day'])->toBe(97)
        ->and($wholesale['extra_pickers'])->toBe(5)
        ->and($wholesale['extra_packers'])->toBe(6);

    $dropshipping = $capacity->assess($row(['in_per_day' => 225.0, 'out_per_day' => 194.0, 'picked_per_day' => 200.0, 'packed_per_day' => 194.0, 'late_backlog' => 351, 'late_to_pick' => 311, 'late_to_pack' => 34, 'picks_per_picker_day' => 110.0, 'packs_per_packer_day' => 116.0]));
    expect($dropshipping['status'])->toBe('over')
        ->and($dropshipping['extra_pickers'])->toBe(1)
        ->and($dropshipping['extra_packers'])->toBe(1);

    $packing = $capacity->assess($row(['late_backlog' => 210, 'late_to_pick' => 10, 'late_to_pack' => 200]));
    expect($packing['status'])->toBe('over')
        ->and($packing['bottleneck'])->toBe('packing')
        ->and($packing['extra_pickers'])->toBe(0)
        ->and($packing['extra_packers'])->toBe(2);

    $atCapacity = $capacity->assess($row(['in_per_day' => 199.0, 'out_per_day' => 197.0, 'late_backlog' => 178, 'late_to_pick' => 178]));
    expect($atCapacity['status'])->toBe('at_capacity')
        ->and($atCapacity['extra_pickers'])->toBeNull()
        ->and($atCapacity['extra_picks_per_day'])->toBe(0);

    $ok = $capacity->assess($row(['in_per_day' => 166.0, 'out_per_day' => 169.0, 'late_backlog' => 42, 'late_to_pick' => 42]));
    expect($ok['status'])->toBe('ok')
        ->and($ok['extra_picks_per_day'])->toBe(0)
        ->and($ok['extra_pickers'])->toBeNull();

    $unmeasured = $capacity->assess($row(['in_per_day' => 20.0, 'out_per_day' => 17.0, 'picked_per_day' => 17.0, 'packed_per_day' => 17.0, 'late_backlog' => 84, 'late_to_pick' => 84, 'picks_per_picker_day' => null]));
    expect($unmeasured['status'])->toBe('over')
        ->and($unmeasured['extra_picks_per_day'])->toBe(20)
        ->and($unmeasured['extra_pickers'])->toBeNull();

    $dormant = $capacity->assess($row(['in_per_day' => 0.0, 'out_per_day' => 0.0, 'late_backlog' => 12]));
    expect($dormant['status'])->toBe('no_data')
        ->and($dormant['extra_picks_per_day'])->toBe(0);

    $stream = \App\Actions\Dispatching\Capacity\GetWarehouseCapacity::DROPSHIPPING;
    $key    = 'warehouse-over-capacity:'.$this->warehouse->id.':'.$stream;
    \Illuminate\Support\Facades\Cache::forget($key);
    expect(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::run($this->warehouse, $stream)['stream'])->toBe($stream)
        ->and(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::make()->forWarehouse($this->warehouse))->toBeArray()
        ->and(\App\Actions\Dispatching\Capacity\IsWarehouseOverCapacity::run($this->warehouse, $stream))->toBeBool();
    \Illuminate\Support\Facades\Cache::put($key, true, 60);
    expect(\App\Actions\Dispatching\Capacity\IsWarehouseOverCapacity::run($this->warehouse, $stream))->toBeTrue();
    \Illuminate\Support\Facades\Cache::forget($key);

    $monday = \Illuminate\Support\Carbon::parse('2026-11-16 09:00:00', 'Europe/London');
    expect(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::lateCutoff($monday, 'Europe/London')->toDateTimeString())->toBe('2026-11-13 09:00:00')
        ->and(\App\Actions\Dispatching\Capacity\GetWarehouseCapacity::lateCutoff($monday->copy()->addDay(), 'Europe/London')->toDateTimeString())->toBe('2026-11-16 09:00:00');
});

test('UI dispatch hub shows delivery notes dispatched today', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['state' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => now()]);

    $response = get(route('grp.org.warehouses.show.dispatching.backlog', [
        $this->organisation->slug,
        $this->warehouse->slug,
    ]));
    $response->assertOk();
    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('delivery_note.metrics', fn ($metrics) => collect($metrics)->last()['key'] === 'dispatched_today')
            ->where('delivery_note.totals.dispatched_today.value', fn ($value) => $value >= 1)
            ->where('delivery_note.data', fn ($data) => collect($data)->sum('dispatched_today.value') >= 1)
            ->where('delivery_note.totals.dispatched_today.route_target.name', 'grp.org.warehouses.show.dispatching.dispatched_today.delivery-notes')
            ->etc()
    );

    get(route('grp.org.warehouses.show.dispatching.dispatched_today.delivery-notes', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->pluck('id')->contains($deliveryNote->id))->etc());
});

test('dispatching backlog broadcasts only when a channel count changes', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastDispatchingBacklogChanged::class]);
    $hydrate = fn () => \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateShopTypeDeliveryNotesState::run(
        $this->organisation->id,
        \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B,
        \App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum::DISPATCHED
    );

    $this->organisation->orderingStats->update(['number_b2b_shop_delivery_notes_state_dispatched' => 999999]);
    $hydrate();
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastDispatchingBacklogChanged::class, 1);

    $hydrate();
    \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\BroadcastDispatchingBacklogChanged::class, 1);

    get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('live_channel', 'grp.org.'.$this->organisation->id.'.dispatching-backlog')->etc());
});

test('open backlog screens share one copy of the counts until the backlog changes', function () {
    $builds = 0;
    $build  = function () use (&$builds) {
        return ++$builds;
    };

    expect(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(1)
        ->and(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(1);

    \App\Actions\UI\Dispatch\GetDispatchHubShowcase::forgetOrganisation($this->warehouse->organisation_id);

    expect(\App\Actions\UI\Dispatch\GetDispatchHubShowcase::remember($this->warehouse, $build))->toBe(2);

    \App\Actions\UI\Dispatch\GetDispatchHubShowcase::forgetOrganisation($this->warehouse->organisation_id);

    get(route('grp.org.warehouses.show.dispatching.backlog', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('title', __('Dispatching Backlog'))->has('delivery_note.totals')->etc());
});

test('backlog per day counts a new delivery note until it is dispatched', function () {
    $today = fn () => collect(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, '1m')['daily'])->last()['channels']['b2b'] ?? ['backlog' => 0, 'created' => 0, 'dispatched' => 0, 'cancelled' => 0];
    $before = $today();

    $deliveryNote = StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'BKL'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);

    expect($today())->toMatchArray(['backlog' => $before['backlog'] + 1, 'created' => $before['created'] + 1]);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::DISPATCHED, 'dispatched_at' => now()]);

    expect($today())->toMatchArray(['backlog' => $before['backlog'], 'dispatched' => $before['dispatched'] + 1])
        ->and(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, 'all')['interval'])->toBe('1m')
        ->and(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::run($this->warehouse, '1m')['timezone'])->toBe($this->warehouse->organisation->timezone?->name ?? 'UTC');
});

test('backlog forecast follows last year scaled by the last four weeks, with a band from its past misses', function () {
    $forecast   = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days       = 497;
    $created    = array_map(fn (int $day) => $day % 7 < 5 ? 100 : 0, range(0, $days - 1));
    $dispatched = $created;
    $cancelled  = array_fill(0, $days, 0);

    expect($forecast->projection($created, $dispatched, $cancelled, 500))->toHaveCount(28)
        ->each->toMatchArray(['backlog' => 500, 'low' => 500, 'high' => 500]);

    $doubled = $created;
    $lastYearAhead = range($days - 364, $days - 337);
    foreach ($lastYearAhead as $day) {
        $doubled[$day] *= 2;
    }
    $workingDaysAhead = count(array_filter($lastYearAhead, fn (int $day) => $created[$day] > 0));
    $grown            = $forecast->projection($doubled, $dispatched, $cancelled, 500);
    expect($grown[27]['backlog'])->toBe(500 + 100 * $workingDaysAhead)
        ->and($grown[27]['low'])->toBeLessThanOrEqual($grown[27]['backlog'])
        ->and($grown[27]['high'])->toBeGreaterThanOrEqual($grown[27]['backlog'])
        ->and(array_column($grown, 'created'))->toBe(array_map(fn (int $day) => $doubled[$day], $lastYearAhead))
        ->and(array_column($grown, 'dispatched'))->toBe(array_map(fn (int $day) => $dispatched[$day], $lastYearAhead));

    $emptied = $forecast->projection($created, array_map(fn (int $count) => $count * 3, $dispatched), $cancelled, 50);
    expect($forecast->projection(array_slice($created, 0, 300), array_slice($dispatched, 0, 300), array_slice($cancelled, 0, 300), 500))->toBe([])
        ->and($emptied[27]['backlog'])->toBe(0)
        ->and(array_sum(array_column($emptied, 'dispatched')))->toBe(50 + array_sum(array_column($emptied, 'created')));
});

test('backlog forecast never dispatches more than the record day, works new Saturdays and keeps to the holidays', function () {
    $forecast   = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days       = 497;
    $created    = array_map(fn (int $day) => $day % 7 < 5 ? 100 : 0, range(0, $days - 1));
    $cancelled  = array_fill(0, $days, 0);
    $dispatched = array_map(fn (int $day) => $day % 7 < 5 ? ($day >= $days - 28 ? 100 : 50) : 0, range(0, $days - 1));

    $catchUpDay                           = 2;
    $dispatched[$days - 364 + $catchUpDay] = 90;
    $capped                               = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    expect(max($capped))->toBe(100)
        ->and($capped[$catchUpDay])->toBe(100);

    $roomy                          = $dispatched;
    $roomy[$days - 100]             = 150;
    $carried                        = array_column($forecast->projection($created, $roomy, $cancelled, 5000), 'dispatched');
    expect($carried[$catchUpDay])->toBe(150)
        ->and($carried[$catchUpDay + 1] + $carried[$catchUpDay + 2] + $carried[$catchUpDay + 3] + $carried[$catchUpDay + 4])->toBeGreaterThan(200);

    $saturdays = array_values(array_filter(range($days - 14, $days - 1), fn (int $day) => $day % 7 === 5));
    foreach ($saturdays as $saturday) {
        $dispatched[$saturday] = 40;
    }
    $saturdayAhead = $saturdays[1] + 7 - $days;
    $withSaturdays = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    expect($withSaturdays[$saturdayAhead])->toBe(40)
        ->and($withSaturdays[$saturdayAhead + 1])->toBe(0);

    $oneSaturdayMissed                = $dispatched;
    $oneSaturdayMissed[$saturdays[1]] = 0;
    $workedLastYear                   = array_map(fn (int $count, int $day) => $day % 7 === 5 && $day < 250 ? 40 : $count, $dispatched, array_keys($dispatched));
    $stoppedThisYear                  = $workedLastYear;
    foreach ($saturdays as $saturday) {
        $stoppedThisYear[$saturday] = 0;
    }
    $stopped = array_column($forecast->projection($created, $stoppedThisYear, $cancelled, 5000), 'dispatched');
    expect(array_column($forecast->projection($created, $oneSaturdayMissed, $cancelled, 5000), 'dispatched')[$saturdayAhead])->toBe(0)
        ->and(array_column($forecast->projection($created, $workedLastYear, $cancelled, 5000), 'dispatched')[$saturdayAhead])->toBeGreaterThan(0)
        ->and($stopped[$saturdayAhead])->toBe(0)
        ->and(array_sum($stopped))->toBeGreaterThan(0);

    $christmasAndNewYear = $created;
    $fridays             = array_values(array_filter(range($days - 14, $days - 1), fn (int $day) => $day % 7 === 4));
    foreach ($fridays as $friday) {
        $christmasAndNewYear[$friday] = 0;
    }
    expect(array_column($forecast->projection($created, $christmasAndNewYear, $cancelled, 5000), 'dispatched')[$fridays[1] + 7 - $days])->toBeGreaterThan(0);

    $dispatched[$days - 364 + 14] = $dispatched[$days - 364 + 15] = 0;
    $closedLikeLastYear          = array_column($forecast->projection($created, $dispatched, $cancelled, 5000), 'dispatched');
    $oneDayHoliday               = array_column($forecast->projection($created, $dispatched, $cancelled, 5000, [[$days + 21, $days + 21]]), 'dispatched');
    $ownClosure                  = array_column($forecast->projection($created, $dispatched, $cancelled, 5000, [[$days + 21, $days + 24]]), 'dispatched');
    expect($closedLikeLastYear[14])->toBe(0)
        ->and($oneDayHoliday[14])->toBe(0)
        ->and($oneDayHoliday[21])->toBe(0)
        ->and($ownClosure[14])->toBe(100)
        ->and(array_sum(array_slice($ownClosure, 21, 4)))->toBe(0);
});

test('backlog forecast shares the warehouse record day between channels and sums them into all', function () {
    $forecast = \App\Actions\UI\Dispatch\ForecastDispatchBacklog::make();
    $days     = 497;
    $weekdays = fn (int $count) => array_map(fn (int $day) => $day % 7 < 5 ? $count : 0, range(0, $days - 1));
    $none     = array_fill(0, $days, 0);
    $b2b      = ['created' => $weekdays(200), 'dispatched' => $weekdays(200), 'cancelled' => $none];
    $grown    = array_map(fn (int $count, int $day) => $day >= $days - 28 ? $count * 3 : $count, $weekdays(30), range(0, $days - 1));
    $dropship = ['created' => $grown, 'dispatched' => $grown, 'cancelled' => $none];

    expect($forecast->jointProjection([], []))->toBe([]);

    $joint = $forecast->jointProjection(['b2b' => $b2b, 'dropshipping' => $dropship], ['b2b' => 100, 'dropshipping' => 100]);
    expect(max(array_column($joint['dropshipping'], 'dispatched')))->toBe(90)
        ->and($joint['dropshipping'][27]['backlog'])->toBe(100);

    $peak                                     = $dropship;
    $peak['created'][$days - 364 + 14]        = 200;
    $peak['dispatched'][$days - 364 + 14]     = 100;
    $joint                                    = $forecast->jointProjection(['b2b' => $b2b, 'dropshipping' => $peak], ['b2b' => 100, 'dropshipping' => 100]);
    foreach ($joint['all'] as $day => $all) {
        foreach (['backlog', 'created', 'dispatched'] as $field) {
            expect(abs($all[$field] - $joint['b2b'][$day][$field] - $joint['dropshipping'][$day][$field]))->toBeLessThanOrEqual(1);
        }
        expect($all['dispatched'])->toBeLessThanOrEqual(300);
    }
    expect($joint['all'][14]['dispatched'])->toBe(300)
        ->and($joint['dropshipping'][14]['dispatched'])->toBeGreaterThan(90);

    $newChannel = array_map(fn (int $count, int $day) => $day >= $days - 28 ? $count : 0, $weekdays(10), range(0, $days - 1));
    $withNew    = $forecast->jointProjection(['b2b' => $b2b, 'fulfilment' => ['created' => $newChannel, 'dispatched' => $newChannel, 'cancelled' => $none]], ['b2b' => 100, 'fulfilment' => 5]);
    expect($withNew['fulfilment'][0]['created'])->toBe($days % 7 < 5 ? 10 : 0)
        ->and($withNew['all'][27]['backlog'])->toBe($withNew['b2b'][27]['backlog'] + $withNew['fulfilment'][27]['backlog']);
});

test('group dispatching counts each warehouse and needs the group overview permission', function () {
    $channel = \App\Models\Catalogue\Shop::whereKey($this->order->shop_id)->selectRaw(\App\Actions\UI\Dispatch\GetDispatchBacklogHistory::channelSql().' as channel')->value('channel');
    $stages  = fn () => collect(\App\Actions\UI\Dispatch\GetGroupDispatchBacklog::make()->stages($this->group))->firstWhere('channel', $channel)['stages'];
    $slug   = $this->warehouse->slug;
    StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'GRP'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);
    $before = $stages();

    StoreDeliveryNote::make()->action($this->order, [
        'reference'        => 'GRP'.Str::random(6),
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $this->warehouse->id,
    ]);

    $after   = $stages();
    $history = \App\Actions\UI\Dispatch\GetGroupDispatchBacklog::run($this->group, '1m')[$channel];
    expect($after['data'][$slug]['todo']['value'])->toBe($before['data'][$slug]['todo']['value'] + 1)
        ->and($after['data'][$slug]['created_today']['value'])->toBe($before['data'][$slug]['created_today']['value'] + 1)
        ->and($after['row_totals'][$slug]['value'])->toBe($before['row_totals'][$slug]['value'] + 1)
        ->and($after['grand_total']['value'])->toBe(array_sum(array_column($after['row_totals'], 'value')))
        ->and(end($history['daily'])['channels'][$slug]['backlog'])->toBe($after['row_totals'][$slug]['value'])
        ->and(array_column($history['channels'], 'value'))->toBe(array_column($after['dimension']['items'], 'key'));

    get(route('grp.dispatching.show'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Dispatching/GroupDispatchHub')->has('tables.0.stages.data')->etc());

    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($user->group_id);
    $originalRoles = $user->getRoleNames()->all();
    actingAsUserWithRoles($user, [RolesEnum::getRoleName('dispatch-clerk', $this->warehouse)]);
    get(route('grp.dispatching.show'))->assertForbidden();
    actingAsUserWithRoles($user, $originalRoles);
});

test('dispatch hub counts partner notes and fulfilment waiting items once and shows them in every row that needs them', function () {
    rollBackDatabaseAfter($this);

    $organisationId = $this->organisation->id;
    $warehouseId    = $this->warehouse->id;
    $slugs          = [$this->organisation->slug, $this->warehouse->slug];
    $namedSlugs     = ['organisation' => $slugs[0], 'warehouse' => $slugs[1]];
    $states         = ['todo' => 'unassigned', 'queued' => 'queued', 'handling' => 'handling', 'handling_blocked' => 'handling_blocked', 'picked' => 'picked', 'packing' => 'packing', 'packed' => 'packed', 'finalised' => 'finalised'];

    DB::table('delivery_notes')->where('state', 'dispatched')->update(['dispatched_at' => now()->subDays(3)]);

    $partner = \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [
        'code' => 'HUB'.random_int(1000, 9999),
        'name' => 'Hub partner',
        'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP,
    ] + \App\Models\SysAdmin\Organisation::factory()->definition());
    \App\Models\Procurement\OrgPartner::updateOrCreate(
        ['group_id' => $this->group->id, 'organisation_id' => $partner->id, 'partner_id' => $organisationId],
        ['status' => true, 'customer_id' => $this->customer->id],
    );
    $partnerCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    DB::table('customers')->where('id', $partnerCustomer->id)->update(['as_organisation_id' => $partner->id]);
    DB::table('shops')->where('id', $this->shop->id)->update(['is_aiku' => true]);

    $partnerCustomerIds = DB::table('customers')->whereIn('as_organisation_id', DB::table('org_partners')->where('partner_id', $organisationId)->pluck('organisation_id'))->pluck('id');
    $partnerCounts      = fn () => DB::table('delivery_notes')->join('shops', 'shops.id', '=', 'delivery_notes.shop_id')
        ->where('delivery_notes.organisation_id', $organisationId)->where('shops.type', 'b2b')->where('shops.is_aiku', true)
        ->where('delivery_notes.handled_in_aurora', false)->whereNull('delivery_notes.deleted_at')
        ->whereIn('delivery_notes.customer_id', $partnerCustomerIds)->pluck('delivery_notes.state')->countBy()->all();
    $before             = $partnerCounts();

    $fulfilment         = createFulfilment($this->organisation);
    $fulfilmentCustomer = \App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer::make()->action($fulfilment, [
        'state'           => \App\Enums\CRM\Customer\CustomerStateEnum::ACTIVE,
        'status'          => \App\Enums\CRM\Customer\CustomerStatusEnum::APPROVED,
        'contact_name'    => 'Hub '.Str::random(6),
        'company_name'    => 'Hub '.Str::random(6),
        'interest'        => ['pallets_storage', 'items_storage'],
        'contact_address' => Address::factory()->definition(),
    ]);

    $transaction = $this->order->transactions()->orderBy('id')->first();
    $note        = function (string $state, array $attributes, array $items = []) use ($transaction): void {
        $deliveryNote = makeDeliveryNote($this);
        foreach ($items as [$orgStock, $waiting]) {
            $deliveryNote->deliveryNoteItems()->create([
                'group_id'          => $deliveryNote->group_id,
                'organisation_id'   => $deliveryNote->organisation_id,
                'shop_id'           => $deliveryNote->shop_id,
                'org_stock_id'      => $orgStock->id,
                'stock_id'          => $orgStock->stock_id,
                'transaction_id'    => $transaction->id,
                'quantity_required' => 5,
                ...$waiting,
            ]);
        }
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update(['state' => $state, ...$attributes]);
    };

    foreach (['unassigned' => 3, 'handling' => 2, 'packed' => 1] as $state => $number) {
        foreach (range(1, $number) as $ignored) {
            $note($state, ['customer_id' => $partnerCustomer->id]);
        }
    }

    $onShelf = makeOrgStock($this);
    $missing = makeOrgStock($this);
    \App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock::make()->action(
        orgStock: $onShelf,
        location: \App\Actions\Inventory\Location\StoreLocation::make()->action($this->warehouse, \App\Models\Inventory\Location::factory()->definition()),
        modelData: ['quantity' => 100, 'type' => \App\Enums\Inventory\LocationStock\LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    $forWarehouse  = ['quantity_waiting_warehouse' => 5];
    $forProduction = ['quantity_waiting_warehouse' => 5, 'waiting_production_at' => now()];
    $forCrm        = ['quantity_waiting_crm' => 5];
    $inFulfilment  = ['shop_id' => $fulfilment->shop_id];
    $note('handling', $inFulfilment, [[$missing, $forWarehouse], [$missing, $forWarehouse], [$missing, $forProduction]]);
    $note('handling_blocked', $inFulfilment, [[$onShelf, $forWarehouse]]);
    $note('handling_blocked', $inFulfilment, [[$missing, $forWarehouse], [$missing, $forWarehouse], [$missing, $forProduction], [$missing, $forProduction]]);
    $note('handling_blocked', $inFulfilment, array_fill(0, 5, [$missing, $forCrm]));

    $palletReturn = function (string $type, string $state, int $number, int $waitingCrm = 0) use ($fulfilment, $fulfilmentCustomer, $transaction, $warehouseId): void {
        foreach (range(1, $number) as $ignored) {
            DB::table('pallet_returns')->insert([
                'group_id'                 => $fulfilment->group_id,
                'organisation_id'          => $fulfilment->organisation_id,
                'slug'                     => 'hub-'.Str::lower(Str::random(12)),
                'ulid'                     => (string) Str::ulid(),
                'reference'                => 'HUB-'.Str::random(12),
                'fulfilment_customer_id'   => $fulfilmentCustomer->id,
                'fulfilment_id'            => $fulfilment->id,
                'warehouse_id'             => $warehouseId,
                'currency_id'              => $fulfilment->shop->currency_id,
                'tax_category_id'          => $transaction->tax_category_id,
                'type'                     => $type,
                'state'                    => $state,
                'number_items_waiting_crm' => $waitingCrm,
            ]);
        }
    };
    $palletReturn('pallet', 'confirmed', 2);
    $palletReturn('pallet', 'picking', 1, 3);
    $palletReturn('stored_item', 'confirmed', 1);
    $palletReturn('stored_item', 'picking', 2, 1);
    $palletReturn('stored_item', 'picking', 1);
    $palletReturn('stored_item', 'picked', 4);

    DB::table('organisation_stats')->where('organisation_id', $organisationId)->update(['has_fulfilment' => true, 'has_marketplace' => true, 'has_dropshipping' => true]);
    DB::table('organisation_ordering_stats')->where('organisation_id', $organisationId)->update(
        collect($states)->values()->mapWithKeys(fn (string $state, int $index) => ["number_b2b_shop_delivery_notes_state_$state" => 50 + $index])->all()
    );

    $request = \Illuminate\Http\Request::create(route('grp.org.warehouses.show.dispatching.backlog', $slugs));
    $route   = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);

    $loggedBuild = function () use ($warehouseId): array {
        $warehouse = \App\Models\Inventory\Warehouse::find($warehouseId);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $payload = \App\Actions\UI\Dispatch\GetDispatchHubShowcase::make()->handle($warehouse);
            $log     = collect(DB::getQueryLog())->map(fn (array $query) => $query['query'].' '.json_encode($query['bindings']));
        } finally {
            DB::disableQueryLog();
        }

        return [$payload, $log];
    };
    [$payload, $log] = $loggedBuild();

    $partnerStates = $partnerCounts();
    foreach (['unassigned' => 3, 'handling' => 2, 'packed' => 1] as $state => $number) {
        expect($partnerStates[$state])->toBe(($before[$state] ?? 0) + $number);
    }
    $partnerRow   = array_map(fn (string $state) => $partnerStates[$state] ?? 0, $states);
    $wholesaleRow = collect($states)->map(fn (string $state, string $case) => max(0, 50 + array_search($case, array_keys($states)) - $partnerRow[$case]))->all();

    $fulfilmentRow = fn (string $slug, string $label, string $type, string $backlog, int $waitingCrm, array $counts) => [
        'slug'                            => $slug,
        'label'                           => $label,
        'tooltip'                         => $label,
        'total_route'                     => ['name' => 'grp.org.warehouses.show.dispatching.pallet-returns.index', 'parameters' => [...$namedSlugs, 'filter[type]' => $type]],
        'waiting_items_still_picking'     => ['count' => 2, 'route' => ['name' => 'grp.org.warehouses.show.dispatching.waiting_items_still_picking.shop', 'parameters' => [...$slugs, 'fulfilment']]],
        'waiting_items'                   => ['count' => 3, 'ready_notes' => 1, 'production' => 2, 'route' => ['name' => 'grp.org.warehouses.show.dispatching.waiting_items.shop', 'parameters' => [...$slugs, 'fulfilment']]],
        'waiting_crm_items_still_picking' => [
            'count'   => $waitingCrm,
            'tooltip' => 'Waiting for CRM action',
            'route'   => ['name' => "grp.org.fulfilments.show.backlogs.pallet-returns-backlog.$backlog.index", 'parameters' => ['organisation' => $slugs[0], 'fulfilment' => $fulfilment->slug, 'tab' => 'waiting']],
        ],
        'waiting_crm_items'               => ['count' => 5, 'route' => ['name' => 'grp.org.warehouses.show.dispatching.waiting_crm_items.shop', 'parameters' => [...$slugs, 'fulfilment']]],
        'cases'                           => collect(['todo' => 'confirmed', 'handling' => 'picking', 'picked' => 'picked'])->map(fn (string $state) => [
            'route' => ['name' => "grp.org.warehouses.show.dispatching.pallet-returns.$state.index", 'parameters' => [...$namedSlugs, 'filter[type]' => $type]],
        ])->all(),
        ...$counts,
        'total'                           => array_sum($counts),
        'dispatched_today'                => 0,
    ];
    $shopRow = function (array $widget, string $shopType): array {
        $widget['dispatched_today']          = 0;
        $widget['cases']['dispatched_today'] = ['route' => [
            'name'       => 'grp.org.warehouses.show.dispatching.dispatched_today.delivery-notes.shop',
            'parameters' => [$this->organisation->slug, $this->warehouse->slug, $shopType],
        ]];

        return $widget;
    };
    $waitingItems = fn (string $column, string $state) => DeliveryNote::query()->join('delivery_note_items', 'delivery_notes.id', '=', 'delivery_note_items.delivery_note_id')
        ->where('delivery_notes.warehouse_id', $warehouseId)->where('delivery_notes.state', $state)->where($column, true);
    $total        = fn (string $key, array $counts) => [...$counts, 'route' => ['name' => "grp.org.warehouses.show.dispatching.$key", 'parameters' => $namedSlugs]];

    $warehouse = \App\Models\Inventory\Warehouse::find($warehouseId);
    $partners  = \App\Actions\UI\Dispatch\GetDispatchHubPartnersWidget::run($warehouse);
    $wholesale = \App\Actions\UI\Dispatch\GetDispatchHubB2BWidget::run($warehouse);
    $hasB2C    = DB::table('shops')->where('organisation_id', $organisationId)->whereNull('deleted_at')->where('type', 'b2c')->exists();

    expect($payload)->toBe([
        $fulfilmentRow('fulfilment_pallet', 'Fulfilment Pallet', 'pallet', 'wholesale', 1, ['todo' => 2, 'handling' => 1, 'picked' => 0]),
        $fulfilmentRow('fulfilment_ds', 'Fulfilment DS', 'stored_item', 'dropship', 2, ['todo' => 1, 'handling' => 3, 'picked' => 4]),
        $shopRow([...$wholesale, ...$wholesaleRow, 'total' => array_sum($wholesaleRow)], 'b2b'),
        $shopRow(\App\Actions\UI\Dispatch\GetDispatchHubExternalWidget::run($warehouse), 'external'),
        $shopRow([...$partners, ...$partnerRow, 'total' => array_sum($partnerRow)], 'partners'),
        ...($hasB2C ? [$shopRow(\App\Actions\UI\Dispatch\GetDispatchHubB2CWidget::run($warehouse), 'b2c')] : []),
        $shopRow(\App\Actions\UI\Dispatch\GetDispatchHubDropshippingWidget::run($warehouse), 'dropshipping'),
        'waiting_items_still_picking'     => $total('waiting_items_still_picking', ['count' => $waitingItems('has_waiting_warehouse', 'handling')->whereNull('waiting_production_at')->count()]),
        'waiting_items'                   => $total('waiting_items', \App\Models\Dispatching\DeliveryNoteItem::waitingCounts($waitingItems('has_waiting_warehouse', 'handling_blocked'))),
        'waiting_crm_items_still_picking' => $total('waiting_crm_items_still_picking', ['count' => $waitingItems('has_waiting_crm', 'handling')->count()]),
        'waiting_crm_items'               => $total('waiting_crm_items', ['count' => $waitingItems('has_waiting_crm', 'handling_blocked')->count()]),
    ]);

    $timesRun = fn (\Illuminate\Support\Collection $log, string ...$parts) => $log->filter(fn (string $query) => Str::containsAll($query, $parts))->count();
    expect($log->duplicates()->all())->toBe([])
        ->and($timesRun($log, 'number_delivery_notes'))->toBe(1)
        ->and($timesRun($log, 'select "slug" from "fulfilments"'))->toBe(1)
        ->and($timesRun($log, 'has_waiting_warehouse', '"fulfilment"', '"handling"]'))->toBe(1)
        ->and($timesRun($log, 'has_waiting_warehouse', '"fulfilment"', '"handling_blocked"]'))->toBe(1)
        ->and($timesRun($log, 'has_waiting_crm', '"fulfilment"', '"handling_blocked"]'))->toBe(1);

    DB::table('organisation_stats')->where('organisation_id', $organisationId)->update(['has_fulfilment' => false]);
    DB::table('org_partners')->where('partner_id', $organisationId)->update(['customer_id' => null]);
    [$withoutThem, $log] = $loggedBuild();

    expect(collect($withoutThem)->pluck('slug')->filter()->intersect(['fulfilment_pallet', 'fulfilment_ds', 'partners'])->all())->toBe([])
        ->and($withoutThem[0])->toBe($payload[2])
        ->and($timesRun($log, 'number_delivery_notes'))->toBe(1)
        ->and($timesRun($log, 'from "fulfilments"'))->toBe(0)
        ->and($timesRun($log, '"fulfilment"'))->toBe(0);
});
