package io.aiku.droid.push

import io.aiku.droid.ui.inbox.RecordOpening
import io.aiku.droid.ui.inbox.openingIn

sealed interface PushDestination {
    data class Record(val opening: RecordOpening) : PushDestination
    data object Inbox : PushDestination
    data class Verba(val route: Any) : PushDestination
}

fun PushOpen.destination(warehouseIds: Collection<Long>): PushDestination =
    verba?.let { PushDestination.Verba(it.route) }
        ?: record?.openingIn(warehouseIds)?.let { PushDestination.Record(it) }
        ?: PushDestination.Inbox
