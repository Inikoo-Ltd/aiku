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

@Composable
fun JoinMeetingSheet(onJoin: (code: String) -> Unit, onDismiss: () -> Unit) {
    var link by remember { mutableStateOf("") }
    var isWrong by remember { mutableStateOf(false) }
    val focus = remember { FocusRequester() }
    LaunchedEffect(Unit) { focus.requestFocus() }
    val join: () -> Unit = {
        val code = VerbaLinks.meetingCodeIn(link)
        if (code == null) {
            isWrong = true
            focus.requestFocus()
        } else {
            onDismiss()
            onJoin(code)
        }
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_join_meeting_title),
        onDismiss = onDismiss,
        footer = { AikuButton(text = stringResource(R.string.verba_join), onClick = join, icon = R.drawable.ic_verba_video, modifier = Modifier.fillMaxWidth()) },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            FieldLabel(text = stringResource(R.string.verba_join_meeting_link))
            PlainTextField(
                value = link,
                onValueChange = {
                    link = it
                    isWrong = false
                },
                placeholder = stringResource(R.string.verba_join_meeting_paste),
                focusRequester = focus,
                keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.None, autoCorrectEnabled = false, keyboardType = KeyboardType.Uri),
            )
            if (isWrong) {
                Text(
                    text = stringResource(R.string.verba_join_meeting_wrong),
                    fontSize = 13.sp,
                    color = LocalAikuColors.current.danger,
                    modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite },
                )
            }
        }
    }
}
