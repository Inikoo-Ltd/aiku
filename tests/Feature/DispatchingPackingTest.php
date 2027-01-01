<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\Dispatching\BatchCode\DeleteBatchCode;
use App\Actions\Dispatching\BatchCode\Hydrators\BatchCodeHydrateDeliveryNotes;
use App\Actions\Dispatching\BatchCode\StoreBatchCode;
use App\Actions\Dispatching\BatchCode\UpdateBatchCode;
use App\Actions\Dispatching\Box\GetParcelPresets;
use App\Actions\Dispatching\Box\StoreBox;
use App\Actions\Dispatching\Box\UpdateBox;
use App\Actions\Dispatching\DeliveryNoteItem\StoreDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateHandling;
use App\Actions\Dispatching\DeliveryNote\EstimateDeliveryNoteBoxes;
use App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\StartHandlingDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStatePacked;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToInQueue;
use App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked;
use App\Actions\Dispatching\Packing\StorePacking;
use App\Actions\Dispatching\PickingSession\StartPickPickingSession;
use App\Actions\Dispatching\PickingSession\StorePickingSession;
use App\Actions\Dispatching\Picking\SetAsWaitingWarehouse;
use App\Actions\Dispatching\Picking\StoreNotPickPicking;
use App\Actions\Dispatching\Picking\StorePicking;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\TradeUnit\StoreTradeUnit;
use App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\OrgStock\FlagOrgStocksWithWrongWeight;
use App\Actions\Inventory\OrgStock\LearnOrgStocksPackedVolume;
use App\Actions\Inventory\OrgStock\RepairIal01OrgStockConsumables;
use App\Actions\Inventory\OrgStock\RetireIal01OrgStocks;
use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\Inventory\Warehouse\UpdateWarehouse;
use App\Actions\Maintenance\Catalogue\RemoveIal01FromBillsOfMaterials;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Helpers\Import\UploadRecordStatusEnum;
use App\Enums\Inventory\LocationStock\LocationStockTypeEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Http\Resources\Dispatching\DeliveryNoteItemsResource;
use App\Http\Resources\Dispatching\DeliveryNoteItemsStateHandlingResource;
use App\Imports\Dispatching\BatchCodeImport;
use App\InertiaTable\InertiaTable;
use App\Models\CRM\Customer;
use App\Models\Catalogue\Product;
use App\Models\Dispatching\BatchCode;
use App\Models\Dispatching\Box;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Goods\Stock;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Address;
use App\Models\Helpers\Upload;
use App\Models\Helpers\UploadRecord;
use App\Models\Inventory\Location;
use App\Models\Inventory\OrgStock;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\SysAdmin\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/DispatchingHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('store and update box', function () {
    $box = StoreBox::make()->action($this->organisation, [
        'name'   => 'Box '.Str::random(4),
        'height' => 10,
        'width'  => 20,
        'depth'  => 30,
        'stock'  => 5,
    ]);
    expect($box)->toBeInstanceOf(Box::class);

    $updated = UpdateBox::make()->action($box, ['name' => 'Renamed Box '.$box->id, 'height' => 15]);
    expect($updated->name)->toBe('Renamed Box '.$box->id)
        ->and($updated->dimension)->toBe('20x30x15')
        ->and(GetParcelPresets::options($this->organisation))->toContain([
            'label'      => 'Renamed Box '.$box->id,
            'weight'     => null,
            'dimensions' => [20, 30, 15],
        ]);
});

test('UI index, create, edit and delete box', function () {
    get(route('grp.org.warehouses.show.dispatching.boxes.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->etc());
    get(route('grp.org.warehouses.show.dispatching.boxes.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();

    $box = StoreBox::make()->action($this->organisation, ['name' => 'Box '.Str::random(6), 'width' => 47, 'depth' => 32, 'height' => 31]);
    expect($box->refresh()->stock)->toBe(0);

    get(route('grp.org.warehouses.show.dispatching.boxes.edit', [$this->organisation->slug, $this->warehouse->slug, $box->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('EditModel')
            ->where('formData.blueprint.0.fields.width.value', 47)
            ->where('formData.args.updateRoute.name', 'grp.models.org.boxes.update')
            ->etc());

    patch(route('grp.models.org.boxes.update', [$this->organisation->id, $box->id]), ['height' => 30])->assertSessionHasNoErrors();
    expect($box->refresh()->height)->toBe(30);

    delete(route('grp.models.org.boxes.delete', [$this->organisation->id, $box->id]))->assertRedirect();
    expect(Box::find($box->id))->toBeNull();
});

test('box errors name the fields as the form shows them', function () {
    post(route('grp.models.org.boxes.store', [$this->organisation->id]), ['name' => 'Box', 'height' => 301])->assertSessionHasErrors([
        'width'  => 'The length field is required.',
        'depth'  => 'The width field is required.',
        'height' => 'The height must not be greater than 300.',
    ]);

    $box = StoreBox::make()->action($this->organisation, ['name' => 'Box '.Str::random(6), 'width' => 47, 'depth' => 32, 'height' => 31]);

    patch(route('grp.models.org.boxes.update', [$this->organisation->id, $box->id]), ['width' => 0, 'depth' => ''])->assertSessionHasErrors([
        'width' => 'The length must be at least 1.',
        'depth' => 'The width field is required.',
    ]);
});

test('batch code crud json hydrator', function () {
    $orgStock  = makeOrgStock($this);
    $batchCode = StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BC'.Str::random(4),
        'org_stock_id' => $orgStock->id,
    ]);
    expect($batchCode)->toBeInstanceOf(BatchCode::class);

    $batchCode = UpdateBatchCode::make()->handle($batchCode, ['code' => 'BCU'.Str::random(4)]);

    get(route('grp.json.org_stock.batch_codes.index', [$this->organisation->id, $orgStock->id]))->assertOk();

    BatchCodeHydrateDeliveryNotes::run($batchCode);

    return $batchCode;
});

test('UI batch code pages', function () {
    $orgStock  = makeOrgStock($this);
    $batchCode = StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BCUI'.Str::random(4),
        'org_stock_id' => $orgStock->id,
    ]);

    get(route('grp.org.warehouses.show.inventory.batch_codes.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->contains('id', $batchCode->id)));
    get(route('grp.org.warehouses.show.inventory.batch_codes.create', [$this->organisation->slug, $this->warehouse->slug]))->assertOk();
    get(route('grp.org.warehouses.show.inventory.batch_codes.show', [$this->organisation->slug, $this->warehouse->slug, $batchCode->id]))->assertOk();

    DeleteBatchCode::make()->handle($batchCode);
});

test('a delivery note going to a box packing list destination is packed only once every picked item is in a box', function () {
    [$deliveryNote, $item]               = handlingDeliveryNoteWithPicking($this);
    [$skippedDeliveryNote, $skippedItem] = handlingDeliveryNoteWithPicking($this);
    $destinations                        = collect([$deliveryNote, $skippedDeliveryNote])->map(fn (DeliveryNote $note) => [
        'country_id' => $note->deliveryAddress->country_id,
        'postcode'   => $note->deliveryAddress->postal_code,
    ])->all();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list_destinations' => $destinations]);
    expect(\Illuminate\Support\Arr::get($this->organisation->refresh()->settings, 'dispatching.box_packing_list_destinations'))->toEqual($destinations)
        ->and(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->isRequired($deliveryNote->refresh()))->toBeFalse();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list' => true]);

    foreach ([[$deliveryNote, $item], [$skippedDeliveryNote, $skippedItem]] as [$note, $noteItem]) {
        $note = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($note->refresh());
        \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($note, $this->user);
        giveParcelDimensions($note);
        StorePacking::make()->action($noteItem->refresh(), $this->user, []);
    }

    expect(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->isRequired($deliveryNote->refresh()))->toBeTrue()
        ->and(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Not in a box yet')
        ->and(fn () => \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 1, 'quantity' => 11]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 2, 'quantity' => 6], ['box' => 1, 'quantity' => 4]]]);
    expect($item->refresh()->boxes)->toEqual([['box' => 1, 'quantity' => 4], ['box' => 2, 'quantity' => 6]])
        ->and(fn () => UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Add a parcel for every box');

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemBoxes::make()->action($item->refresh(), ['boxes' => [['box' => 1, 'quantity' => 10]]]);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and(\App\Actions\Dispatching\DeliveryNote\PdfPackingList::run($deliveryNote)->getStatusCode())->toBe(200)
        ->and(app()->getLocale())->toBe($deliveryNote->shop->language->code);

    get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$deliveryNote->organisation->slug, $deliveryNote->warehouse->slug, $deliveryNote->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('box_stats.box_packing_list.number_boxes', 1)
            ->where('box_stats.box_packing_list.missing_message', null)
            ->where('box_stats.box_packing_list.pdf_route.name', 'grp.pdfs.packing-lists')
            ->where('box_stats.box_packing_list.skip_route.name', 'grp.models.delivery_note.box_packing_list.skip')
            ->etc());

    \App\Actions\Dispatching\DeliveryNote\SkipDeliveryNoteBoxPackingList::make()->action($skippedDeliveryNote->refresh(), $this->user);
    expect(UpdateDeliveryNoteStatePacked::make()->action($skippedDeliveryNote->refresh(), $this->user)->state)->toBe(DeliveryNoteStateEnum::PACKED)
        ->and($skippedItem->refresh()->boxes)->toBeNull();

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, ['box_packing_list' => false, 'box_packing_list_destinations' => []]);
});

