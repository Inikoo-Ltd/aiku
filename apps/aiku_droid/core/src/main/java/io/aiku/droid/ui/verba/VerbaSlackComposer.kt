package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaSchedulePlace
import io.aiku.droid.data.api.VerbaScheduledMessage
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.schedule
import io.aiku.droid.data.api.sendSlackFiles
import io.aiku.droid.data.api.sendSlackMessage
import io.aiku.droid.data.api.transcribeVoice
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.drop
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import java.time.LocalDate
import java.time.ZonedDateTime

data class VerbaSlackLimits(val maxFileBytes: Long? = null, val maxLargeFileBytes: Long? = null, val memberCount: Int? = null) {
    val files: VerbaFileRules get() = VerbaFileRules.slack(maxFileBytes, maxLargeFileBytes)

    companion object {
        fun of(write: VerbaSlackWrite?, memberCount: Int?) = VerbaSlackLimits(write?.maxFileBytes, write?.maxLargeFileBytes, write?.memberCount ?: memberCount)
    }
}

fun VerbaSlackLimits.objectionTo(parcel: VerbaParcel): VerbaDelivery? {
    val fitted = files.fit(parcel.attachments)
    return when {
        !fitted.isComplete -> VerbaDelivery.DoesNotFit(fitted)
        !parcel.isNotifyingEveryone && VerbaSlackMentions.needsEveryoneConfirm(parcel.slackText, memberCount) -> VerbaDelivery.AsksEveryone
        else -> null
    }
}

suspend fun VerbaClient.sendToSlack(channelId: Long, threadTs: String?, parcel: VerbaParcel, limits: VerbaSlackLimits, onProgress: (Float) -> Unit): GoodsOutResult<Unit> = when {
    parcel.voice != null -> {
        val transcript = (transcribeVoice(parcel.voice) as? GoodsOutResult.Loaded)?.value
        sendSlackFiles(channelId, listOf(parcel.voice), parcel.voiceTextOf(transcript), parcel.key, threadTs)
    }
    parcel.attachments.isNotEmpty() -> sendSlackFiles(
        channelId,
        parcel.attachments.map { it.upload },
        parcel.slackText,
        parcel.key,
        threadTs,
        largeAbove = VerbaSlackRules.largeAbove(limits.maxFileBytes, limits.maxLargeFileBytes),
        isNotifyingEveryone = parcel.isNotifyingEveryone,
        onProgress = onProgress,
    )
    else -> sendSlackMessage(channelId, parcel.slackText, parcel.key, threadTs, parcel.isAlsoToChannel, parcel.isNotifyingEveryone)
}

class VerbaSlackComposer(
    private val client: VerbaClient,
    val box: VerbaDraftBox,
    private val channelId: Long,
    private val threadTs: String?,
    scope: CoroutineScope,
    onSent: () -> Unit,
    private val onSessionExpired: () -> Unit,
) {
    val scheduledBook = VerbaScheduledBook(client, scope)
    var limits = VerbaSlackLimits()

    init {
        scope.launch { box.state.map { it.sentCount }.distinctUntilChanged().drop(1).collect { onSent() } }
    }

    fun attach(files: List<VerbaAttachmentDraft>) = box.change { it.attaching(files, limits.files) }

    fun send(isNotifyingEveryone: Boolean = false) = box.send(VerbaTextLimit.Slack, isNotifyingEveryone, ::deliver)

    fun sendGif(url: String) = box.sendGif(url, ::deliver)

    fun sendVoice(recording: VerbaUpload, seconds: Double, label: String) = box.sendVoice(recording, seconds, label, ::deliver)

    fun retry(parcel: VerbaParcel) = box.post(parcel, ::deliver)

    fun polish(isSendingAfter: Boolean, onOutcome: (VerbaPolishOutcome) -> Unit) = box.polish(client, onOutcome, sendAfter = if (isSendingAfter) ({ send() }) else null)

    fun schedule(moment: ZonedDateTime, isNotifyingEveryone: Boolean = false, onDone: (VerbaChangeOutcome) -> Unit) =
        box.schedule(moment, isNotifyingEveryone, onDone) { parcel ->
            limits.objectionTo(parcel) ?: watched(scheduleInSlack(client, channelId, threadTs, parcel, VerbaSchedule.wireOf(moment, scheduledBook.accountZone), scheduledBook::added))
        }

    private suspend fun deliver(parcel: VerbaParcel): VerbaDelivery =
        limits.objectionTo(parcel) ?: watched(client.sendToSlack(channelId, threadTs, parcel, limits, box::showProgress))

    private fun watched(result: GoodsOutResult<Unit>): VerbaDelivery {
        if (result is GoodsOutResult.SessionExpired) {
            onSessionExpired()
        }
        return VerbaDelivery.of(result)
    }
}

