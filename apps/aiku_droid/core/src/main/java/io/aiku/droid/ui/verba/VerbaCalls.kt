package io.aiku.droid.ui.verba

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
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
        val call = remember(route.callUlid) {
            VerbaOngoingCall.engineFor(route.callUlid) {
                VerbaCallEngine(
                    client = container.verbaClient,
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
        VerbaCallScreen(call = call, title = route.title, isAnswering = route.isAnswering)
    }
}

@Composable
fun rememberMeetingJoiner(): (code: String) -> Unit {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val permissions = rememberCallPermissions()
    var isJoining by remember { mutableStateOf(false) }
    return { code ->
        if (!isJoining) {
            permissions.withMicrophone {
                isJoining = true
                scope.launch {
                    when (val result = client.joinMeeting(code)) {
                        is GoodsOutResult.Loaded -> {
                            val join = result.value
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
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val permissions = rememberCallPermissions()
    var isStarting by remember { mutableStateOf(false) }
    val startNow = { isVideo: Boolean ->
        if (!isStarting) {
            isStarting = true
            scope.launch {
                when (val result = client.startCall(conversation.ulid, isVideo)) {
                    is GoodsOutResult.Loaded -> {
                        VerbaCallHandoff.hand(result.value)
                        navigator.open(
                            VerbaCallRoute(
                                callId = 0,
                                conversationUlid = conversation.ulid,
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
    val start = { isVideo: Boolean -> permissions.withMicrophone { startNow(isVideo) } }
    HeaderIconButton(icon = R.drawable.ic_ui_phone, description = stringResource(R.string.verba_call_voice), onClick = { start(false) })
    HeaderIconButton(icon = R.drawable.ic_verba_video, description = stringResource(R.string.verba_call_video), onClick = { start(true) })
}