test('a pallet parcel records how many boxes it holds and counts them as boxes for the packing list', function () {
    $deliveryNote = makeDeliveryNote($this);

    $deliveryNote = UpdateDeliveryNote::make()->action($deliveryNote, ['parcels' => [
        ['weight' => 250, 'dimensions' => [120, 100, 150], 'boxes' => 12],
        ['weight' => 2, 'dimensions' => [40, 40, 40]],
    ]]);

    expect($deliveryNote->parcels[0]['boxes'])->toBe(12)
        ->and($deliveryNote->parcels[0]['dimensions'])->toBe([120, 100, 150])
        ->and($deliveryNote->parcels[1])->toBe(['weight' => 2, 'dimensions' => [40, 40, 40]])
        ->and(\App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList::make()->numberBoxes($deliveryNote))->toBe(13)
        ->and(fn () => UpdateDeliveryNote::make()->action($deliveryNote, ['parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10], 'boxes' => 0]]]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('packing list counts the products the customer ordered, not SKOs, and has no prices', function () {
    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $transaction           = $item->transaction;
    $action                = \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make();

    expect($action->handle($deliveryNote)->getStatusCode())->toBe(200)
        ->and($action->lines($deliveryNote->refresh())->first())->toBe([
            'sko_code'     => $item->orgStock->code,
            'product_code' => $transaction->historicAsset->code,
            'description'  => $transaction->historicAsset->name,
            'note'         => null,
            'quantity'     => (float) round((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus),
            'components'   => [],
        ]);

    $item->quantity_required = 0.1;
    $item->quantity_packed   = 0.05;
    $transaction->quantity_ordered = 2;
    $transaction->quantity_bonus   = 0;

    expect($action->line($item, 0.05)['quantity'])->toBe(1.0);

    $html = view('deliveryNote.templates.pdf.packing-list', [
        'deliveryNote'    => $deliveryNote,
        'order'           => $deliveryNote->orders()->first(),
        'lines'           => $action->lines($deliveryNote),
        'boxes'           => collect(),
        'numberBoxes'     => 0,
        'deliveryAddress' => null,
    ])->render();

    expect($html)->toContain('SKO Code')->toContain('Product Code')->not->toContain('Price');
});

test('packing list shows a product made of several SKOs once, with its SKOs listed under it', function () {
    $transaction = new \App\Models\Ordering\Transaction(['quantity_ordered' => 2, 'quantity_bonus' => 0]);
    $transaction->id = 1;
    $transaction->setRelation('historicAsset', new \App\Models\Catalogue\HistoricAsset(['code' => 'SET-01', 'name' => 'Gift set']));

    $part = function (string $skoCode, float $required, float $packed) use ($transaction) {
        $item = new \App\Models\Dispatching\DeliveryNoteItem(['quantity_required' => $required, 'quantity_packed' => $packed]);
        $item->transaction_id = $transaction->id;
        $item->setRelation('transaction', $transaction);
        $item->setRelation('orgStock', new \App\Models\Inventory\OrgStock(['code' => $skoCode, 'name' => $skoCode.' name']));

        return $item;
    };

    $deliveryNote = new \App\Models\Dispatching\DeliveryNote();
    $deliveryNote->setRelation('deliveryNoteItems', collect([
        $part('SOAP', 4, 4),
        $part('BOMB', 0.125, 0.126),
        $part('BOX', 2, 1),
    ]));

    expect(\App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->lines($deliveryNote)->all())->toBe([[
        'sko_code'     => '',
        'product_code' => 'SET-01',
        'description'  => 'Gift set',
        'note'         => null,
        'quantity'     => 1.0,
        'components'   => [
            ['sko_code' => 'SOAP', 'description' => 'SOAP name', 'quantity' => 4.0],
            ['sko_code' => 'BOMB', 'description' => 'BOMB name', 'quantity' => 2.0],
            ['sko_code' => 'BOX', 'description' => 'BOX name', 'quantity' => 1.0],
        ],
    ]]);
});

test('packing list and delivery note tell a replacement from a free gift', function () {
    $line = function (array $flags) {
        $transaction = new \App\Models\Ordering\Transaction(['quantity_ordered' => 0, 'quantity_bonus' => 1, ...$flags]);
        $transaction->setRelation('historicAsset', new \App\Models\Catalogue\HistoricAsset(['code' => 'P-1', 'name' => 'Candle']));
        $item = new \App\Models\Dispatching\DeliveryNoteItem(['quantity_required' => 1, 'quantity_packed' => 1]);
        $item->setRelation('transaction', $transaction);
        $item->setRelation('orgStock', new \App\Models\Inventory\OrgStock(['code' => 'SKO-1', 'name' => 'Candle']));

        return \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->line($item, 1);
    };

    expect($line(['is_gift' => true, 'is_follow_on' => true])['note'])->toBe('Replacement')
        ->and($line(['is_gift' => true, 'is_follow_on' => false])['note'])->toBe('Free gift')
        ->and($line(['is_gift' => false, 'is_follow_on' => false])['note'])->toBeNull();

    [$deliveryNote, $item] = finalisedDeliveryNote($this);
    $item->transaction->update(['is_gift' => true, 'is_follow_on' => true]);

    $packingList = view('deliveryNote.templates.pdf.packing-list', [
        'deliveryNote'    => $deliveryNote,
        'order'           => $deliveryNote->orders()->first(),
        'lines'           => \App\Actions\Dispatching\DeliveryNote\PdfPackingList::make()->lines($deliveryNote->refresh()),
        'boxes'           => collect(),
        'numberBoxes'     => 0,
        'deliveryAddress' => null,
    ])->render();

    expect($packingList)->toContain('Replacement')
        ->and(\App\Actions\Dispatching\DeliveryNote\PdfDeliveryNote::make()->handle($deliveryNote)->getStatusCode())->toBe(200);
});

test('the delivery note prints an address as plain text, never as markup', function () {
    [$deliveryNote] = finalisedDeliveryNote($this);

    $printed = view('deliveryNote.templates.pdf.delivery-note', [
        'deliveryNote'    => $deliveryNote,
        'shop'            => $deliveryNote->shop,
        'order'           => $deliveryNote->orders()->first(),
        'customer'        => $deliveryNote->customer,
        'shopAddress'     => "<img src=\"http://example.test/shop\">\nShop town",
        'deliveryAddress' => "<tts>187|164|172</tts>\nSmith & Sons",
        'items'           => $deliveryNote->deliveryNoteItems,
    ])->render();

    expect($printed)->not->toContain('<tts>')
        ->and($printed)->not->toContain('<img src="http://example.test/shop">')
        ->and($printed)->toContain("&lt;tts&gt;187|164|172&lt;/tts&gt;<br />\nSmith &amp; Sons")
        ->and($printed)->toContain('Shop town');
});

test('delivery note item packing and unpack', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemUnpack::run($item->refresh(), []);

    expect($item->fresh())->toBeInstanceOf(DeliveryNoteItem::class);
});

function makeBatchCodeUploadRecord(Upload $upload): UploadRecord
{
    return $upload->records()->create([
        'values' => [],
        'status' => UploadRecordStatusEnum::PROCESSING,
    ]);
}

test('imports a batch code successfully when sku exists', function () {
    $upload = Upload::create([
        'group_id'          => $this->warehouse->group_id,
        'organisation_id'   => $this->warehouse->organisation_id,
        'model'             => 'BatchCode',
        'parent_type'       => $this->warehouse->getMorphClass(),
        'parent_id'         => $this->warehouse->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import = new BatchCodeImport($this->warehouse, $upload);

    [$stocks] = createStocks($this->warehouse->group);
    [$orgStock] = createOrgStocks($this->organisation, [$stocks]);

    $row          = new Collection(['code' => 'BC-001', 'sku' => $orgStock->code, 'expiry_date' => null]);
    $uploadRecord = makeBatchCodeUploadRecord($upload);

    $import->storeModel($row, $uploadRecord);

    $uploadRecord->refresh();

    expect($uploadRecord->status)->toBe(UploadRecordStatusEnum::COMPLETE->value)
        ->and(BatchCode::where('code', 'BC-001')->exists())->toBeTrue();
});

test('marks record as failed with a clear message when sku is not found', function () {
    $upload = Upload::create([
        'group_id'          => $this->warehouse->group_id,
        'organisation_id'   => $this->warehouse->organisation_id,
        'model'             => 'BatchCode',
        'parent_type'       => $this->warehouse->getMorphClass(),
        'parent_id'         => $this->warehouse->id,
        'original_filename' => 'test.xlsx',
        'filename'          => 'test.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import = new BatchCodeImport($this->warehouse, $upload);

    $row          = new Collection(['code' => 'BC-002', 'sku' => 'NON-EXISTENT-SKU', 'expiry_date' => null]);
    $uploadRecord = makeBatchCodeUploadRecord($upload);

    $import->storeModel($row, $uploadRecord);

    $uploadRecord->refresh();

    expect($uploadRecord->status)->toBe(UploadRecordStatusEnum::FAILED->value)
        ->and($uploadRecord->errors)->toContain("SKO 'NON-EXISTENT-SKU' not found.");
});

test('repair ial01 org stock consumables dry run writes nothing', function () {
    $result = RepairIal01OrgStockConsumables::run(apply: false);

    expect($result['org_stocks'])->toBe(0)
        ->and($result['written'])->toBe(0);
});

test('ial01 bom removal is blocked until a consumable replaces the instruction', function () {
    /** @var DeliveryNoteItem $deliveryNoteItem */
    $deliveryNoteItem = DeliveryNoteItem::whereNotNull('transaction_id')->whereNotNull('org_stock_id')
        ->whereHas('transaction', fn ($query) => $query->where('model_type', 'Product'))
        ->firstOrFail();
    $orgStock         = $deliveryNoteItem->orgStock;
    $product          = $deliveryNoteItem->transaction->model;

    $tradeUnit = StoreTradeUnit::make()->action($this->group, array_merge(
        TradeUnit::factory()->definition(),
        ['code' => 'IAL01', 'name' => 'Import Address Labels']
    ));

    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);

    // Blocking asks whether ANY org stock of the product carries a consumable, and earlier tests
    // in the worker leave the picked item's product sharing org stocks that already do
    DB::table('org_stocks')->whereIn('id', $product->orgStocks()->pluck('org_stocks.id'))->update(['consumables' => null]);
    $orgStock->update(['consumables' => null]);

    $action = new RemoveIal01FromBillsOfMaterials();

    expect($action->getProductIds($tradeUnit))->toContain($product->id);

    $blocked = $action->handle(apply: true);
    expect($blocked['blocked'])->toBeTrue()
        ->and($product->fresh()->tradeUnits->pluck('id'))->toContain($tradeUnit->id);

    $product->orgStocks()->syncWithoutDetaching([$orgStock->id => ['quantity' => 1]]);
    $orgStock->update(['consumables' => [['code' => 'IAL01', 'quantity' => 1]]]);

    $done = $action->handle(apply: true);
    expect($done['blocked'])->toBeFalse()
        ->and($product->fresh()->tradeUnits->pluck('id'))->not->toContain($tradeUnit->id);
});

test('ial01 org stock retirement is blocked until boms are clear and labels are picked', function () {
    $tradeUnit = TradeUnit::where('code', 'IAL01')->firstOr(fn () => StoreTradeUnit::make()->action($this->group, array_merge(
        TradeUnit::factory()->definition(),
        ['code' => 'IAL01', 'name' => 'Import Address Labels']
    )));

    // A fresh note and org stock: firstOrFail() has no order and can grab an item whose
    // org stock is shared with a replacement note, throwing the unpicked count off.
    [, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);
    $labelOrgStock        = $deliveryNoteItem->orgStock;

    $labelOrgStock->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);
    $labelOrgStock->update(['state' => OrgStockStateEnum::ACTIVE]);

    $location         = StoreLocation::make()->action($this->warehouse, Location::factory()->definition());
    $locationOrgStock = StoreLocationOrgStock::make()->action($labelOrgStock, $location, [
        'quantity'   => 500,
        'type'       => LocationStockTypeEnum::PICKING,
        'fetched_at' => now(),
    ], strict: false);

    $action = new RetireIal01OrgStocks();

    // A bill of materials line still naming the label blocks the write off.
    $product = $deliveryNoteItem->transaction->model;
    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 1]]);

    expect($action->handle(apply: true)['blocked'])->toBeTrue()
        ->and($locationOrgStock->refresh()->quantity)->toEqual(500);

    $product->tradeUnits()->detach($tradeUnit->id);

    // A label still waiting to be picked blocks it too, a picker cannot pick from an empty location.
    $deliveryNoteItem->update(['quantity_required' => 5, 'quantity_picked' => 1]);
    $deliveryNoteItem->deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);

    expect($action->countUnpickedLabels($tradeUnit))->toEqual(4.0)
        ->and($action->handle(apply: true)['blocked'])->toBeTrue()
        ->and($locationOrgStock->refresh()->quantity)->toEqual(500);

    // Once picked, the stock is written off through an audited movement and the SKO discontinued.
    $deliveryNoteItem->update(['quantity_picked' => 5]);

    $movementsBefore = $labelOrgStock->orgStockMovements()->count();
    $result          = $action->handle(apply: true);

    expect($result['blocked'])->toBeFalse()
        ->and($result['written_off'])->toBeGreaterThan(0)
        ->and($locationOrgStock->refresh()->quantity)->toEqual(0)
        ->and($labelOrgStock->refresh()->state)->toBe(OrgStockStateEnum::DISCONTINUED)
        ->and($labelOrgStock->orgStockMovements()->count())->toBe($movementsBefore + $result['written_off']);

    $movement = $labelOrgStock->orgStockMovements()
        ->where('location_id', $locationOrgStock->location_id)
        ->latest('id')
        ->first();

    expect($movement->reason)->toBe(OrgStockMovementReasonEnum::DATA_FIX)
        ->and((float) $movement->quantity)->toEqual(-500.0)
        ->and((float) $movement->audited_quantity)->toEqual(0.0);
});

test('a redefined pack does not change what an already sold box means', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);

    $transaction = $item->transaction;
    $product     = $transaction->model;

    $required = fn () => (float)\App\Actions\Dispatching\DeliveryNoteItem\SyncDeliveryNoteItemsRequiredPickQuantity::make()
        ->getQuantityRequired($item->orgStock()->first(), \App\Models\Dispatching\DeliveryNoteItem::find($item->id));

    $unitsSold = (float)$product->units;
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')->updateOrInsert(
        ['product_id' => $product->id, 'org_stock_id' => $item->org_stock_id],
        ['quantity' => 3]
    );

    $soldAs = \App\Models\Catalogue\HistoricAsset::create([
        'group_id'        => $product->group_id,
        'organisation_id' => $product->organisation_id,
        'asset_id'        => $product->asset_id,
        'status'          => true,
        'model_type'      => 'Product',
        'model_id'        => $product->id,
        'code'            => $product->code,
        'name'            => $product->name,
        'price'           => $product->price,
        'unit'            => $product->unit,
        'units'           => $unitsSold,
    ]);
    \Illuminate\Support\Facades\DB::table('transactions')->where('id', $transaction->id)
        ->update(['historic_asset_id' => $soldAs->id]);

    $beforeRedefinition = $required();
    expect($beforeRedefinition)->toBeGreaterThan(0.0);

    /*
     * The pack is doubled — twice the units, twice the pick — written straight to the
     * tables because hydrators derive units and a product update mints a fresh historic
     * asset, either of which would replace the pack this order was sold at. What the
     * customer bought has not changed, so neither may the quantity to pick.
     */
    \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)
        ->update(['units' => $unitsSold * 2]);
    \Illuminate\Support\Facades\DB::table('product_has_org_stocks')
        ->where('product_id', $product->id)->where('org_stock_id', $item->org_stock_id)
        ->update(['quantity' => 6]);
    \Illuminate\Support\Facades\DB::table('transactions')->where('id', $transaction->id)
        ->update(['historic_asset_id' => $soldAs->id]);

    expect($required())->toBe($beforeRedefinition);
});

