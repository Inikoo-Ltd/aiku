package io.aiku.droid.ui.goodsin

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableDoubleStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.StockDeliveryItem
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.components.StatusBadge
import io.aiku.droid.ui.components.Tone
import io.aiku.droid.ui.goodsout.ActionProblem
import io.aiku.droid.ui.goodsout.pluralQuantity
import io.aiku.droid.ui.goodsout.quantityText
import io.aiku.droid.ui.inventory.SheetGroupLabel
import io.aiku.droid.ui.inventory.SkoSteppers
import io.aiku.droid.ui.inventory.exactSkos
import io.aiku.droid.ui.inventory.skoText
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlin.math.abs

private const val SURPLUS_TOLERANCE = 0.00005

internal data class CheckLook(val chip: String?, val tone: Tone?, val subtitle: String)

internal data class Difference(val chip: String, val tone: Tone, val description: String)

@Composable
internal fun expectedLine(item: StockDeliveryItem): String =
    stringResource(R.string.goodsin_item_expected, item.name, quantityText(item.skoExpected, item.skoExpectedLabel))

@Composable
internal fun checkLook(item: StockDeliveryItem): CheckLook {
    val checked = item.skoChecked
    val expectedLine = expectedLine(item)
    return when {
        checked == null -> CheckLook(chip = null, tone = null, subtitle = expectedLine)
        item.isRestNotReceived -> CheckLook(chip = stringResource(R.string.goodsin_rest_not_received), tone = Tone.Danger, subtitle = putAwayProgress(item))
        item.skoPlaced > 0.0 && item.skoOutstanding > 0.0 -> CheckLook(chip = stringResource(R.string.goodsin_chip_checked_under), tone = Tone.Warn, subtitle = putAwayProgress(item))
        item.isNotReceived -> CheckLook(chip = stringResource(R.string.goodsin_not_received), tone = Tone.Danger, subtitle = stringResource(R.string.goodsin_item_checked_as_zero, item.name))
        checked < item.skoExpected -> CheckLook(chip = stringResource(R.string.goodsin_chip_checked_under), tone = Tone.Warn, subtitle = expectedLine)
        checked > item.skoExpected -> CheckLook(chip = stringResource(R.string.goodsin_chip_checked_over), tone = Tone.Orange, subtitle = expectedLine)
        else -> CheckLook(chip = stringResource(R.string.sd_state_checked), tone = Tone.Success, subtitle = expectedLine)
    }
}

internal fun checkSheetStart(item: StockDeliveryItem): Double =
    exactSkos(if (item.skoPlaced > 0.0) item.skoToPlace else item.skoChecked ?: item.skoExpected, item.sko?.packedIn)

internal fun checkSheetTotal(item: StockDeliveryItem, counted: Double): Double = exactSkos(item.skoPlaced + counted, item.sko?.packedIn)

internal fun surplusToConfirm(item: StockDeliveryItem, total: Double): Double? {
    val surplus = total - item.skoExpected
    val isAboveCurrentCount = total - (item.skoChecked ?: 0.0) >= SURPLUS_TOLERANCE
    return surplus.takeIf { it >= SURPLUS_TOLERANCE && isAboveCurrentCount }
}

@Composable
internal fun putAwayProgress(item: StockDeliveryItem): String = stringResource(
    R.string.goodsin_put_away_outstanding,
    quantityText(item.skoPlaced, item.skoPlacedLabel),
    quantityText(item.skoOutstanding, item.skoOutstandingLabel),
    quantityText(item.skoExpected, item.skoExpectedLabel),
)

@Composable
internal fun differenceOf(checked: Double, expected: Double, packedIn: Double? = null): Difference {
    val gap = exactSkos(checked, packedIn) - exactSkos(expected, packedIn)
    val gapText = skoText(abs(gap), packedIn)
    val expectedText = skoText(expected, packedIn)
    return when {
        checked == 0.0 && expected > 0.0 -> Difference(
            chip = stringResource(R.string.goodsin_chip_not_received_by, expectedText),
            tone = Tone.Danger,
            description = pluralStringResource(R.plurals.goodsin_difference_under, pluralQuantity(expected), expectedText),
        )
        gap < 0 -> Difference(
            chip = stringResource(R.string.goodsin_chip_under, gapText),
            tone = Tone.Warn,
            description = pluralStringResource(R.plurals.goodsin_difference_under, pluralQuantity(-gap), gapText),
        )
        gap > 0 -> Difference(
            chip = stringResource(R.string.goodsin_chip_over, gapText),
            tone = Tone.Orange,
            description = pluralStringResource(R.plurals.goodsin_difference_over, pluralQuantity(gap), gapText),
        )
        else -> Difference(
            chip = stringResource(R.string.goodsin_chip_matches),
            tone = Tone.Success,
            description = stringResource(R.string.goodsin_difference_none),
        )
    }
}

