package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

val LocalVerbaLinkOpener = staticCompositionLocalOf<((String) -> Unit)?> { null }

fun AnnotatedString.Builder.addVerbaLinks(text: String, colour: Color, onLink: (String) -> Unit) {
    VerbaLinks.linksIn(text).forEach { link ->
        val style = TextLinkStyles(style = SpanStyle(color = colour, textDecoration = TextDecoration.Underline))
        addLink(LinkAnnotation.Clickable(tag = link.url, styles = style) { onLink(link.url) }, link.start, link.end)
    }
}

@Composable
fun rememberVerbaLinkOpener(): (url: String?, title: String) -> Unit {
    val navigator = LocalAppNavigator.current
    val web = rememberWebOpener()
    val joinMeeting = rememberMeetingJoiner()
    return remember(navigator, web, joinMeeting) {
        { url, title ->
            when (val target = VerbaLinks.targetOf(url)) {
                is VerbaLinkTarget.Meeting -> joinMeeting(target.code)
                is VerbaLinkTarget.Chat -> navigator.open(VerbaChatRoute(ulid = target.ulid, title = title, messageId = target.messageId))
                is VerbaLinkTarget.Slack -> navigator.open(VerbaSlackChatRoute(channelId = target.channelId, title = title))
                is VerbaLinkTarget.CallSummary -> navigator.open(VerbaCallSummaryUlidRoute(callUlid = target.callUlid, title = title))
                null -> url?.let(web)
            }
        }
    }
}

@Composable
fun VerbaNewDeskSheet(onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val web = rememberWebOpener()
    val scope = rememberCoroutineScope()
    val colors = LocalAikuColors.current
    var name by remember { mutableStateOf("") }
    var description by remember { mutableStateOf("") }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    var needsWeb by remember { mutableStateOf(false) }
    val failed = stringResource(R.string.verba_new_desk_failed)

    AikuBottomSheet(
        title = stringResource(R.string.verba_new_desk_title),
        onDismiss = onDismiss,
        footer = {
            if (needsWeb) {
                AikuButton(
                    text = stringResource(R.string.verba_join_open),
                    onClick = { hub.settings?.join?.webUrl?.let(web) },
                    modifier = Modifier.fillMaxWidth(),
                    style = ButtonStyle.Outline,
                )
            } else {
                AikuButton(
                    text = stringResource(R.string.verba_new_desk_create),
                    onClick = {
                        isSaving = true
                        problem = null
                        scope.launch {
                            when (val result = client.createPublicDesk(name.trim(), description.trim())) {
                                is GoodsOutResult.Loaded -> {
                                    hubController.refresh()
                                    onDismiss()
                                    navigator.open(VerbaSlackChatRoute(channelId = result.value.id, title = "#${name.trim()}"))
                                }
                                is GoodsOutResult.Forbidden -> needsWeb = true
                                is GoodsOutResult.Invalid -> problem = result.errors.values.flatten().firstOrNull() ?: result.message.ifBlank { failed }
                                else -> problem = failed
                            }
                            isSaving = false
                        }
                    },
                    enabled = name.isNotBlank() && !isSaving,
                    isLoading = isSaving,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            PlainTextField(value = name, onValueChange = { name = it.take(MAX_NAME) }, placeholder = stringResource(R.string.verba_new_desk_name))
            PlainTextField(value = description, onValueChange = { description = it.take(MAX_DESCRIPTION) }, placeholder = stringResource(R.string.verba_new_desk_description), isMultiLine = true, minHeight = 80.dp)
            if (needsWeb) {
                Text(text = stringResource(R.string.verba_new_desk_on_web), fontSize = 14.sp, color = colors.textSecondary)
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

private const val MAX_NAME = 80
private const val MAX_DESCRIPTION = 250
