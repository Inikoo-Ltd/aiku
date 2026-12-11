<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:28
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\GoodsIn\StockDelivery\StoreStockDelivery;
use App\Actions\GoodsIn\StockDeliveryItem\StoreStockDeliveryItem;
use App\Actions\Inventory\OrgStockHasOrgSupplierProduct\AttachOrgSupplierProductToOrgStock;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Procurement\PurchaseOrderTransaction\CancelPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransactionReplacement;
use App\Actions\SupplyChain\Agent\StoreAgent;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoCancelPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\UpdatePurchaseOrderTransaction;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\post;

require_once __DIR__.'/../Support/ProcurementHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = group();
    $this->stocks       = createStocks($this->group);
    $this->orgStocks    = createOrgStocks($this->organisation, $this->stocks);
    $this->stock        = $this->stocks[0];
});

/**
 * A submitted order of an independent supplier with one line, whose units were checked on a delivery.
 *
 * @return array{0: OrgSupplier, 1: SupplierProduct, 2: OrgSupplierProduct, 3: PurchaseOrder, 4: PurchaseOrderTransaction}
 */
function replacementFixture(object $test, float $orderedUnits = 10, ?float $checkedUnits = 10): array
{
    [$orgSupplier, $supplierProduct, $orgSupplierProduct] = independentOrgSupplierFixture($test);
    AttachOrgSupplierProductToOrgStock::make()->action($test->orgStocks[0], $orgSupplierProduct);

    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, [], strict: false);
    $line          = StorePurchaseOrderTransaction::make()->addOrgSupplierProduct($purchaseOrder, $orgSupplierProduct, ['quantity_ordered' => $orderedUnits]);
    $purchaseOrder = UpdatePurchaseOrderStateToSubmitted::make()->handle($purchaseOrder->refresh());

    if ($checkedUnits !== null) {
        $stockDelivery = StoreStockDelivery::make()->action($orgSupplier, ['reference' => 'SD-'.$purchaseOrder->id, 'date' => date('Y-m-d')]);
        $item          = StoreStockDeliveryItem::make()->action($stockDelivery, $supplierProduct->historicSupplierProduct, $line->orgStock, ['unit_quantity' => $orderedUnits]);
        $item->update([
            'state'                 => StockDeliveryItemStateEnum::CHECKED,
            'unit_quantity_checked' => $checkedUnits,
            'data'                  => array_merge($item->data ?? [], ['purchase_order_transaction_id' => $line->id]),
        ]);
        $stockDelivery->update(['state' => StockDeliveryStateEnum::CHECKED]);
    }

    return [$orgSupplier, $supplierProduct, $orgSupplierProduct, $purchaseOrder, $line->refresh()];
}

test('a replacement goes on its own draft named after the original order, paid at the supplier price or free', function () {
    [, $supplierProduct, , $purchaseOrder, $line] = replacementFixture($this);

    $paid = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 4, 'is_free' => false]);
    $free = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 3, 'is_free' => true]);

    $replacementOrder = $paid->purchaseOrder;

    expect($replacementOrder->reference)->toBe($purchaseOrder->reference.'-replacement')
        ->and($replacementOrder->state)->toBe(PurchaseOrderStateEnum::IN_PROCESS)
        ->and($replacementOrder->replacement_of_purchase_order_id)->toBe($purchaseOrder->id)
        ->and($free->purchase_order_id)->toBe($replacementOrder->id)
        ->and($paid->is_replacement)->toBeTrue()
        ->and($paid->is_free_replacement)->toBeFalse()
        ->and($paid->replacement_of_purchase_order_transaction_id)->toBe($line->id)
        ->and((float) $paid->net_amount)->toBe(round((float) $supplierProduct->cost * 4, 2))
        ->and($free->is_free_replacement)->toBeTrue()
        ->and((float) $free->unit_cost)->toBe(0.0)
        ->and((float) $free->net_amount)->toBe(0.0)
        ->and(StorePurchaseOrderTransactionReplacement::maxQuantity($line))->toBe(3.0);
});

