package io.aiku.droid.ui.goodsin

import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import io.aiku.droid.R
import io.aiku.droid.data.api.CloseException
import io.aiku.droid.data.api.DeliveryNoteAction
import io.aiku.droid.data.api.StockDelivery
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.ItemRow
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.Tone
import io.aiku.droid.ui.goodsout.ActionProblem
import io.aiku.droid.ui.goodsout.quantityText

internal fun canConfirmClose(exceptions: List<CloseException>, isAcknowledged: Boolean): Boolean = exceptions.isEmpty() || isAcknowledged

@Composable
internal fun CloseDeliverySheet(
    delivery: StockDelivery,
    action: DeliveryNoteAction,
    isWorking: Boolean,
    problem: String?,
    onClose: (acknowledgeExceptions: Boolean) -> Unit,
    onDismiss: () -> Unit,
) {
    val exceptions = delivery.closeExceptions
    val look = goodsInActionLook(action.key)
    val label = action.label.ifBlank { stringResource(R.string.goodsin_close_delivery) }
    var isAcknowledged by remember(exceptions) { mutableStateOf(false) }

    AikuBottomSheet(
        title = label,
        subtitle = delivery.reference,
        onDismiss = onDismiss,
        footer = {
            ActionProblem(problem)
            if (exceptions.isNotEmpty()) {
                CheckboxRow(
                    label = stringResource(R.string.goodsin_close_acknowledge),
                    checked = isAcknowledged,
                    onCheckedChange = { isAcknowledged = it },
                    enabled = !isWorking,
                )
            }
            AikuButton(
                text = label,
                onClick = { onClose(isAcknowledged) },
                style = look.style,
                icon = look.icon,
                enabled = canConfirmClose(exceptions, isAcknowledged),
                isLoading = isWorking,
                height = 52.dp,
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        HelperNote(text = stringResource(if (exceptions.isEmpty()) R.string.goodsin_close_no_differences else R.string.goodsin_close_differences))
        if (exceptions.isNotEmpty()) {
            ListGroup {
                exceptions.forEachIndexed { index, exception ->
                    if (index > 0) {
                        RowDivider()
                    }
                    CloseExceptionRow(exception = exception, delivery = delivery)
                }
            }
        }
        HelperNote(text = stringResource(R.string.goodsin_close_note))
    }
}

@Composable
private fun CloseExceptionRow(exception: CloseException, delivery: StockDelivery) {
    val item = exception.code?.let { code -> delivery.items.firstOrNull { it.sko?.code == code } }
    val tone = if (exception.received > exception.expected) Tone.Orange else Tone.Danger

    ItemRow(
        code = exception.code.orEmpty(),
        subtitle = item?.name.orEmpty(),
        chip = exception.issue.takeIf { it.isNotBlank() },
        chipTone = tone,
        done = quantityText(exception.received),
        required = quantityText(exception.expected),
        quantityTone = tone,
        imageUrl = item?.sko?.imageUrl,
    )
}