test('a short picked line still has to be packed before the note is done', function () {
    /*
     * The picked units of a short-picked line were excused from packing entirely, so scanning the
     * last whole item promoted the note and swept them in as auto_packed - nobody ever confirmed
     * them at the bench, and the parcel could leave without them.
     */
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    settleSiblingDeliveryNoteItems($deliveryNote, $item);

    $short                     = $item->replicate(['has_waiting_warehouse', 'has_waiting_crm']);
    $short->quantity_required  = 15;
    $short->quantity_picked    = 10;
    $short->quantity_not_picked = 5;
    $short->quantity_packed    = null;
    $short->is_handled         = true;
    $short->is_dirty           = false;
    $short->save();

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);

    giveParcelDimensions($item->deliveryNote);
    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemPacking::make()->action($item->refresh(), $this->user);

    expect($deliveryNote->fresh()->state)->not->toBe(DeliveryNoteStateEnum::PACKED)
        ->and((float)$short->fresh()->quantity_packed)->toEqual(0.0);
});

test('the packer can still set a batch code once picking is over', function (DeliveryNoteStateEnum $state) {
    [$deliveryNote, $deliveryNoteItem] = handlingDeliveryNoteWithPicking($this);

    StoreBatchCode::make()->action($this->warehouse, [
        'code'         => 'BC-'.Str::random(6),
        'org_stock_id' => $deliveryNoteItem->org_stock_id,
        'expiry_date'  => now()->addYear(),
    ]);

    $packer = User::factory()->create(['group_id' => $this->organisation->group_id]);

    $deliveryNote->update([
        'state'          => $state,
        'packer_user_id' => $packer->id,
    ]);
    $deliveryNote->refresh();

    actingAs($packer);
    session()->forget('temp_handling_delivery_note');
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));
    request()->setUserResolver(fn () => $packer);

    $table = new InertiaTable(request());
    IndexDeliveryNoteItems::make()->tableStructure($deliveryNote, isEditable: true)($table);

    $columns = (new \ReflectionProperty(InertiaTable::class, 'columns'))->getValue($table);

    expect($columns->pluck('key'))->toContain('picking_locations');

    $item = IndexDeliveryNoteItems::run($deliveryNote)->firstWhere('id', $deliveryNoteItem->id);
    $picking = Arr::first(DeliveryNoteItemsResource::make($item)->toArray(request())['picking_locations']);

    expect($picking['show_batch_code_ui'])->toBeTrue()
        ->and($picking['batch_code_id'])->toBeNull();
})->with([
    DeliveryNoteStateEnum::PACKING,
    DeliveryNoteStateEnum::PACKED,
    DeliveryNoteStateEnum::FINALISED,
]);