suspend fun scheduleInSlack(client: VerbaClient, channelId: Long, threadTs: String?, parcel: VerbaParcel, sendAt: String, onAdded: (VerbaScheduledMessage) -> Unit): GoodsOutResult<Unit> {
    val result = client.schedule(
        VerbaSchedulePlace.Slack(channelId),
        parcel.slackText,
        sendAt,
        parcel.key,
        threadTs = threadTs,
        isAlsoToChannel = parcel.isAlsoToChannel,
        isNotifyingEveryone = parcel.isNotifyingEveryone,
    )
    if (result is GoodsOutResult.Loaded) {
        onAdded(result.value)
    }
    return with(client) { result.map { } }
}

@Composable
fun VerbaSlackComposerBox(
    composer: VerbaSlackComposer,
    write: VerbaSlackWrite?,
    placeholder: String,
    myId: Long,
    onShowScheduled: () -> Unit,
    extra: @Composable RowScope.(VerbaDraft) -> Unit = {},
) {
    val draft by composer.box.state.collectAsStateWithLifecycle()
    val pickFiles = rememberVerbaFilePicker(onPicked = composer::attach)
    var isSendLaterOpen by remember { mutableStateOf(false) }
    val showScheduled = rememberScheduledToast()
    val voiceLabel = stringResource(R.string.verba_voice_message)
    VerbaDraftNotes(draft = draft, box = composer.box, onRetry = composer::retry)
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val matches = VerbaSlackMentions.suggestionsFor(draft.text, write?.people.orEmpty(), write?.channels.orEmpty()) { hub.nameOf(null, it) }
    if (matches.isNotEmpty()) {
        VerbaSlackMentionSuggestions(matches = matches, hub = hub, onPick = { person: VerbaSlackMentionable -> composer.box.change { it.mentioning(person) } })
    } else {
        VerbaEmojiSuggestions(draft = draft.text, onDraft = { text -> composer.box.change { it.typed(text) } })
    }
    VerbaMessageBox(
        draft = draft.text,
        onDraft = { text -> composer.box.change { it.typed(text) } },
        placeholder = placeholder,
        flavour = VerbaFormatFlavour.Slack,
        onAttach = pickFiles,
        onGif = composer::sendGif,
    ) {
        extra(draft)
        VerbaDraftSendButton(
            draft = draft,
            limit = VerbaTextLimit.Slack,
            onSend = { composer.send() },
            onSendLater = { isSendLaterOpen = true },
            onVoice = { recording, seconds -> composer.sendVoice(recording, seconds, voiceLabel) },
        )
    }
    if (isSendLaterOpen) {
        VerbaSendLaterSheet(
            book = composer.scheduledBook,
            myId = myId,
            onPick = { moment ->
                isSendLaterOpen = false
                composer.schedule(moment) { outcome -> showScheduled(moment, outcome) }
            },
            onShowScheduled = {
                isSendLaterOpen = false
                onShowScheduled()
            },
            onDismiss = { isSendLaterOpen = false },
        )
    }
    VerbaEveryoneQuestion(
        ask = draft.everyoneAsk,
        onSendNow = { composer.send(isNotifyingEveryone = true) },
        onSendLater = { moment -> composer.schedule(moment, isNotifyingEveryone = true) { outcome -> showScheduled(moment, outcome) } },
        onDismiss = { composer.box.change { it.copy(everyoneAsk = null) } },
    )
}

@Composable
fun VerbaDraftSendButton(draft: VerbaDraft, limit: VerbaTextLimit, onSend: () -> Unit, onSendLater: () -> Unit, onVoice: (VerbaUpload, Double) -> Unit) {
    if (draft.hasContent || draft.sending == VerbaParcelKind.Message) {
        VerbaSendButton(
            isEnabled = draft.hasContent && !draft.isSending && !draft.isPolishing && !limit.isTooLong(draft.text),
            onSend = onSend,
            onSendLater = if (draft.canSchedule) onSendLater else null,
        )
    } else {
        VerbaVoiceRecorderButton(onRecorded = onVoice)
    }
}

@Composable
fun VerbaEveryoneQuestion(ask: VerbaEveryoneAsk?, onSendNow: () -> Unit, onSendLater: (ZonedDateTime) -> Unit, onDismiss: () -> Unit) {
    ask ?: return
    VerbaNotifyEveryoneDialog(
        onConfirm = {
            when (ask) {
                VerbaEveryoneAsk.SendNow -> onSendNow()
                is VerbaEveryoneAsk.SendLater -> onSendLater(ask.moment)
            }
        },
        onDismiss = onDismiss,
    )
}

@Composable
fun rememberScheduledToast(): (ZonedDateTime, VerbaChangeOutcome) -> Unit {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    return remember(toasts, resources) {
        { moment, outcome ->
            when (outcome) {
                VerbaChangeOutcome.Done -> toasts.show(
                    resources.getString(R.string.verba_scheduled_for, VerbaSchedule.label(moment, LocalDate.now(moment.zone), resources.getString(R.string.verba_today))),
                    ToastKind.Success,
                )
                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_scheduled_failed), ToastKind.Error)
            }
        }
    }
}

@Composable
fun VerbaSlackGapLine() {
    Text(
        text = stringResource(R.string.verba_slack_gap),
        fontSize = 12.sp,
        color = LocalAikuColors.current.textSecondary,
        modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp),
    )
}
