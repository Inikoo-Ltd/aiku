/*
 * Author Louis Perez
 * Created on 30-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

package io.aiku.droid.ui.fulfilment.outbound

import io.aiku.droid.data.api.PalletReturn
import io.aiku.droid.data.api.PalletReturnState
import io.aiku.droid.data.api.PalletReturnWrite
import io.aiku.droid.data.api.ParcelWrite
import io.aiku.droid.data.api.ReturnAddress
import io.aiku.droid.data.api.ReturnItemLine

internal fun PalletReturn.seenBy(write: PalletReturnWrite): Any? = when (write) {
    PalletReturnWrite.StartPicking, PalletReturnWrite.FinishPicking, PalletReturnWrite.Dispatch -> state
    PalletReturnWrite.PrintInserts -> inserts
    is PalletReturnWrite.PickPallet -> seenLine(write.lineId)
    is PalletReturnWrite.NotPicked -> seenLine(write.lineId)
    is PalletReturnWrite.Undo -> seenLine(write.lineId)
    is PalletReturnWrite.SetParcels -> parcels
    is PalletReturnWrite.DeleteShipment -> shipments
    is PalletReturnWrite.SetLeaving -> isCollection to leaving.deliveryAddress
    is PalletReturnWrite.PrintLabel, is PalletReturnWrite.AddShipment, is PalletReturnWrite.PickItem, is PalletReturnWrite.PickFromOtherPallet -> null
}

internal fun PalletReturnWrite.isDoneIn(before: PalletReturn, after: PalletReturn, isUnanswered: Boolean, addresses: List<ReturnAddress>): Boolean = when (this) {
    PalletReturnWrite.StartPicking -> after.hasReached(PalletReturnState.PICKING)
    PalletReturnWrite.FinishPicking -> after.hasReached(PalletReturnState.PICKED)
    PalletReturnWrite.Dispatch -> after.hasReached(PalletReturnState.DISPATCHED)
    PalletReturnWrite.PrintInserts -> after.inserts.total > 0 && after.inserts.unprinted == 0
    is PalletReturnWrite.PickPallet -> after.palletLine(lineId)?.lineState == PICKED_LINE
    is PalletReturnWrite.PickItem -> isPickedIn(before.item(lineId), after.item(lineId))
    is PalletReturnWrite.NotPicked -> after.palletLine(lineId)?.let { it.lineState == NOT_PICKED_LINE || it.waitingCustomerService } ?: isNotPickedIn(before.item(lineId), after.item(lineId))
    is PalletReturnWrite.Undo -> after.palletLine(lineId)?.let { it.lineState == PICKING_LINE && !it.waitingCustomerService }
        ?: after.item(lineId)?.let { it.quantityPicked == 0 && it.quantityNotPicked == 0 } == true
    is PalletReturnWrite.PickFromOtherPallet -> isPickedIn(before, after)
    is PalletReturnWrite.SetParcels -> after.parcels.map { it.asParcel() }.map { it.weightKg to it.dimensionsCm } == parcels.map { it.measures }
    is PalletReturnWrite.AddShipment -> isUnanswered && after.shipments.size > before.shipments.size
    is PalletReturnWrite.DeleteShipment -> after.shipments.none { it.id == shipmentId }
    is PalletReturnWrite.PrintLabel -> false
    is PalletReturnWrite.SetLeaving -> after.isCollection == collection &&
        (collection || addresses.firstOrNull { it.id == addressId }?.lines?.let { it == after.leaving.deliveryAddress } == true)
}

private fun PalletReturn.hasReached(stage: String): Boolean = returnStages.indexOf(state) >= returnStages.indexOf(stage)

private fun PalletReturn.item(lineId: Long): ReturnItemLine? = itemLine(lineId)?.second

private fun PalletReturn.seenLine(lineId: Long): Any? =
    palletLine(lineId)?.let { it.lineState to it.waitingCustomerService } ?: item(lineId)?.let { it.quantityPicked to it.quantityNotPicked }

private val ParcelWrite.measures: Pair<Double?, List<Double?>> get() = weightKg to dimensionsCm

private fun PalletReturnWrite.PickItem.isPickedIn(before: ReturnItemLine?, after: ReturnItemLine?): Boolean {
    val picked = quantity ?: before?.maxPick ?: return false
    return before != null && after != null && picked > 0 && after.quantityPicked == before.quantityPicked + picked
}

private fun PalletReturnWrite.NotPicked.isNotPickedIn(before: ReturnItemLine?, after: ReturnItemLine?): Boolean {
    val notPicked = quantity ?: before?.quantityToPick ?: return false
    return before != null && after != null && notPicked > 0 && after.quantityNotPicked == before.quantityNotPicked + notPicked
}

private fun PalletReturnWrite.PickFromOtherPallet.isPickedIn(before: PalletReturn, after: PalletReturn): Boolean {
    val item = before.storedItems.firstOrNull { stored -> stored.otherPallets.any { it.palletStoredItemId == palletStoredItemId } } ?: return false
    val now = after.storedItem(item.storedItem.id) ?: return false
    return now.quantityPicked == item.quantityPicked + quantity && now.otherPallets.none { it.palletStoredItemId == palletStoredItemId }
}
