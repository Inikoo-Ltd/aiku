package io.aiku.droid.ui.goodsout.extra

import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import io.aiku.droid.R
import io.aiku.droid.data.api.ChatContextKind
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaOutgoing
import io.aiku.droid.data.api.openContext
import io.aiku.droid.data.api.sendMessage
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AlertTone
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.InlineAlert
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.verba.VerbaAttempt
import kotlinx.coroutines.launch
import java.util.UUID

@Composable
fun AskCrmSendScreen(client: VerbaClient, kind: ChatContextKind, contextId: Long, reference: String) {
    val navigator = LocalAppNavigator.current
    val scope = rememberCoroutineScope()
    var message by rememberSaveable(kind, contextId) { mutableStateOf("") }
    var sentConversation by rememberSaveable(kind, contextId) { mutableStateOf<String?>(null) }
    var attempt by remember(kind, contextId) { mutableStateOf<VerbaAttempt?>(null) }
    var isSending by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    val contextType = if (kind == ChatContextKind.PickingSession) "PickingSession" else "DeliveryNote"

    fun send() {
        val body = message.trim()
        if (body.isEmpty() || isSending) {
            return
        }
        val current = attempt?.takeIf { it.signature == listOf(body) } ?: VerbaAttempt(listOf(body), UUID.randomUUID().toString())
        attempt = current
        isSending = true
        problem = null
        scope.launch {
            val sent = when (val opened = client.openContext(contextType, contextId)) {
                is GoodsOutResult.Loaded -> client.sendMessage(opened.value.ulid, VerbaOutgoing(idempotencyKey = current.key, body = body)).let { result ->
                    if (result is GoodsOutResult.Loaded) opened.value.ulid else null.also { problem = result.problem() }
                }
                else -> null.also { problem = opened.problem() }
            }
            if (sent != null) {
                sentConversation = sent
                message = ""
                attempt = null
            }
            isSending = false
        }
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.goodsout_extra_ask_crm), kicker = reference) },
        footer = {
            PlainTextField(
                value = message,
                onValueChange = { message = it },
                placeholder = stringResource(R.string.goodsout_extra_message_placeholder),
                isMultiLine = true,
            )
            AikuButton(
                text = stringResource(R.string.goodsout_extra_send),
                onClick = ::send,
                icon = R.drawable.ic_ui_next,
                enabled = message.isNotBlank(),
                isLoading = isSending,
                height = 52.dp,
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        problem?.let { GoodsOutLoadProblem(problem = it, title = stringResource(R.string.goodsout_extra_chat_failed), onRetry = ::send) }
        sentConversation?.let { ulid ->
            InlineAlert(
                title = stringResource(R.string.goodsout_extra_crm_sent),
                tone = AlertTone.Success,
                actionLabel = stringResource(R.string.goodsout_extra_open_in_verba),
                onAction = { navigator.open(VerbaChatRoute(ulid = ulid, title = reference)) },
            )
        }
    }
}