test('non dropshipping delivery note needs parcel dimensions before it can be packed', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    expect($this->shop->type)->not->toBe(\App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    $deliveryNote->update(['parcels' => [['weight' => 1, 'dimensions' => [null, null, null]]]]);

    patch(route('grp.models.delivery_note.state.packed', $deliveryNote->id))
        ->assertSessionHasErrors('parcels');

    StorePacking::make()->action($item->refresh(), $this->user, []);
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKING);

    $deliveryNote->update(['parcels' => [['weight' => 1, 'dimensions' => [30, 20, 10]]]]);
    patch(route('grp.models.delivery_note.state.packed', $deliveryNote->id))
        ->assertSessionHasNoErrors();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKED);
});

test('a product made of parts counts complete sets when indivisible and each part by its value otherwise (HELP-3548)', function () {
    $parts = collect([
        (object)['quantity_required' => 1, 'quantity_picked' => 0, 'sku_commercial_value' => 10.95],
        (object)['quantity_required' => 1, 'quantity_picked' => 1, 'sku_commercial_value' => 1.69],
        (object)['quantity_required' => 1, 'quantity_picked' => 1, 'sku_commercial_value' => 5.29],
    ]);
    $generateInvoiceFromOrder = \App\Actions\Ordering\Order\GenerateInvoiceFromOrder::make();

    expect($generateInvoiceFromOrder->getPickedFraction($parts, true))->toBe(0.0)
        ->and(round($generateInvoiceFromOrder->getPickedFraction($parts, false), 4))->toBe(round(6.98 / 17.93, 4));

    $parts[1]->sku_commercial_value = null;
    expect(round($generateInvoiceFromOrder->getPickedFraction($parts, false), 4))->toBe(round(2 / 3, 4));
});

function deliveryNoteWithOnePartNotFound($ctx): array
{
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($ctx);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->delete();
    StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($ctx)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    $deliveryNote->deliveryNoteItems()
        ->whereKeyNot($item->id)
        ->update(['is_handled' => true, 'is_dirty' => false, 'quantity_picked' => 0, 'quantity_not_picked' => 10]);

    return [$deliveryNote->refresh(), $item];
}

test('parts of a divisible set go out when another part is not found (HELP-3548)', function () {
    [$deliveryNote] = deliveryNoteWithOnePartNotFound($this);

    expect(UpdateDeliveryNoteStateToPicked::run($deliveryNote)->state)->toBe(DeliveryNoteStateEnum::PICKED);
});

test('a set sold only complete waits until its other parts are put back, then refunds the whole product (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($deliveryNote->incompleteSetItems()->pluck('id')->all())->toBe([$item->id]);

    $partsToPutBack = \App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote::make()->getPutBackIncompleteSetsAction($deliveryNote)['parts'];
    $pickedLocation = $item->pickings()->with('location')->first()->location;

    expect($partsToPutBack)->toBe([[
        'code'      => $item->orgStock->code,
        'name'      => $item->orgStock->name,
        'quantity'  => (float)$item->quantity_picked,
        'locations' => [$pickedLocation->code],
    ]]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    $item->refresh();
    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and((float)$item->quantity_picked)->toBe(0.0)
        ->and($item->is_handled)->toBeTrue()
        ->and((float)$item->transaction->refresh()->net_amount)->toBe(0.0);
});

test('a set sold only complete marks its parts never picked as not picked in one go when another part is not found (HELP-3703)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);
    $item->pickings()->delete();
    $item->update(['quantity_picked' => 0, 'quantity_not_picked' => 0, 'is_handled' => false]);

    expect($deliveryNote->refresh()->incompleteSetItems()->pluck('id')->all())->toBe([$item->id])
        ->and(\App\Actions\Dispatching\DeliveryNote\UI\ShowDeliveryNote::make()->getPutBackIncompleteSetsAction($deliveryNote)['parts'])->toBe([]);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    $item->refresh();
    expect((float)$item->quantity_not_picked)->toBe((float)$item->quantity_required)
        ->and($item->is_handled)->toBeTrue()
        ->and($deliveryNote->refresh()->hasIncompleteSets())->toBeFalse();
});

test('a set sold only complete keeps its picked parts while another part waits for the warehouse (HELP-4639)', function () {
    $settings = $this->organisation->settings;
    data_set($settings, 'orders.allow_waiting', true);
    $this->organisation->update(['settings' => $settings]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $waitingPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    SetAsWaitingWarehouse::make()->action($waitingPart->refresh(), $this->user, ['quantity' => 10]);
    $item->transaction->model->update(['is_indivisible' => true]);
    $pickedBefore = (float)$item->refresh()->quantity_picked;

    expect($waitingPart->refresh()->is_handled)->toBeTrue()
        ->and($deliveryNote->refresh()->hasIncompleteSets())->toBeFalse();

    \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    expect((float)$item->refresh()->quantity_picked)->toBe($pickedBefore)
        ->and((float)$item->quantity_not_picked)->toBe(0.0);
});

test('a set sold only complete waiting on a part not found goes back to picking with that part to look for again (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $notFoundPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    StoreNotPickPicking::make()->action($notFoundPart, $this->user, []);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UndoWaitingDeliveryNote::make()->action($deliveryNote);
    $notFoundPart->refresh();

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and((float)$notFoundPart->quantity_not_picked)->toBe(0.0)
        ->and($notFoundPart->is_handled)->toBeFalse()
        ->and($deliveryNote->hasIncompleteSets())->toBeFalse()
        ->and((float)$item->refresh()->quantity_picked)->toBe(10.0);
});