@Composable
internal fun CheckedQuantitySheet(
    item: StockDeliveryItem,
    isWorking: Boolean,
    problem: String?,
    onSave: (quantity: Double, confirmSurplus: Boolean) -> Unit,
    onNotReceived: () -> Unit,
    onRestNotReceived: () -> Unit,
    onDismiss: () -> Unit,
) {
    val colors = LocalAikuColors.current
    var checked by remember(item.id) { mutableDoubleStateOf(checkSheetStart(item)) }
    var isConfirmingSurplus by remember(item.id) { mutableStateOf(false) }
    var isConfirmingNotReceived by remember(item.id) { mutableStateOf(false) }
    var isConfirmingRest by remember(item.id) { mutableStateOf(false) }
    val packedIn = item.sko?.packedIn
    val total = checkSheetTotal(item, checked)
    val surplus = surplusToConfirm(item, total)
    val difference = differenceOf(checked = total, expected = item.skoExpected, packedIn = packedIn)
    val expectedText = quantityText(item.skoExpected, item.skoExpectedLabel)

    AikuBottomSheet(
        title = stringResource(R.string.goodsin_sheet_checked_title, item.code),
        subtitle = expectedLine(item),
        onDismiss = onDismiss,
        footer = {
            ActionProblem(problem)
            AikuButton(
                text = pluralStringResource(R.plurals.goodsin_save_checked, pluralQuantity(total), skoText(total, packedIn)),
                onClick = {
                    when {
                        total <= 0.0 -> isConfirmingNotReceived = true
                        surplus != null -> isConfirmingSurplus = true
                        else -> onSave(total, false)
                    }
                },
                icon = R.drawable.ic_ui_check,
                isLoading = isWorking,
                height = 52.dp,
                modifier = Modifier.fillMaxWidth(),
            )
            AikuButton(
                text = stringResource(R.string.goodsin_check_all, expectedText),
                onClick = { onSave(exactSkos(item.skoExpected, packedIn), false) },
                style = ButtonStyle.Soft,
                icon = R.drawable.ic_ui_check_double,
                height = 52.dp,
                modifier = Modifier.fillMaxWidth(),
            )
            if (item.skoPlaced <= 0.0) {
                AikuButton(
                    text = stringResource(R.string.goodsin_check_as_zero),
                    onClick = { isConfirmingNotReceived = true },
                    style = ButtonStyle.Danger,
                    height = 52.dp,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
            if (item.canSetRestNotReceived) {
                AikuButton(
                    text = stringResource(R.string.goodsin_rest_not_received),
                    onClick = { isConfirmingRest = true },
                    style = ButtonStyle.Danger,
                    isLoading = isWorking,
                    height = 52.dp,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        },
    ) {
        if (item.skoPlaced > 0.0) {
            HelperNote(text = putAwayProgress(item))
        }
        SheetGroupLabel(text = stringResource(if (item.skoPlaced > 0.0) R.string.goodsin_stepper_this_count else R.string.goodsin_stepper_checked))
        SkoSteppers(value = checked, packedIn = packedIn, onValueChange = { checked = it }, max = Double.MAX_VALUE)
        ListGroup {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                modifier = Modifier.fillMaxWidth().heightIn(min = 60.dp).padding(horizontal = 14.dp, vertical = 10.dp),
            ) {
                Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                    Text(text = stringResource(R.string.goodsin_difference), fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text)
                    Text(text = difference.description, fontSize = 13.sp, color = colors.textTertiary)
                }
                StatusBadge(text = difference.chip, tone = difference.tone)
            }
        }
        HelperNote(text = stringResource(R.string.goodsin_sheet_checked_note))
    }

    if (isConfirmingSurplus && surplus != null) {
        ConfirmDialog(
            title = stringResource(R.string.goodsin_surplus_title),
            body = stringResource(R.string.goodsin_surplus_body, item.code, skoText(total, packedIn), skoText(surplus, packedIn)),
            confirmLabel = stringResource(R.string.goodsin_surplus_confirm),
            confirmLook = ButtonLook(ButtonStyle.Caution, R.drawable.ic_ui_check),
            onConfirm = {
                isConfirmingSurplus = false
                onSave(total, true)
            },
            onDismiss = { isConfirmingSurplus = false },
        )
    }
    if (isConfirmingNotReceived) {
        ConfirmDialog(
            title = stringResource(R.string.goodsin_not_received),
            body = stringResource(R.string.goodsin_confirm_not_received_body, item.code),
            confirmLabel = stringResource(R.string.goodsin_not_received),
            confirmLook = ButtonLook(ButtonStyle.DangerStrong, R.drawable.ic_ui_x_circle),
            onConfirm = {
                isConfirmingNotReceived = false
                onNotReceived()
            },
            onDismiss = { isConfirmingNotReceived = false },
        )
    }
    if (isConfirmingRest) {
        val received = item.skoChecked ?: 0.0
        ConfirmDialog(
            title = stringResource(R.string.goodsin_rest_not_received),
            body = stringResource(
                R.string.goodsin_confirm_rest_body,
                item.code,
                quantityText(received, item.skoCheckedLabel),
                skoText(exactSkos((item.skoExpected - received).coerceAtLeast(0.0), packedIn), packedIn),
            ),
            confirmLabel = stringResource(R.string.goodsin_rest_not_received),
            confirmLook = ButtonLook(ButtonStyle.DangerStrong, R.drawable.ic_ui_x_circle),
            onConfirm = {
                isConfirmingRest = false
                onRestNotReceived()
            },
            onDismiss = { isConfirmingRest = false },
        )
    }
}