test('a line is replaced only after its goods were checked, and never beyond the checked units', function () {
    [, , , , $uncheckedLine] = replacementFixture($this, checkedUnits: null);

    expect(StorePurchaseOrderTransactionReplacement::refusal($uncheckedLine))->not->toBeNull()
        ->and(fn () => StorePurchaseOrderTransactionReplacement::make()->action($uncheckedLine, ['quantity' => 1, 'is_free' => false]))
        ->toThrow(ValidationException::class);

    [, , , , $line] = replacementFixture($this, orderedUnits: 10, checkedUnits: 6);

    StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 4, 'is_free' => false]);

    expect(fn () => StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 3, 'is_free' => false]))
        ->toThrow(ValidationException::class);

    StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 2, 'is_free' => true]);

    expect(StorePurchaseOrderTransactionReplacement::refusal($line->refresh()))->not->toBeNull();
});

test('editing or restoring a replacement keeps within what its line can replace', function () {
    [, , , , $line] = replacementFixture($this, orderedUnits: 10, checkedUnits: 10);

    $first  = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 4, 'is_free' => false]);
    $second = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 3, 'is_free' => false]);

    expect(fn () => UpdatePurchaseOrderTransaction::make()->action($first->refresh(), ['quantity_ordered' => 8]))
        ->toThrow(ValidationException::class);

    expect((float) UpdatePurchaseOrderTransaction::make()->action($first->refresh(), ['quantity_ordered' => 7])->quantity_ordered)->toBe(7.0);

    $second->update(['state' => PurchaseOrderTransactionStateEnum::CANCELLED]);

    expect(StorePurchaseOrderTransactionReplacement::maxQuantity($line))->toBe(3.0);

    StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 3, 'is_free' => false]);

    expect(fn () => UndoCancelPurchaseOrderTransaction::make()->action($second->refresh()))
        ->toThrow(ValidationException::class);
});

test('a free replacement keeps price 0 when its quantity changes', function () {
    [, , , , $line] = replacementFixture($this);

    $free = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 2, 'is_free' => true]);
    $free = UpdatePurchaseOrderTransaction::make()->action($free->refresh(), ['quantity_ordered' => 5, 'unit_cost' => 9]);

    expect((float) $free->unit_cost)->toBe(0.0)
        ->and((float) $free->net_amount)->toBe(0.0);
});

test('once the replacement draft is submitted the next replacement opens a numbered order', function () {
    [, , , $purchaseOrder, $line] = replacementFixture($this);

    expect(StorePurchaseOrderTransactionReplacement::nextReplacementReferenceOf($purchaseOrder))->toBe($purchaseOrder->reference.'-replacement');

    $first = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 2, 'is_free' => false]);

    expect(StorePurchaseOrderTransactionReplacement::nextReplacementReferenceOf($purchaseOrder))->toBe($purchaseOrder->reference.'-replacement');

    UpdatePurchaseOrderStateToSubmitted::make()->handle($first->purchaseOrder);

    expect(StorePurchaseOrderTransactionReplacement::nextReplacementReferenceOf($purchaseOrder))->toBe($purchaseOrder->reference.'-replacement-2');

    $second = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 2, 'is_free' => false]);

    expect($second->purchaseOrder->reference)->toBe($purchaseOrder->reference.'-replacement-2')
        ->and($second->purchaseOrder->state)->toBe(PurchaseOrderStateEnum::IN_PROCESS)
        ->and(StorePurchaseOrderTransactionReplacement::nextReplacementReferenceOf($purchaseOrder))->toBe($purchaseOrder->reference.'-replacement-2');
});

