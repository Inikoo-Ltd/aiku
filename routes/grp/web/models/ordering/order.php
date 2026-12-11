<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 29 Aug 2024 00:18:41 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\ExportProof\AttachOrderExportProof;
use App\Actions\CRM\CustomerClaim\StoreStaffCustomerClaim;
use App\Actions\Ordering\PreOrder\UpdatePreOrder;
use App\Actions\Accounting\OrderPaymentApiPoint\StoreOrderPaymentLink;
use App\Actions\Billables\Charge\StoreDiscretionaryChargeTransaction;
use App\Http\Middleware\EnsureDeliveryNoteNotCancelled;
use App\Http\Middleware\EnsureNotHandledInAurora;
use App\Http\Middleware\EnsurePreOrderIsUnlocked;
use App\Http\Middleware\EnsureHubPartnerOrderFromShoppingList;
use App\Actions\Catalogue\Shop\External\Faire\UpdateFaireOrder;
use App\Actions\CRM\Customer\PayOrderWithCustomerBalance;
use App\Actions\Dispatching\DeliveryNote\StoreReplacementDeliveryNote;
use App\Actions\Accounting\Invoice\RefundClaimToBalance;
use App\Actions\Ordering\UpcomingTransaction\StoreClaimFollowOns;
use App\Actions\Dispatching\Picking\DeletePicking;
use App\Actions\Dispatching\Picking\UpdatePicking;
use App\Actions\Dispatching\Picking\SplitPicking;
use App\Actions\GoodsIn\Return\StoreReturn;
use App\Actions\Helpers\Media\AttachAttachmentToModel;
use App\Actions\Helpers\Media\DetachAttachmentFromModel;
use App\Actions\Ordering\Order\AddBalanceFromExcessPaymentOrder;
use App\Actions\Ordering\Order\UpdateOrderProductionReview;
use App\Actions\Ordering\Order\AddVoucherToOrder;
use App\Actions\Ordering\Order\ChangeOrderToCashOnDelivery;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Actions\Ordering\Order\ImportTransactionInOrder;
use App\Actions\Ordering\Order\PayOrder;
use App\Actions\Ordering\Order\RemoveVoucherFromOrder;
use App\Actions\Ordering\Order\SaveOrderModification;
use App\Actions\Ordering\Order\StoreFollowUpOrder;
use App\Actions\Ordering\Order\SwitchOrderDeliveryAddress;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\Ordering\Order\WriteOffOrderShortfall;
use App\Actions\Ordering\Order\UpdateOrderBillingAddress;
use App\Actions\Ordering\Order\UpdateOrderDeliveryAddress;
use App\Actions\Ordering\Order\UpdateOrderExtraPacking;
use App\Actions\Ordering\Order\UpdateOrderGiftMessage;
use App\Actions\Ordering\Order\UpdateOrderInserts;
use App\Actions\Ordering\Order\UpdateOrderInsurance;
use App\Actions\Ordering\Order\UpdateOrderPremiumDispatch;
use App\Actions\Ordering\Order\UpdateOrderReCalculateVAT;
use App\Actions\Ordering\Order\UpdateOrderShippingEngineAsAuto;
use App\Actions\Ordering\Order\UpdateOrderShippingEngineAsManual;
use App\Actions\Ordering\Order\UpdateOrderShippingTBCAmount;
use App\Actions\Ordering\Order\UpdateState\CancelOrder;
use App\Actions\Ordering\Order\UpdateState\FinaliseOrder;
use App\Actions\Ordering\Order\UpdateState\RemoveOrderDiscount;
use App\Actions\Ordering\Order\UpdateState\RollbackDispatchedOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderBackToBasket;
use App\Actions\Ordering\Order\UpdateState\ReleaseOrderFromGate;
use App\Actions\Ordering\Order\UpdateState\MoveOrderLinesToOtherWarehouse;
use App\Actions\Ordering\Order\UpdateState\MoveOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SendOrderToOtherWarehouse;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SendUnpaidOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Ordering\Transaction\DeleteTransaction;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\UpdateTransaction;
use App\Actions\Ordering\Transaction\UpdateTransactionChargeAmount;
use App\Actions\Ordering\Transaction\UpdateTransactionDiscretionaryDiscount;
use App\Actions\Ordering\Transaction\UpdateTransactionUnits;
use App\Actions\Retina\Dropshipping\Orders\DeleteOrderAddressCollection;
use App\Actions\Retina\Dropshipping\Orders\StoreOrderAddressCollection;
use Illuminate\Support\Facades\Route;
use App\Actions\Chat\ChatSession\StartCustomerEmailChat;
use App\Actions\Ordering\Order\UpdateState\UpdateOrderDiscretionaryDiscount;
use App\Actions\Ordering\Transaction\UpdateTransactionProductQuantityOrdered;
use App\Actions\Ordering\Transaction\RemoveTransactionDiscount;

