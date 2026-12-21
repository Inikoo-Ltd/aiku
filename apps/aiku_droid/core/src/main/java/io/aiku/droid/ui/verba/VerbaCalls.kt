package io.aiku.droid.ui.verba

import android.content.ClipData
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.VerbaCallRoute
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch

fun NavGraphBuilder.verbaCallDestinations(container: AppContainer) {
    composable<VerbaCallRoute> { entry ->
        val route = entry.toRoute<VerbaCallRoute>()
        val context = LocalContext.current
        val myId = LocalStaff.current.userId
        val navigator = LocalAppNavigator.current
        var wasOpened by rememberSaveable { mutableStateOf(false) }
        val call = remember(route.callUlid) {
            if (wasOpened) {
                return@remember VerbaOngoingCall.find(route.callUlid)
            }
            VerbaOngoingCall.engineFor(route.callUlid) {
                VerbaCallEngine(
                    client = container.verbaClient,
                    myId = myId,
                    appContext = context.applicationContext,
                    callEvents = container.liveUpdates.events(LiveChannelNames.personal(myId))
                        .filter { it.event == LIVE_STAFF_CALL }
                        .map { it.data },
                    callUlid = route.callUlid,
                    conversationUlid = route.conversationUlid,
                    title = route.title,
                    isIncoming = route.isIncoming,
                    isVideo = route.isVideo,
                    isMeeting = route.isMeeting,
                )
            }
        }
        LaunchedEffect(call) {
            wasOpened = true
            if (call == null) {
                navigator.back()
            }
        }
        call?.let { VerbaCallScreen(call = it, isAnswering = route.isAnswering, isAnsweringWithCamera = route.isAnsweringWithCamera) }
    }
}

@Composable
fun rememberMeetingJoiner(): (code: String) -> Unit {
    val open = rememberMeetingOpener()
    return remember(open) { { code -> open(code, emptyList()) } }
}

@Composable
fun rememberMeetingOpener(): (code: String, invite: List<Long>) -> Unit {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val permissions = rememberCallPermissions()
    var isJoining by remember { mutableStateOf(false) }
    return { code, invite ->
        if (!isJoining) {
            permissions.withMicrophone {
                isJoining = true
                scope.launch {
                    when (val result = client.joinMeeting(code)) {
                        is GoodsOutResult.Loaded -> {
                            val join = result.value
                            if (invite.isNotEmpty()) {
                                client.inviteToCall(join.call.ulid, invite)
                            }
                            VerbaCallHandoff.hand(join)
                            navigator.open(
                                VerbaCallRoute(
                                    callId = 0,
                                    conversationUlid = join.call.conversationUlid.orEmpty(),
                                    title = join.call.conversationName?.takeIf { it.isNotBlank() } ?: resources.getString(R.string.verba_meeting),
                                    isVideo = true,
                                    isIncoming = false,
                                    callUlid = join.call.ulid,
                                    isMeeting = true,
                                ),
                            )
                        }
                        is GoodsOutResult.Forbidden, is GoodsOutResult.NotFound -> toasts.show(resources.getString(R.string.verba_meeting_closed), ToastKind.Error)
                        else -> toasts.show(resources.getString(R.string.verba_meeting_join_failed), ToastKind.Error)
                    }
                    isJoining = false
                }
            }
        }
    }
}

@Composable
fun VerbaCallButtons(conversation: VerbaConversation, title: String) {
    val startCall = rememberCallStarter()
    HeaderIconButton(icon = R.drawable.ic_ui_phone, description = stringResource(R.string.verba_call_voice), onClick = { startCall(title, false) { conversation.ulid } })
    HeaderIconButton(icon = R.drawable.ic_verba_video, description = stringResource(R.string.verba_call_video), onClick = { startCall(title, true) { conversation.ulid } })
}

