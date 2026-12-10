package io.aiku.droid.ui.inbox

import androidx.compose.runtime.staticCompositionLocalOf
import io.aiku.droid.data.api.WarehouseAccess
import io.aiku.droid.data.api.WorkRecord
import io.aiku.droid.ui.mywork.workRoute

data class RecordOpening(val warehouseId: Long, val route: Any)

fun WorkRecord.openingIn(warehouseIds: Collection<Long>): RecordOpening? {
    val warehouse = warehouseId?.takeIf { it in warehouseIds } ?: return null
    return RecordOpening(warehouseId = warehouse, route = workRoute(kind = kind, id = id, reference = reference, state = state, typeGroup = typeGroup))
}

fun RecordOpening.warehouseToSwitchTo(currentWarehouseId: Long?, warehouses: List<WarehouseAccess>): WarehouseAccess? =
    if (warehouseId == currentWarehouseId) null else warehouses.firstOrNull { it.id == warehouseId }

fun interface RecordOpener {
    fun open(opening: RecordOpening)
}

val LocalRecordOpener = staticCompositionLocalOf { RecordOpener { } }