test('a picking session offers to put back the parts of a set sold only complete picked beyond its complete sets (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $item->transaction->model->update(['is_indivisible' => true]);
    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $groupedRow = (new \App\Http\Resources\Dispatching\PickingSessionDeliveryNoteItemsGroupedResource((object)[
        'delivery_note_id'                  => $deliveryNote->id,
        'delivery_note_reference'           => $deliveryNote->reference,
        'delivery_note_slug'                => $deliveryNote->slug,
        'delivery_note_customer_notes'      => null,
        'delivery_note_public_notes'        => null,
        'delivery_note_private_warehouse_note' => 'Goes with the other parcel',
        'delivery_note_shipping_notes'      => null,
        'delivery_note_is_premium_dispatch' => false,
        'delivery_note_has_extra_packing'   => false,
    ]))->toArray(request());

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($groupedRow['delivery_note_private_warehouse_note'])->toBe('Goes with the other parcel')
        ->and($groupedRow['put_back_incomplete_sets']['route']['name'])->toBe('grp.models.delivery_note.state.put_back_incomplete_sets')
        ->and(collect($groupedRow['put_back_incomplete_sets']['parts'])->pluck('code')->all())->toBe([$item->orgStock->code]);
});

test('a picking session waiting on a set sold only complete shows the parts to put back and moves on once they are (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['is_handled' => true, 'quantity_picked' => 0]);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote->update(['private_warehouse_note' => 'Goes with the other parcel']);
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $groupedNote = \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsInPickingSessionGrouped::run($pickingSession)
        ->firstWhere('delivery_note_id', $deliveryNote->id);
    $incompleteSets = \App\Actions\Dispatching\PickingSession\UI\ShowPickingSession::make()->getIncompleteSets($pickingSession->refresh());
    $itemizedRow    = collect(\App\Http\Resources\Dispatching\PickingSessionDeliveryNoteItemsStateHandlingResource::collection(
        \App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsInPickingSessionStateActive::run($pickingSession)
    )->resolve())->firstWhere('id', $item->id);

    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED)
        ->and($itemizedRow['delivery_note_private_warehouse_note'])->toBe('Goes with the other parcel')
        ->and($groupedNote->delivery_note_private_warehouse_note)->toBe('Goes with the other parcel')
        ->and($incompleteSets)->toHaveCount(1)
        ->and($incompleteSets[0]['delivery_note_reference'])->toBe($deliveryNote->reference)
        ->and(collect($incompleteSets[0]['action']['parts'])->pluck('code')->all())->toBe([$item->orgStock->code])
        ->and($itemizedRow['indivisible_set']['product']['code'])->toBe($item->transaction->model->code);

    \App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts::make()->action($deliveryNote, $this->user);

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PICKED)
        ->and($pickingSession->refresh()->state)->not->toBe(PickingSessionStateEnum::HANDLING_BLOCKED)
        ->and(\App\Actions\Dispatching\PickingSession\UI\ShowPickingSession::make()->getIncompleteSets($pickingSession))->toBe([]);
});

test('a picking session waiting on a set sold only complete goes back to picking to look for the part not found (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $notFoundPart = StoreDeliveryNoteItem::make()->action($deliveryNote, [
        'delivery_note_id'  => $deliveryNote->id,
        'org_stock_id'      => makeOrgStock($this)->id,
        'transaction_id'    => $item->transaction_id,
        'quantity_required' => 10,
    ]);
    $deliveryNote->update(['state' => DeliveryNoteStateEnum::UNASSIGNED]);
    $pickingSession = StorePickingSession::make()->handle($this->warehouse, [
        'delivery_notes' => [$deliveryNote->id],
        'user_id'        => $this->user->id,
    ]);
    $pickingSession = StartPickPickingSession::run($pickingSession, []);
    StoreNotPickPicking::make()->action($notFoundPart->refresh(), $this->user, []);
    $item->transaction->model->update(['is_indivisible' => true]);

    $deliveryNote = UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $pickingSession->update(['state' => PickingSessionStateEnum::HANDLING_BLOCKED]);
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::HANDLING_BLOCKED);

    \App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::make()->action($pickingSession->refresh());

    expect($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::HANDLING)
        ->and((float)$notFoundPart->refresh()->quantity_not_picked)->toBe(0.0)
        ->and($notFoundPart->is_handled)->toBeFalse();
});

test('the picker of a waiting picking session may send it back to picking (HELP-3548)', function () {
    $pickingSession = (new \App\Models\Inventory\PickingSession())->forceFill([
        'user_id'         => $this->user->id,
        'warehouse_id'    => $this->warehouse->id,
        'organisation_id' => $this->organisation->id,
    ]);

    expect(\App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::canStepBack($this->user, $pickingSession))->toBeTrue()
        ->and(\App\Actions\Dispatching\PickingSession\UndoWaitingPickingSession::canStepBack(null, $pickingSession))->toBeFalse();
});

test('a set sold only complete with a part not found counts the product once in what customer services sees as out of stock (HELP-3548)', function () {
    [$deliveryNote, $item] = deliveryNoteWithOnePartNotFound($this);
    $deliveryNote->deliveryNoteItems()->whereKeyNot($item->id)->update(['quantity_not_picked' => 10]);
    $item->transaction->model->update(['is_indivisible' => true]);

    $order       = $deliveryNote->orders()->first()->refresh();
    $transaction = $item->transaction->refresh();
    $notPicked   = ShowOrder::make()->getOrderBoxStats($order)['products']['not_picked'];

    expect($notPicked['amount'])->toBe(round($transaction->net_amount * (1 + $order->tax_amount / $order->net_amount), 2))
        ->and($notPicked['expected_return'])->toBeLessThanOrEqual($notPicked['amount']);
});

test('the picking list shows which set sold only complete an item is a part of (HELP-3548)', function () {
    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    request()->setRouteResolver(fn () => new Route('GET', 'test', []));

    $product = $item->transaction->model;
    $product->update(['is_indivisible' => false]);

    $indivisibleSetOnPickingList = fn () => DeliveryNoteItemsStateHandlingResource::collection(
        IndexDeliveryNoteItemsStateHandling::run($deliveryNote, deliveryNoteItemId: $item->id)
    )->resolve()[0]['indivisible_set'];

    expect($indivisibleSetOnPickingList())->toBeNull();

    $tradeUnit = \App\Models\Goods\TradeUnit::firstOrFail();
    $product->tradeUnits()->syncWithoutDetaching([$tradeUnit->id => ['quantity' => 9]]);
    $product->update(['is_indivisible' => true]);

    $indivisibleSet = $indivisibleSetOnPickingList();
    $part           = collect($indivisibleSet['parts'])->firstWhere('code', $tradeUnit->code);

    $transaction = $item->transaction;

    expect($indivisibleSet['product'])->toBe(['code' => $product->code, 'name' => $product->name])
        ->and($indivisibleSet['transaction_id'])->toBe($transaction->id)
        ->and($indivisibleSet['sets_ordered'])->toBe((float) $transaction->quantity_ordered + (float) $transaction->quantity_bonus)
        ->and($indivisibleSet['route'])->toBeNull()
        ->and($part)->toBe(['code' => $tradeUnit->code, 'name' => $tradeUnit->name, 'quantity' => 9.0]);
});

