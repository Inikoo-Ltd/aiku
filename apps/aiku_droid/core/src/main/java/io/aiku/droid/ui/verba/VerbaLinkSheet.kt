package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.goodsout.extra.FieldLabel
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors

data class VerbaLinkDraft(val start: Int, val end: Int, val text: String, val address: String)

object VerbaLinkMarkup {
    private val webAddress = Regex("https?://[^\\s<>\"]+\\.[^\\s<>\"]+")
    private val scheme = Regex("^https?://", RegexOption.IGNORE_CASE)
    private val selectedAddress = Regex("(https?://|www\\.)\\S+", RegexOption.IGNORE_CASE)
    private val breaksLabel = Regex("[\\[\\]\\s]+")

    fun draftOf(text: String, selectionStart: Int, selectionEnd: Int): VerbaLinkDraft {
        val start = minOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val end = maxOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val selected = text.substring(start, end)
        val isAddress = selectedAddress.matches(selected.trim())
        return VerbaLinkDraft(start, end, text = if (isAddress) "" else selected, address = if (isAddress) selected.trim() else "")
    }

    fun webAddressOf(typed: String): String? {
        val address = typed.trim().replace("(", "%28").replace(")", "%29")
        val withScheme = if (scheme.containsMatchIn(address)) scheme.replace(address) { it.value.lowercase() } else "https://$address"
        return withScheme.takeIf(webAddress::matches)
    }

    fun markupOf(text: String, address: String): String {
        val label = text.replace(breaksLabel, " ").trim()
        return if (label.isNotEmpty() && label != address) "[$label]($address)" else address
    }
}

@Composable
fun VerbaLinkSheet(draft: VerbaLinkDraft, onAdd: (String) -> Unit, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    var text by remember { mutableStateOf(draft.text) }
    var address by remember { mutableStateOf(draft.address) }
    var isInvalid by remember { mutableStateOf(false) }
    val textFocus = remember { FocusRequester() }
    val addressFocus = remember { FocusRequester() }
    LaunchedEffect(Unit) {
        (if (draft.text.isNotBlank() && draft.address.isEmpty()) addressFocus else textFocus).requestFocus()
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_link_title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_link_add),
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    val webAddress = VerbaLinkMarkup.webAddressOf(address)
                    if (webAddress == null) {
                        isInvalid = true
                        addressFocus.requestFocus()
                    } else {
                        onAdd(VerbaLinkMarkup.markupOf(text, webAddress))
                    }
                },
            )
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            FieldLabel(text = stringResource(R.string.verba_link_text))
            PlainTextField(value = text, onValueChange = { text = it }, focusRequester = textFocus)
            FieldLabel(text = stringResource(R.string.verba_link_address))
            PlainTextField(
                value = address,
                onValueChange = {
                    address = it
                    isInvalid = false
                },
                placeholder = "https://",
                focusRequester = addressFocus,
                keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.None, autoCorrectEnabled = false, keyboardType = KeyboardType.Uri),
            )
            if (isInvalid) {
                Text(
                    text = stringResource(R.string.verba_link_invalid),
                    fontSize = 13.sp,
                    color = colors.danger,
                    modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite },
                )
            }
        }
    }
}
