package io.aiku.droid.ui.mywork

import io.aiku.droid.data.api.MyWorkKind
import io.aiku.droid.data.api.MyWorkRow
import io.aiku.droid.data.api.MyWorkStep
import io.aiku.droid.data.api.PalletReturnTypeGroup
import io.aiku.droid.ui.components.Tone
import io.aiku.droid.ui.fulfilment.outbound.returnRoute
import io.aiku.droid.ui.fulfilment.outbound.returnScreenFor
import io.aiku.droid.ui.goodsout.deliveryNoteRoute
import io.aiku.droid.ui.navigation.GoodsInReturnRoute
import io.aiku.droid.ui.navigation.PickingSessionRoute
import java.time.Duration
import java.time.Instant
import java.time.OffsetDateTime

fun MyWorkRow.route(): Any = workRoute(kind = kind, id = id, reference = reference, state = state, typeGroup = typeGroup)

fun workRoute(kind: MyWorkKind, id: Long, reference: String, state: String, typeGroup: String?): Any = when (kind) {
    MyWorkKind.DeliveryNote -> deliveryNoteRoute(id = id, reference = reference, state = state)
    MyWorkKind.PickingSession -> PickingSessionRoute(id = id, reference = reference)
    MyWorkKind.CustomerReturn -> GoodsInReturnRoute(id = id, reference = reference)
    MyWorkKind.PalletReturn -> returnRoute(returnScreenFor(state, typeGroup ?: PalletReturnTypeGroup.PALLETS), id, reference)
}

fun myWorkStepTone(step: String): Tone = when (step) {
    MyWorkStep.WAITING -> Tone.Warn
    MyWorkStep.TO_PICK, MyWorkStep.TO_PACK, MyWorkStep.TO_START, MyWorkStep.TO_DISPATCH -> Tone.Primary
    else -> Tone.Neutral
}