test('warehouse staff give an insert the file the customer uploaded later, and customer services cannot', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $type           = \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::THANK_YOU_CARD;
    $scope          = [
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'type'            => $type,
        'name'            => 'Thank you card',
        'data'            => [],
    ];
    $preference = \App\Models\Billables\ModelHasLeaflet::create([
        ...$scope,
        'model_type' => 'Customer',
        'model_id'   => $deliveryNote->customer_id,
        'leaflet_id' => \App\Actions\Billables\Leaflet\StoreLeaflet::make()->action($deliveryNote->shop, ['name' => 'Thank you card', 'type' => $type->value, 'price' => 1])->id,
        'media_id'   => createAttachedMedia('Customer', $deliveryNote->customer_id, 'pull-media-'.Str::lower(Str::random(6)))->id,
        'state'      => \App\Enums\Catalogue\Leaflet\LeafletStateEnum::ACTIVE,
    ]);
    $leaflet = \App\Models\Dispatching\DeliveryNoteLeaflet::create([...$scope, 'delivery_note_id' => $deliveryNote->id]);
    $pull    = fn () => $this->patch(route('grp.models.delivery_note_leaflet.pull_media', $leaflet->id));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["orders.{$this->shop->id}.edit"]);
        $pull()->assertForbidden();
        expect($leaflet->fresh()->media_id)->toBeNull();

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.edit"]);
        $pull()->assertRedirect()->assertSessionHasNoErrors();
        expect($leaflet->fresh()->media_id)->toBe($preference->media_id)
            ->and($leaflet->fresh()->data['media_pulled_from_preference_by_user'])->toBe($this->user->id);
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('an insert prints from the browser as an A6 PDF and counts as printed, HELP-3891', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $leaflet        = \App\Models\Dispatching\DeliveryNoteLeaflet::create([
        'group_id'         => $deliveryNote->group_id,
        'organisation_id'  => $deliveryNote->organisation_id,
        'shop_id'          => $deliveryNote->shop_id,
        'delivery_note_id' => $deliveryNote->id,
        'type'             => \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::PERSONALISED_MESSAGE,
        'name'             => 'Personalised message',
        'message'          => 'Thank you for your order',
        'data'             => [],
    ]);
    $print = fn () => $this->post(route('grp.models.delivery_note_leaflet.print_in_browser', $leaflet->id));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["orders.{$this->shop->id}.edit"]);
        $print()->assertForbidden();
        expect($leaflet->fresh()->state)->toBe(\App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum::PENDING_PRINT);

        actingAsUserWithOnlyPermissions($this->user, ["dispatching.{$this->warehouse->id}.edit"]);
        $response = $print()->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF')
            ->and($response->getContent())->toMatch('/\/MediaBox\s*\[0 0 297\.6\d* 419\.5\d*\]/')
            ->and($leaflet->fresh()->state)->toBe(\App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum::PRINTED)
            ->and($leaflet->fresh()->printed_by_user_id)->toBe($this->user->id);
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('flags a SKO whose weighed parcels disagree with its weight, ignoring shared boxes and needing three parcels, and clears it once the weight is corrected', function () {
    $orgStock = makeOrgStock($this);
    DB::table('stocks')->where('id', $orgStock->stock_id)->update(['gross_weight' => 1000]);
    $transaction = $this->order->transactions()->first();

    $makeParcel = function (float $parcelKilograms) use ($orgStock, $transaction) {
        $deliveryNote = makeDeliveryNote($this);
        StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => 1,
        ]);
        DB::table('delivery_note_items')->where('delivery_note_id', $deliveryNote->id)->update(['quantity_dispatched' => 1]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'            => DeliveryNoteStateEnum::DISPATCHED->value,
            'dispatched_at'    => now()->subDay(),
            'estimated_weight' => 1000,
            'parcels'          => json_encode([['weight' => $parcelKilograms, 'dimensions' => [20, 20, 15]]]),
        ]);
    };

    $makeParcel(3.15);
    $makeParcel(3.25);
    $makeParcel(1.0);

    FlagOrgStocksWithWrongWeight::run($this->organisation);
    expect($orgStock->refresh()->has_wrong_weight)->toBeFalse()
        ->and($orgStock->measured_weight)->toBeNull();

    $makeParcel(3.05);
    $makeParcel(20.0);
    $makeParcel(20.0);

    FlagOrgStocksWithWrongWeight::run($this->organisation);
    $orgStock->refresh();

    expect($orgStock->has_wrong_weight)->toBeTrue()
        ->and($orgStock->measured_weight)->toBe(3000)
        ->and($orgStock->measured_weight_parcels)->toBe(3);

    actingAs($this->adminGuest->getUser());
    $this->get(route('grp.org.warehouses.show.inventory.org_stocks.wrong_weights.index', [$this->organisation->slug, $this->warehouse->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Inventory/OrgStocksWithWrongWeight')
            ->where('orgStocks.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['code'] == $orgStock->code && $row['difference'] == 2000)));

    DB::table('stocks')->where('id', $orgStock->stock_id)->update(['gross_weight' => 3000]);
    FlagOrgStocksWithWrongWeight::run($this->organisation);

    expect($orgStock->refresh()->has_wrong_weight)->toBeFalse()
        ->and($orgStock->measured_weight)->toBe(3000);
});

test('learns the packed litres of a SKO from recorded parcels and sets the packing target of wholesale delivery notes, HELP-4810', function () {
    $bulkySko = makeOrgStock($this);
    $heavySko = makeOrgStock($this);
    DB::table('stocks')->where('id', $bulkySko->stock_id)->update(['gross_weight' => 1000]);
    DB::table('stocks')->where('id', $heavySko->stock_id)->update(['gross_weight' => 9000]);
    $transaction = $this->order->transactions()->first();

    $addLine = function (DeliveryNote $deliveryNote, OrgStock $orgStock, float $quantity) use ($transaction) {
        StoreDeliveryNoteItem::make()->action($deliveryNote, [
            'delivery_note_id'  => $deliveryNote->id,
            'org_stock_id'      => $orgStock->id,
            'transaction_id'    => $transaction->id,
            'quantity_required' => $quantity,
        ]);
    };

    $packedNote = function (array $parcels, int $estimatedWeight, string $shopType = 'b2b') use ($bulkySko, $addLine) {
        $deliveryNote = makeDeliveryNote($this);
        $addLine($deliveryNote, $bulkySko, 2);
        DB::table('delivery_note_items')->where('delivery_note_id', $deliveryNote->id)->update(['quantity_dispatched' => 2, 'estimated_picked_weight' => 2000]);
        DB::table('delivery_notes')->where('id', $deliveryNote->id)->update([
            'state'            => DeliveryNoteStateEnum::DISPATCHED->value,
            'shop_type'        => $shopType,
            'dispatched_at'    => now()->subDay(),
            'estimated_weight' => $estimatedWeight,
            'parcels'          => json_encode($parcels),
        ]);
    };

    $packedNote([['weight' => 2.3, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.2, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.1, 'dimensions' => [40, 30, 20]]], 2000);
    $packedNote([['weight' => 2.0, 'dimensions' => [90, 90, 90]]], 2000);
    $packedNote([['weight' => 2.4, 'dimensions' => [10, 10, 10]]], 2000, 'dropshipping');
    $packedNote([['weight' => 'x', 'dimensions' => [90, 90, 90]]], 2000);

    LearnOrgStocksPackedVolume::run($this->organisation);
    $bulkySko->refresh();

    expect((float) $bulkySko->packed_volume)->toBe(12.0)
        ->and($bulkySko->packed_volume_samples)->toBe(3)
        ->and($heavySko->refresh()->packed_volume)->toBeNull();

    DB::table('org_stocks')->where('id', $heavySko->id)->update(['packed_volume' => 2]);

    $deliveryNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $deliveryNote->id)->update(['shop_type' => 'b2b']);
    $deliveryNote->refresh();
    $addLine($deliveryNote, $bulkySko, 10);
    $deliveryNote->refresh();

    expect($deliveryNote->estimated_boxes)->toBe(3)
        ->and($deliveryNote->boxes_estimate['not_learnt_share'])->toEqual(0)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(3)
        ->and($deliveryNote->boxes_estimate['box'])->toEqual(['length' => 38, 'width' => 38, 'height' => 38, 'max_weight' => 20]);

    $addLine($deliveryNote, $heavySko, 5);
    $deliveryNote->refresh();

    expect($deliveryNote->estimated_boxes)->toBe(4)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(4);

    DB::table('delivery_notes')->where('id', $deliveryNote->id)->update(['state' => DeliveryNoteStateEnum::HANDLING->value]);
    $deliveryNote->refresh();
    UpdateWarehouse::make()->action($this->warehouse, ['packing_box_length' => 60, 'packing_box_width' => 40, 'packing_box_height' => 40, 'packing_box_max_weight' => 30]);
    $deliveryNote->load('warehouse');
    EstimateDeliveryNoteBoxes::run($deliveryNote);
    $deliveryNote->refresh();

    expect($this->warehouse->refresh()->settings['packing_box'])->toEqual(['length' => 60, 'width' => 40, 'height' => 40, 'max_weight' => 30])
        ->and($deliveryNote->estimated_boxes)->toBe(3)
        ->and($deliveryNote->boxes_estimate['first']['boxes'])->toBe(4)
        ->and(app(ShowDeliveryNote::class)->getPackingTarget($deliveryNote))->toMatchArray([
            'boxes'        => 3,
            'max_weight'   => 30,
            'box_size'     => '60×40×40',
            'first_boxes'  => 4,
        ]);

    $notLearntSko = makeOrgStock($this);
    DB::table('stocks')->where('id', $notLearntSko->stock_id)->update(['gross_weight' => 500]);
    $notLearntNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $notLearntNote->id)->update(['shop_type' => 'b2b']);
    $addLine($notLearntNote->refresh(), $notLearntSko, 4);

    expect($notLearntNote->refresh()->estimated_boxes)->toBe(1)
        ->and($notLearntNote->boxes_estimate['not_learnt_share'])->toEqual(1);

    $weightlessSko = makeOrgStock($this);
    DB::table('stocks')->where('id', $weightlessSko->stock_id)->update(['gross_weight' => 0]);
    $addLine($notLearntNote, $weightlessSko, 1);
    $notLearntNote->refresh();
    $estimatedAt = $notLearntNote->boxes_estimate['estimated_at'];

    $this->travel(5)->minutes();
    EstimateDeliveryNoteBoxes::run($notLearntNote);

    expect($notLearntNote->refresh()->boxes_estimate['unknown_items'])->toBe([$weightlessSko->code])
        ->and($notLearntNote->boxes_estimate['estimated_at'])->toBe($estimatedAt);
    $this->travelBack();

    $dropshippingNote = makeDeliveryNote($this);
    DB::table('delivery_notes')->where('id', $dropshippingNote->id)->update(['shop_type' => 'dropshipping']);
    $addLine($dropshippingNote->refresh(), $bulkySko, 10);

    expect($dropshippingNote->refresh()->estimated_boxes)->toBeNull();

    UpdateWarehouse::make()->action($this->warehouse, ['packing_box_length' => 38, 'packing_box_width' => 38, 'packing_box_height' => 38, 'packing_box_max_weight' => 20]);
});