Route::name('transaction.')->prefix('transaction/{transaction:id}')->middleware([EnsurePreOrderIsUnlocked::class, EnsureHubPartnerOrderFromShoppingList::class])->group(function () {
    Route::delete('', DeleteTransaction::class)->name('delete');
    Route::patch('', UpdateTransaction::class)->name('update')->withTrashed();
    Route::patch('update-quantity-ordered', UpdateTransactionProductQuantityOrdered::class)->name('update_quantity_ordered');
    Route::patch('units', UpdateTransactionUnits::class)->name('update_units');
    Route::patch('update-discretionary-discount', UpdateTransactionDiscretionaryDiscount::class)->name('update_discretionary_discount');
    Route::patch('remove-discount', RemoveTransactionDiscount::class)->name('remove_discount');
    Route::patch('update-charge-amount', UpdateTransactionChargeAmount::class)->name('update_charge_amount');
});

Route::patch('order/{order:id}/production-review', UpdateOrderProductionReview::class)->name('order.production_review');
Route::post('order/{order:id}/email-chat', [StartCustomerEmailChat::class, 'inOrder'])->name('order.email_chat.store');
Route::patch('organisation/{organisation:id}/orders/production-review', [UpdateOrderProductionReview::class, 'inOrganisation'])->name('organisation.orders.production_review');

