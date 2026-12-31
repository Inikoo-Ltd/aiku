package io.aiku.droid.ui.verba

import io.aiku.droid.ui.navigation.VerbaSlackThreadRoute
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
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
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.createPrivateDesk
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.SegmentedControl
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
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
                is VerbaLinkTarget.Slack -> {
                    navigator.open(VerbaSlackChatRoute(channelId = target.channelId, title = title, focusTs = target.threadTs ?: target.ts))
                    target.threadTs?.let { threadTs -> navigator.open(VerbaSlackThreadRoute(channelId = target.channelId, ts = threadTs, title = title, focusTs = target.replyTs)) }
                }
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
    var isPrivate by remember { mutableStateOf(false) }
    var personQuery by remember { mutableStateOf("") }
    val chosen = remember { mutableStateListOf<Long>() }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    var needsWeb by remember { mutableStateOf(false) }
    val failed = stringResource(R.string.verba_new_desk_failed)
    val needsPeople = stringResource(R.string.verba_new_desk_need_people)
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val canChooseKind = hub.desks.isVerbaAdmin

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
                        if (isPrivate && chosen.isEmpty()) {
                            problem = needsPeople
                        } else {
                            isSaving = true
                            problem = null
                            scope.launch {
                                val deskName = name.trim()
                                val result = with(client) {
                                    if (isPrivate) {
                                        createPrivateDesk(deskName, description, chosen.toList()).map { VerbaChatRoute(ulid = it.ulid, title = deskName) }
                                    } else {
                                        createPublicDesk(deskName, description.trim()).map { VerbaSlackChatRoute(channelId = it.id, title = "#$deskName") }
                                    }
                                }
                                when (result) {
                                    is GoodsOutResult.Loaded -> {
                                        hubController.refresh()
                                        onDismiss()
                                        navigator.open(result.value)
                                    }
                                    is GoodsOutResult.Forbidden -> if (isPrivate) problem = result.message.ifBlank { failed } else needsWeb = true
                                    is GoodsOutResult.Invalid -> problem = result.errors.values.flatten().firstOrNull() ?: result.message.ifBlank { failed }
                                    else -> problem = failed
                                }
                                isSaving = false
                            }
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
            if (canChooseKind) {
                SegmentedControl(
                    options = listOf(stringResource(R.string.verba_desk_public), stringResource(R.string.verba_desks_private_tag)),
                    selectedIndex = if (isPrivate) 1 else 0,
                    onSelect = { index ->
                        isPrivate = index == 1
                        problem = null
                    },
                )
                Text(
                    text = stringResource(if (isPrivate) R.string.verba_new_desk_private_note else R.string.verba_new_desk_public_note),
                    fontSize = 13.sp,
                    color = colors.textSecondary,
                )
            }
            PlainTextField(value = name, onValueChange = { name = it.take(MAX_NAME) }, placeholder = stringResource(R.string.verba_new_desk_name))
            PlainTextField(value = description, onValueChange = { description = it.take(MAX_DESCRIPTION) }, placeholder = stringResource(R.string.verba_new_desk_description), isMultiLine = true, minHeight = 80.dp)
            if (isPrivate) {
                Text(text = stringResource(R.string.verba_new_desk_people), fontSize = 13.sp, color = colors.text)
                SearchField(value = personQuery, onValueChange = { personQuery = it }, placeholder = stringResource(R.string.verba_find_coworker))
                hub.coworkers
                    .filter { it.id != myId && (it.id in chosen || hub.isCalled(it.id, it.name, personQuery)) }
                    .sortedWith(compareByDescending<VerbaCoworker> { it.id in chosen }.thenBy { hub.nameOf(it.id, it.name) })
                    .take(MAX_PEOPLE_SHOWN)
                    .forEach { person ->
                        CheckboxRow(
                            label = hub.nameOf(person.id, person.name),
                            checked = person.id in chosen,
                            onCheckedChange = { isChecked ->
                                if (isChecked) chosen.add(person.id) else chosen.remove(person.id)
                                problem = null
                            },
                        )
                    }
            }
            if (needsWeb) {
                Text(text = stringResource(R.string.verba_new_desk_on_web), fontSize = 14.sp, color = colors.textSecondary)
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

private const val MAX_NAME = 80
private const val MAX_DESCRIPTION = 250
private const val MAX_PEOPLE_SHOWN = 40