test('a marketplace order gets the shop default packaging when it goes to the warehouse, not when a page is opened, INI-290', function () {
    [, , $shop] = createOwnShop('ini-290-dropshipping');
    $shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    [, $product] = createProduct($shop);
    $customer    = createOwnCustomer($shop, 'ini-290-dropshipping');

    $defaultPackaging = \App\Actions\Billables\Packaging\StorePackaging::make()->action($shop, [
        'code'        => 'STD-'.strtoupper(Str::random(6)),
        'family_code' => 'STD',
        'name'        => 'Standard packaging',
        'type'        => \App\Enums\Catalogue\Packaging\PackagingTypeEnum::STANDARD->value,
        'price'       => 0,
        'state'       => \App\Enums\Catalogue\Packaging\PackagingStateEnum::ACTIVE->value,
    ]);
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], [
        'packaging_and_inserts' => ['enabled' => true, 'default_packaging_id' => $defaultPackaging->id],
    ])]);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);
    StoreTransaction::make()->action($order, $product->historicAsset, Transaction::factory()->definition());
    $order = SubmitOrder::make()->action($order);

    expect($order->refresh()->packaging_id)->toBeNull();

    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);

    expect($order->refresh()->packaging_id)->toBe($defaultPackaging->id)
        ->and($deliveryNote->packaging_id)->toBe($defaultPackaging->id)
        ->and($order->transactions()->where('model_type', 'Packaging')->where('model_id', $defaultPackaging->id)->count())->toBe(1);
});

test('packing the last item of a note with an unprinted insert leaves the note in packing, INI-291', function () {
    $this->shop->update([
        'type'     => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING,
        'settings' => array_merge($this->shop->settings ?? [], ['packaging_and_inserts' => ['enabled' => true]]),
    ]);

    [$deliveryNote, $item] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote);
    \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote->refresh());

    \App\Models\Dispatching\DeliveryNoteLeaflet::create([
        'group_id'         => $deliveryNote->group_id,
        'organisation_id'  => $deliveryNote->organisation_id,
        'shop_id'          => $deliveryNote->shop_id,
        'delivery_note_id' => $deliveryNote->id,
        'type'             => \App\Enums\Catalogue\Leaflet\LeafletTypeEnum::PERSONALISED_MESSAGE,
        'name'             => 'Personalised message',
        'message'          => 'Thank you for your order',
        'data'             => [],
    ]);

    expect($deliveryNote->refresh()->hasUnprintedLeaflets())->toBeTrue();

    \App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemPacking::make()->action($item->refresh(), $this->user, null);

    expect((float)$item->refresh()->quantity_packed)->toBe((float)$item->quantity_picked)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::PACKING);
});

function help5278PackagingFixture(): array
{
    [, , $shop] = createOwnShop('help-5278-packaging');
    $shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    $suffix = strtoupper(Str::random(5));

    $orgStock = function (string $code, float $available) use ($shop) {
        $stock    = StoreStock::make()->action($shop->group, array_merge(Stock::factory()->definition(), ['code' => $code, 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
        $orgStock = StoreOrgStock::make()->action($shop->organisation, $stock);
        $orgStock->update(['quantity_available' => $available]);

        return $orgStock;
    };

    $packaging = fn (string $code, string $family, float $price, ?OrgStock $orgStock) => tap(
        \App\Actions\Billables\Packaging\StorePackaging::make()->action($shop, [
            'code'        => $code,
            'family_code' => $family,
            'name'        => "$family box $code",
            'type'        => \App\Enums\Catalogue\Packaging\PackagingTypeEnum::STANDARD->value,
            'price'       => $price,
            'state'       => \App\Enums\Catalogue\Packaging\PackagingStateEnum::ACTIVE->value,
        ]),
        fn ($packaging) => $packaging->update(['org_stock_id' => $orgStock?->id])
    )->refresh();

    $standard = $packaging("STD-$suffix", "STD-$suffix", 0, null);
    $shop->update(['settings' => array_replace_recursive($shop->settings ?? [], [
        'packaging_and_inserts' => ['enabled' => true, 'default_packaging_id' => $standard->id],
    ])]);

    $smallStock = $orgStock("GBS-$suffix", 10);
    $largeStock = $orgStock("GBL-$suffix", 5);
    $soldOut    = $orgStock("GBX-$suffix", 0);

    return [
        'shop'     => $shop->refresh(),
        'standard' => $standard,
        'small'    => $packaging("GBS-$suffix", "GIFT-$suffix", 4, $smallStock),
        'large'    => $packaging("GBL-$suffix", "GIFT-$suffix", 5, $largeStock),
        'soldOut'  => $packaging("GBX-$suffix", "SOLD-$suffix", 6, $soldOut),
    ];
}

function help5278Order(\App\Models\Catalogue\Shop $shop, ?\App\Models\Billables\Packaging $packaging): Order
{
    [, $product] = createProduct($shop);
    $customer    = createOwnCustomer($shop, 'help-5278-packaging');

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);
    StoreTransaction::make()->action($order, $product->historicAsset, Transaction::factory()->definition());

    if ($packaging) {
        \App\Actions\Ordering\Order\UpdateOrderPackaging::make()->action($order->refresh(), ['packaging_id' => $packaging->id, 'leaflet_ids' => []]);
    }

    return SubmitOrder::make()->action($order->refresh());
}

test('a packaging linked to a SKO is picked from stock, one per delivery note, and follows a swap to another size, HELP-5278', function () {
    $fixture = help5278PackagingFixture();

    $deliveryNote   = SendOrderToWarehouse::make()->action(help5278Order($fixture['shop'], $fixture['small']), ['warehouse_id' => $this->warehouse->id]);
    $packagingItems = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->get();

    expect($packagingItems())->toHaveCount(1)
        ->and($packagingItems()->first()->org_stock_id)->toBe($fixture['small']->org_stock_id)
        ->and((float) $packagingItems()->first()->quantity_required)->toBe(1.0)
        ->and($packagingItems()->first()->transaction->model_id)->toBe($fixture['small']->id);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);
    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);

    expect($packagingItems())->toHaveCount(1)
        ->and($packagingItems()->first()->org_stock_id)->toBe($fixture['large']->org_stock_id)
        ->and($packagingItems()->first()->transaction->model_id)->toBe($fixture['large']->id);

    $unlinkedNote = SendOrderToWarehouse::make()->action(help5278Order($fixture['shop'], $fixture['standard']), ['warehouse_id' => $this->warehouse->id]);

    expect($unlinkedNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->count())->toBe(0);
});