test('a replacement draft is not the supplier draft for normal lines', function () {
    [$orgSupplier, , $orgSupplierProduct, , $line] = replacementFixture($this);

    $replacement = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 2, 'is_free' => false]);

    expect($orgSupplier->purchaseOrders()->where('state', PurchaseOrderStateEnum::IN_PROCESS)->notReplacement()->exists())->toBeFalse();

    $normalLine = StorePurchaseOrderTransaction::make()->addOrgSupplierProduct($replacement->purchaseOrder, $orgSupplierProduct, ['quantity_ordered' => 5]);

    expect($normalLine->refresh()->is_replacement)->toBeFalse()
        ->and($replacement->purchaseOrder->purchaseOrderTransactions()->count())->toBe(2);
});

test('cancelling a replacement frees its units again', function () {
    [, , , , $line] = replacementFixture($this);

    $replacement = StorePurchaseOrderTransactionReplacement::make()->action($line, ['quantity' => 10, 'is_free' => false]);
    UpdatePurchaseOrderStateToSubmitted::make()->handle($replacement->purchaseOrder);
    CancelPurchaseOrderTransaction::make()->action($replacement->refresh(), cancelEmptyOrder: false);

    expect(StorePurchaseOrderTransactionReplacement::maxQuantity($line))->toBe(10.0);
});

test('only users who edit procurement of the buying organisation order a replacement', function () {
    [, , , $purchaseOrder, $line] = replacementFixture($this);

    userWithOnlyPermissions($this->organisation, ["procurement.{$this->organisation->id}.view"]);

    post(route('grp.models.purchase-order.transaction.replacement', [$purchaseOrder->id, $line->id]), ['quantity' => 1, 'is_free' => false])
        ->assertForbidden();

    userWithOnlyPermissions($this->organisation, ["procurement.{$this->organisation->id}.edit"]);

    post(route('grp.models.purchase-order.transaction.replacement', [$purchaseOrder->id, $line->id]), ['quantity' => 1, 'is_free' => false])
        ->assertRedirect();

    expect(PurchaseOrderTransaction::where('replacement_of_purchase_order_transaction_id', $line->id)->count())->toBe(1);
});

test('the agent of an order through an agent orders its replacements, another agent does not', function () {
    [, , , $purchaseOrder, $line] = replacementFixture($this);

    $agent        = StoreAgent::make()->action($this->group, Agent::factory()->definition());
    $anotherAgent = StoreAgent::make()->action($this->group, Agent::factory()->definition());
    $purchaseOrder->update(['agent_id' => $agent->id]);

    userWithOnlyPermissions($anotherAgent->organisation, ["procurement.{$anotherAgent->organisation->id}.edit"]);

    post(route('grp.models.purchase-order.transaction.replacement', [$purchaseOrder->id, $line->id]), ['quantity' => 1, 'is_free' => false])
        ->assertForbidden();

    userWithOnlyPermissions($agent->organisation, ["procurement.{$agent->organisation->id}.view"]);

    post(route('grp.models.purchase-order.transaction.replacement_many', [$purchaseOrder->id]), ['lines' => [['purchase_order_transaction_id' => $line->id, 'quantity' => 1, 'is_free' => false]]])
        ->assertForbidden();

    userWithOnlyPermissions($agent->organisation, ["procurement.{$agent->organisation->id}.edit"]);

    post(route('grp.models.purchase-order.transaction.replacement', [$purchaseOrder->id, $line->id]), ['quantity' => 2, 'is_free' => true])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    post(route('grp.models.purchase-order.transaction.replacement_many', [$purchaseOrder->id]), ['lines' => [['purchase_order_transaction_id' => $line->id, 'quantity' => 3, 'is_free' => false]]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $replacements = PurchaseOrderTransaction::where('replacement_of_purchase_order_transaction_id', $line->id)->orderBy('id')->get();

    expect($replacements)->toHaveCount(2)
        ->and($replacements->pluck('purchase_order_id')->unique())->toHaveCount(1)
        ->and($replacements[0]->is_free_replacement)->toBeTrue()
        ->and($replacements[1]->is_free_replacement)->toBeFalse()
        ->and(StorePurchaseOrderTransactionReplacement::maxQuantity($line))->toBe(5.0);
});