Route::name('order.')->prefix('order/{order:id}')->middleware([EnsureNotHandledInAurora::class, EnsurePreOrderIsUnlocked::class, EnsureHubPartnerOrderFromShoppingList::class])->group(function () {
    Route::post('discretionary-charge-transaction', StoreDiscretionaryChargeTransaction::class)->name('discretionary_charge_transaction');


    Route::post('pay-with-balance', PayOrderWithCustomerBalance::class)->name('pay_order_with_balance');
    Route::post('write-off-shortfall', WriteOffOrderShortfall::class)->name('write_off_shortfall');
    Route::patch('change-to-cash-on-delivery', ChangeOrderToCashOnDelivery::class)->name('change_to_cash_on_delivery');

    Route::patch('update', UpdateOrder::class)->name('update');
    Route::patch('update-premium-dispatch', UpdateOrderPremiumDispatch::class)->name('update_premium_dispatch');
    Route::patch('update-extra-packing', UpdateOrderExtraPacking::class)->name('update_extra_packing');
    Route::patch('update-gift-message', UpdateOrderGiftMessage::class)->name('update_gift_message');
    Route::patch('update-inserts', UpdateOrderInserts::class)->name('update_inserts');
    Route::patch('update-insurance', UpdateOrderInsurance::class)->name('update_insurance');
    Route::post('update-faire', UpdateFaireOrder::class)->name('update_faire');
    Route::patch('rollback-dispatch', RollbackDispatchedOrder::class)->name('rollback_dispatch');
    Route::patch('delivery-address-update', UpdateOrderDeliveryAddress::class)->name('delivery_address_update');
    Route::patch('billing-address-update', UpdateOrderBillingAddress::class)->name('billing_address_update');
    Route::patch('generate-invoice', GenerateInvoiceFromOrder::class)->name('generate_invoice');
    Route::post('payment-account/{paymentAccount:id}/payment', PayOrder::class)->name('payment.store')->withoutScopedBindings();
    Route::post('delivery-note/replacement', StoreReplacementDeliveryNote::class)->name('replacement_delivery_note.store')->withoutScopedBindings();
    Route::post('claim-refund-to-balance', RefundClaimToBalance::class)->name('claim_refund_to_balance');
    Route::post('claim-follow-on', StoreClaimFollowOns::class)->name('claim_follow_on');
    Route::post('customer-claim', StoreStaffCustomerClaim::class)->name('customer_claim.store');
    Route::post('return', StoreReturn::class)->name('return.store')->withoutScopedBindings();
    Route::patch('address/switch', SwitchOrderDeliveryAddress::class)->name('address.switch');
    Route::patch('save-modifications', SaveOrderModification::class)->name('modification.save');
    Route::post('follow-up', StoreFollowUpOrder::class)->name('follow_up.store');
    Route::post('payment-link', StoreOrderPaymentLink::class)->name('payment_link.store');
    Route::patch('update-discount', UpdateOrderDiscretionaryDiscount::class)->name('discount.update');
    Route::patch('remove-discount', RemoveOrderDiscount::class)->name('discount.removal');
    Route::post('add-voucher', AddVoucherToOrder::class)->name('add_voucher');
    Route::post('remove-voucher', RemoveVoucherFromOrder::class)->name('remove_voucher');

    Route::post('add-collection', StoreOrderAddressCollection::class)->name('basket.collection.store');
    Route::delete('delete-collection', DeleteOrderAddressCollection::class)->name('basket.collection.delete');

    Route::post('export-proof', AttachOrderExportProof::class)->name('export_proof.attach');

    Route::name('attachment.')->prefix('attachment')->group(function () {
        Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inOrder'])->name('attach');
        Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inOrder'])->name('detach')->withoutScopedBindings();
    });

    Route::name('transaction.')->prefix('transaction')->group(function () {
        Route::post('upload', ImportTransactionInOrder::class)->name('upload');
        Route::post('{historicAsset:id}', StoreTransaction::class)->name('store')->withoutScopedBindings();
    });

    Route::patch('send-back-to-basket', SendOrderBackToBasket::class)->name('send_back_to_basket');
    Route::post('return-excess', AddBalanceFromExcessPaymentOrder::class)->name('return_excess_payment');

    Route::name('state.')->prefix('state')->group(function () {
        Route::patch('creating', SendOrderBackToBasket::class)->name('creating');
        Route::patch('submitted', SubmitOrder::class)->name('submitted');
        Route::patch('cancelled', CancelOrder::class)->name('cancelled');
        Route::patch('in-warehouse', SendOrderToWarehouse::class)->name('in-warehouse');
        Route::patch('in-other-warehouse/{organisation:id}', SendOrderToOtherWarehouse::class)->name('in-other-warehouse')->withoutScopedBindings();
        Route::patch('move-to-warehouse/{organisation:id}', MoveOrderToWarehouse::class)->name('move-to-warehouse')->withoutScopedBindings();
        Route::patch('move-lines-to-warehouse/{organisation:id}', MoveOrderLinesToOtherWarehouse::class)->name('move-lines-to-warehouse')->withoutScopedBindings();
        Route::patch('in-warehouse-unpaid', SendUnpaidOrderToWarehouse::class)->name('in-warehouse-unpaid');
        Route::patch('release-from-gate', ReleaseOrderFromGate::class)->name('release_from_gate');
        Route::patch('finalise', FinaliseOrder::class)->name('finalise');
    });

    Route::patch('set-shipping-engine-manual', UpdateOrderShippingEngineAsManual::class)->name('set_shipping_engine_manual');
    Route::patch('set-shipping-tbc-amount', UpdateOrderShippingTBCAmount::class)->name('set_shipping_tbc_amount');
    Route::get('set-shipping-engine-auto', UpdateOrderShippingEngineAsAuto::class)->name('set_shipping_engine_auto');

    Route::patch('recalculate-vat', UpdateOrderReCalculateVAT::class)->name('recalculate-vat');
    Route::patch('pre-order', UpdatePreOrder::class)->name('pre_order.update');
});

Route::name('picking.')->prefix('picking/{picking:id}')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class])->group(function () {
    Route::patch('update', UpdatePicking::class)->name('update');
    Route::delete('delete', DeletePicking::class)->name('delete');
    Route::post('split', SplitPicking::class)->name('split');
});