test('a packaging family with no size in stock is not offered and cannot be chosen, HELP-5278', function () {
    $fixture  = help5278PackagingFixture();
    $order    = help5278Order($fixture['shop'], null);
    $customer = $order->customer;

    $options = \App\Actions\Retina\Dropshipping\Orders\GetRetinaOrderPackagingData::run($fixture['shop'], $customer, $order->refresh())['packagingOptions'];

    expect(collect($options)->pluck('family_code')->all())->toContain($fixture['small']->family_code)
        ->not->toContain($fixture['soldOut']->family_code);

    $fixture['small']->orgStock->update(['quantity_available' => 0]);
    $options = collect(\App\Actions\Retina\Dropshipping\Orders\GetRetinaOrderPackagingData::run($fixture['shop'], $customer, $order->refresh())['packagingOptions']);

    expect($options->firstWhere('family_code', $fixture['small']->family_code)['value'])->toBe($fixture['large']->id);

    $creatingOrder = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, [
        'reference'        => 'O'.Str::random(8),
        'date'             => date('Y-m-d'),
        'customer_id'      => $customer->id,
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ], strict: false);

    expect(fn () => \App\Actions\Ordering\Order\UpdateOrderPackaging::make()->action($creatingOrder->refresh(), ['packaging_id' => $fixture['soldOut']->id, 'leaflet_ids' => []]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('a packaging is linked to its SKO by code from the edit form, HELP-5278', function () {
    $fixture   = help5278PackagingFixture();
    $packaging = $fixture['standard'];

    \App\Actions\Billables\Packaging\UpdatePackaging::make()->action($packaging, ['org_stock_code' => $fixture['large']->orgStock->code]);
    expect($packaging->refresh()->org_stock_id)->toBe($fixture['large']->org_stock_id);

    \App\Actions\Billables\Packaging\UpdatePackaging::make()->action($packaging, ['org_stock_code' => null]);
    expect($packaging->refresh()->org_stock_id)->toBeNull();
});

test('a packaging box comes off the shelf when picked, goes back when swapped on a picked note, and is invoiced once, HELP-5278', function () {
    $fixture      = help5278PackagingFixture();
    $order        = help5278Order($fixture['shop'], $fixture['small']);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $deliveryNote->deliveryNoteItems()->whereNull('data->packaging_id')->delete();

    $shelf = fn (\App\Models\Billables\Packaging $packaging) => StoreLocationOrgStock::make()->action(
        orgStock: $packaging->orgStock,
        location: StoreLocation::make()->action($this->warehouse, Location::factory()->definition()),
        modelData: ['quantity' => 10, 'type' => LocationStockTypeEnum::PICKING, 'fetched_at' => now()],
        strict: false
    );
    $smallShelf = $shelf($fixture['small']);
    $largeShelf = $shelf($fixture['large']);

    $deliveryNote = UpdateDeliveryNoteStateToInQueue::make()->action($deliveryNote->refresh(), $this->user);
    $deliveryNote = StartHandlingDeliveryNote::make()->action($deliveryNote, $this->user);

    $pickBox = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->firstOrFail();

    StorePicking::make()->action($pickBox(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $smallShelf->id,
        'quantity'              => 1,
    ]);
    expect((float) $smallShelf->refresh()->quantity)->toBe(9.0);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    expect($deliveryNote->state)->toBe(DeliveryNoteStateEnum::PICKED);

    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);

    expect((float) $smallShelf->refresh()->quantity)->toBe(10.0)
        ->and($pickBox()->org_stock_id)->toBe($fixture['large']->org_stock_id)
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING);

    StorePicking::make()->action($pickBox(), $this->user, [
        'picker_user_id'        => $this->user->id,
        'location_org_stock_id' => $largeShelf->id,
        'quantity'              => 1,
    ]);
    expect((float) $largeShelf->refresh()->quantity)->toBe(9.0);

    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\UpdateDeliveryNoteStateToPicked::run($deliveryNote->refresh());
    $deliveryNote = \App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote::make()->action($deliveryNote, $this->user);
    giveParcelDimensions($deliveryNote);
    StorePacking::make()->action($pickBox(), $this->user, []);
    $deliveryNote = UpdateDeliveryNoteStatePacked::make()->action($deliveryNote->refresh(), $this->user);
    $shipper      = StoreShipper::make()->action($deliveryNote->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);
    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);
    \App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote::make()->action($deliveryNote->refresh());

    $invoice = $order->refresh()->invoices()->firstOrFail();
    $boxes   = $invoice->invoiceTransactions()->where('model_type', 'Packaging')->get();

    expect($boxes)->toHaveCount(1)
        ->and($boxes->first()->model_id)->toBe($fixture['large']->id)
        ->and((float) $boxes->first()->net_amount)->toBe(5.0);
});

test('customer services change the box of an order already in the warehouse, to an exact size or back to the standard packaging, until it is being packed, HELP-5278', function () {
    $fixture      = help5278PackagingFixture();
    $order        = help5278Order($fixture['shop'], $fixture['small']);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);
    $boxLines     = fn () => $deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->pluck('org_stock_id')->all();
    $inserts      = fn () => \App\Actions\Ordering\Order\UI\GetOrderPackagingInserts::run($order->refresh(), true);
    $change       = fn (\App\Models\Billables\Packaging $packaging) => \App\Actions\Ordering\Order\UpdateOrderInserts::make()->action($order->refresh(), ['packaging_id' => $packaging->id, 'leaflet_ids' => []]);

    expect($inserts()['can_change_packaging'])->toBeTrue()
        ->and($inserts()['packaging_label'])->toBe($fixture['small']->name)
        ->and(collect($inserts()['packaging_options'])->flatMap(fn (array $family) => $family['items'])->pluck('value')->all())
        ->toContain($fixture['small']->id, $fixture['large']->id, $fixture['standard']->id)
        ->not->toContain($fixture['soldOut']->id);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING]);
    \App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNotePackaging::make()->action($deliveryNote->refresh(), ['packaging_id' => $fixture['large']->id]);
    expect($order->refresh()->data['ordered_packaging_id'])->toBe($fixture['small']->id);

    $change($fixture['standard']);
    expect($boxLines())->toBe([])
        ->and($deliveryNote->refresh()->packaging_id)->toBe($fixture['standard']->id)
        ->and($order->refresh()->packaging_id)->toBe($fixture['standard']->id)
        ->and($order->data)->not->toHaveKey('ordered_packaging_id')
        ->and($order->transactions()->where('model_type', 'Packaging')->pluck('model_id')->all())->toBe([$fixture['standard']->id]);

    $fixture['large']->orgStock->update(['quantity_available' => 5]);
    $change($fixture['large']);
    expect($boxLines())->toBe([$fixture['large']->org_stock_id])
        ->and($deliveryNote->refresh()->packaging_id)->toBe($fixture['large']->id);

    $fixture['small']->orgStock->update(['quantity_available' => 0]);
    expect(fn () => $change($fixture['small']))->toThrow(\Illuminate\Validation\ValidationException::class);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::PACKING]);
    $change($fixture['standard']);
    expect($inserts()['can_change_packaging'])->toBeFalse()
        ->and($order->refresh()->packaging_id)->toBe($fixture['large']->id)
        ->and($boxLines())->toBe([$fixture['large']->org_stock_id]);
});

test('customer services change the box of an order whose delivery note is waiting, and the note goes back to picking', function () {
    $fixture      = help5278PackagingFixture();
    $order        = help5278Order($fixture['shop'], $fixture['small']);
    $deliveryNote = SendOrderToWarehouse::make()->action($order, ['warehouse_id' => $this->warehouse->id]);

    $deliveryNote->update(['state' => DeliveryNoteStateEnum::HANDLING_BLOCKED, 'handling_blocked_at' => now()]);
    $order->refresh()->update(['state' => OrderStateEnum::HANDLING_BLOCKED]);

    \App\Actions\Ordering\Order\UpdateOrderInserts::make()->action($order->refresh(), ['packaging_id' => $fixture['large']->id, 'leaflet_ids' => []]);

    expect($deliveryNote->deliveryNoteItems()->whereNotNull('data->packaging_id')->pluck('org_stock_id')->all())->toBe([$fixture['large']->org_stock_id])
        ->and($deliveryNote->refresh()->state)->toBe(DeliveryNoteStateEnum::HANDLING)
        ->and($deliveryNote->handling_blocked_at)->toBeNull()
        ->and($deliveryNote->packaging_id)->toBe($fixture['large']->id)
        ->and($order->refresh()->state)->toBe(OrderStateEnum::HANDLING)
        ->and($order->packaging_id)->toBe($fixture['large']->id);
});