@Composable
fun rememberCallStarter(): (title: String, isVideo: Boolean, conversationUlid: suspend () -> String?) -> Unit {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val permissions = rememberCallPermissions()
    var isStarting by remember { mutableStateOf(false) }
    val startNow = { title: String, isVideo: Boolean, conversationUlid: suspend () -> String? ->
        if (!isStarting) {
            isStarting = true
            scope.launch {
                val ulid = conversationUlid()
                when (val result = if (ulid != null) client.startCall(ulid, isVideo) else GoodsOutResult.Unreachable) {
                    is GoodsOutResult.Loaded -> {
                        VerbaCallHandoff.hand(result.value)
                        navigator.open(
                            VerbaCallRoute(
                                callId = 0,
                                conversationUlid = ulid.orEmpty(),
                                title = title,
                                isVideo = isVideo,
                                isIncoming = false,
                                callUlid = result.value.call.ulid,
                            ),
                        )
                    }
                    is GoodsOutResult.Forbidden -> toasts.show(result.message.ifBlank { resources.getString(R.string.verba_call_failed) }, ToastKind.Error)
                    is GoodsOutResult.Invalid -> toasts.show(result.message.ifBlank { resources.getString(R.string.verba_call_failed) }, ToastKind.Error)
                    else -> toasts.show(resources.getString(R.string.verba_call_failed), ToastKind.Error)
                }
                isStarting = false
            }
        }
    }
    return { title, isVideo, conversationUlid -> permissions.withMicrophone { startNow(title, isVideo, conversationUlid) } }
}

@Composable
fun NewMeetingSheet(onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val openMeeting = rememberMeetingOpener()
    val myId = hub.settings?.userId ?: LocalStaff.current.userId
    var name by remember { mutableStateOf("") }
    var query by remember { mutableStateOf("") }
    var chosen by remember { mutableStateOf(emptySet<Long>()) }
    var meeting by remember { mutableStateOf<VerbaNewMeeting?>(null) }
    var busy by remember { mutableStateOf<NewMeetingStep?>(null) }
    val ensureMeeting: suspend () -> VerbaNewMeeting? = {
        meeting ?: (client.createMeeting(name.take(MEETING_NAME_LENGTH)) as? GoodsOutResult.Loaded)?.value?.takeIf { it.code.isNotBlank() }?.also { created ->
            VerbaMeetingCodes.madeHere.rememberCode(created.code)
            meeting = created
        }
    }
    val run = { step: NewMeetingStep, action: suspend (VerbaNewMeeting) -> Unit ->
        if (busy == null) {
            busy = step
            scope.launch {
                val created = ensureMeeting()
                if (created == null) {
                    toasts.show(resources.getString(R.string.verba_call_meeting_failed), ToastKind.Error)
                } else {
                    action(created)
                }
                busy = null
            }
        }
    }
    AikuBottomSheet(
        title = stringResource(R.string.verba_call_new_meeting),
        onDismiss = onDismiss,
        pinnedTop = {
            CallTextField(
                value = name,
                onValueChange = { if (meeting == null) name = it.take(MEETING_NAME_LENGTH) },
                placeholder = stringResource(R.string.verba_call_meeting_name),
                maxLines = 1,
                modifier = Modifier.fillMaxWidth(),
            )
            SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_call_add_people_search), modifier = Modifier.fillMaxWidth().padding(top = 8.dp))
        },
        footer = {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.fillMaxWidth()) {
                AikuButton(
                    text = stringResource(R.string.verba_call_copy_link_short),
                    onClick = {
                        run(NewMeetingStep.Link) { created ->
                            clipboard.setClipEntry(ClipEntry(ClipData.newPlainText("meeting", created.url)))
                            toasts.show(resources.getString(R.string.verba_call_link_copied), ToastKind.Success)
                        }
                    },
                    style = ButtonStyle.Soft,
                    icon = R.drawable.ic_verba_link,
                    isLoading = busy == NewMeetingStep.Link,
                    modifier = Modifier.weight(1f),
                )
                AikuButton(
                    text = stringResource(R.string.verba_call_start_meeting),
                    onClick = {
                        run(NewMeetingStep.Start) { created ->
                            onDismiss()
                            openMeeting(created.code, chosen.toList())
                        }
                    },
                    icon = R.drawable.ic_verba_video,
                    isLoading = busy == NewMeetingStep.Start,
                    modifier = Modifier.weight(1f),
                )
            }
        },
    ) {
        Text(
            text = stringResource(R.string.verba_call_meeting_note),
            fontSize = 13.sp,
            lineHeight = 18.sp,
            color = LocalAikuColors.current.textTertiary,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
        )
        SheetHeading(stringResource(R.string.verba_call_meeting_invite))
        CoworkerChecklist(hub = hub, query = query, exclude = setOf(myId), chosen = chosen, onChosen = { chosen = it })
        Spacer(modifier = Modifier.height(8.dp))
    }
}

private enum class NewMeetingStep { Link, Start }

private const val MEETING_NAME_LENGTH = 120
