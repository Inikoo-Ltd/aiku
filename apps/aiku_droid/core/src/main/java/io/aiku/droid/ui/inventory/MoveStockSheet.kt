package io.aiku.droid.ui.inventory

import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.OrgStockDetail
import io.aiku.droid.data.api.OrgStockLocation
import io.aiku.droid.data.api.OrgStockWrite
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.ChoiceRow
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.theme.LocalAikuColors

private fun List<OrgStockLocation>.codeOf(locationOrgStockId: Long): String = firstOrNull { it.locationOrgStockId == locationOrgStockId }?.location?.code.orEmpty()

@Composable
fun MoveStockSheet(detail: OrgStockDetail, isWorking: Boolean, errorText: String?, onMove: (OrgStockWrite) -> Unit, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val sources = detail.locations.filter { it.quantity > 0.0 }
    var fromId by remember { mutableStateOf(sources.firstOrNull()?.locationOrgStockId) }
    val from = detail.locations.firstOrNull { it.locationOrgStockId == fromId }
    val targets = detail.locations.filter { it.locationOrgStockId != fromId }
    val inSource = from?.quantity?.coerceAtLeast(0.0) ?: 0.0
    var chosen by remember { mutableStateOf(targets.singleOrNull()?.let { mapOf(it.locationOrgStockId to inSource.coerceAtMost(1.0)) }.orEmpty()) }
    val quantities = fittedTo(chosen.filterKeys { id -> targets.any { it.locationOrgStockId == id } }, inSource)
    val moves = moveTargets(quantities, inSource, detail.packedIn)
    val total = moves.sumOf { it.quantity }
    var missing by remember { mutableStateOf<Int?>(null) }
    var pending by remember { mutableStateOf<OrgStockWrite.Move?>(null) }

    AikuBottomSheet(
        title = stringResource(R.string.inventory_move_title, detail.code),
        subtitle = stringResource(R.string.inventory_move_subtitle),
        onDismiss = onDismiss,
    ) {
        SheetGroupLabel(text = stringResource(R.string.inventory_move_from_label))
        if (sources.isEmpty()) {
            Text(text = stringResource(R.string.inventory_move_nothing), fontSize = 13.sp, color = colors.textTertiary)
        }
        sources.forEach { location ->
            ChoiceRow(
                title = location.location.code,
                subtitle = stringResource(R.string.inventory_in_location, stockText(location.quantity, location.quantityLabel)),
                selected = location.locationOrgStockId == fromId,
                onClick = {
                    val others = detail.locations.filter { it.locationOrgStockId != location.locationOrgStockId }
                    fromId = location.locationOrgStockId
                    chosen = chosen - location.locationOrgStockId
                    if (chosen.isEmpty() && others.size == 1) {
                        chosen = mapOf(others.single().locationOrgStockId to location.quantity.coerceAtMost(1.0))
                    }
                },
            )
        }
        SheetGroupLabel(text = stringResource(if (targets.size > 1) R.string.inventory_move_to_several_label else R.string.inventory_move_to_label))
        targets.forEach { location ->
            val id = location.locationOrgStockId
            val quantity = quantities[id]
            val left = leftToMove(quantities, id, inSource)
            ChoiceRow(
                title = location.location.code,
                subtitle = stringResource(R.string.inventory_in_location, stockText(location.quantity, location.quantityLabel)),
                selected = quantity != null,
                onClick = { chosen = if (quantity == null) quantities + (id to left.coerceAtMost(1.0)) else quantities - id },
            )
            if (quantity != null) {
                SkoSteppers(
                    value = quantity,
                    packedIn = detail.packedIn,
                    onValueChange = { chosen = quantities + (id to it) },
                    max = left,
                    helper = stringResource(R.string.inventory_move_up_to, skoText(left, detail.packedIn)),
                )
            }
        }
        missing?.let { Text(text = stringResource(it), fontSize = 13.sp, color = colors.danger) }
        errorText?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        SheetButtons(
            confirmLabel = stringResource(R.string.inventory_move_confirm, skoText(total, detail.packedIn)),
            onConfirm = {
                when {
                    from == null || moves.isEmpty() -> missing = R.string.inventory_move_locations_missing
                    moves.any { it.quantity <= 0.0 } -> missing = R.string.inventory_quantity_missing
                    else -> pending = OrgStockWrite.Move(fromLocationOrgStockId = from.locationOrgStockId, targets = moves)
                }
            },
            onCancel = onDismiss,
            isWorking = isWorking,
        )
    }

    pending?.let { move ->
        ConfirmDialog(
            title = stringResource(R.string.inventory_move_confirm_title),
            body = move.targets.map { target ->
                stringResource(
                    R.string.inventory_move_confirm_body,
                    skoText(target.quantity, detail.packedIn),
                    detail.locations.codeOf(move.fromLocationOrgStockId),
                    detail.locations.codeOf(target.locationOrgStockId),
                )
            }.joinToString("\n"),
            confirmLabel = stringResource(R.string.inventory_move_confirm, skoText(move.targets.sumOf { it.quantity }, detail.packedIn)),
            onConfirm = {
                pending = null
                onMove(move)
            },
            onDismiss = { pending = null },
        )
    }
}
