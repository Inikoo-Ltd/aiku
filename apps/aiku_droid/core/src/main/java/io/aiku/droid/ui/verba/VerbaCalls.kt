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
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaCallRoute
import kotlinx.coroutines.launch

fun NavGraphBuilder.verbaCallDestinations(container: AppContainer) {
    composable<VerbaCallRoute> { entry ->
        val route = entry.toRoute<VerbaCallRoute>()
        val context = LocalContext.current
        val call: VerbaCallViewModel = viewModel(
            key = "verba-call-${route.callUlid}",
            factory = viewModelFactory {
                initializer {
                    VerbaCallViewModel(
                        client = container.verbaClient,
                        appContext = context.applicationContext,
                        callUlid = route.callUlid,
                        isIncoming = route.isIncoming,
                        isVideo = route.isVideo,
                    )
                }
            },
        )
        VerbaCallScreen(call = call, title = route.title)
    }
}

@Composable
fun VerbaCallButtons(conversation: VerbaConversation, title: String) {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var isStarting by remember { mutableStateOf(false) }
    val start = { isVideo: Boolean ->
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
    HeaderIconButton(icon = io.aiku.droid.R.drawable.ic_ui_phone, description = stringResource(R.string.verba_call_voice), onClick = { start(false) })
    HeaderIconButton(icon = io.aiku.droid.R.drawable.ic_verba_video, description = stringResource(R.string.verba_call_video), onClick = { start(true) })
}
