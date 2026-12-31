package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.polish
import io.aiku.droid.data.session.SavedVerbaDraft
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.data.session.VerbaDraftStore
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancelChildren
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.job
import kotlinx.coroutines.launch
import kotlinx.coroutines.plus
import kotlinx.coroutines.withContext
import java.time.LocalDateTime
import java.time.ZonedDateTime
import java.util.UUID

object VerbaPlaces {
    fun conversation(ulid: String): String = "chat-$ulid"

    fun slack(channelId: Long, threadTs: String? = null): String = if (threadTs == null) "slack-$channelId" else "slack-$channelId-$threadTs"

    fun hasDraft(places: Set<String>, place: String): Boolean = places.any { it == place || it.startsWith("$place-") }
}

class VerbaDrafts(private val store: VerbaDraftStore, private val sessions: SessionRepository, private val scope: CoroutineScope) {

    val work: CoroutineScope = scope + SupervisorJob(scope.coroutineContext.job)

    private val boxes = mutableMapOf<String, VerbaDraftBox>()
    private val storing = Any()
    private var ownerId: Long? = null
    private var saved: Map<String, SavedVerbaDraft> = emptyMap()
    private var saving: Job? = null
    private val mutablePlaces = MutableStateFlow<Set<String>>(emptySet())
    val places: StateFlow<Set<String>> = mutablePlaces.asStateFlow()

    fun start() {
        scope.launch {
            sessions.session.map { it?.userId }.distinctUntilChanged().collect(::belongTo)
        }
    }

    fun box(place: String): VerbaDraftBox {
        belongTo(sessions.session.value?.userId)
        return boxes.getOrPut(place) {
            VerbaDraftBox(this, saved[place]?.let { VerbaDraft(text = it.text, mentioned = it.mentioned) } ?: VerbaDraft())
        }
    }

    internal fun textChanged() {
        val userId = ownerId ?: return
        mutablePlaces.value = unsent().keys
        saving?.cancel()
        saving = work.launch {
            delay(SAVE_AFTER_MILLIS)
            val drafts = unsent()
            saved = drafts
            withContext(Dispatchers.IO) {
                synchronized(storing) {
                    if (sessions.session.value?.userId == userId) {
                        store.save(userId, drafts)
                    }
                }
            }
        }
    }

    private fun unsent(): Map<String, SavedVerbaDraft> {
        val shown = boxes.mapValues { (_, box) -> box.state.value.let { SavedVerbaDraft(it.text, it.mentioned) } }
        return (saved + shown).filterValues { it.text.isNotBlank() }
    }

    private fun belongTo(userId: Long?) {
        if (userId != null && userId == ownerId) {
            return
        }
        if (ownerId != null || userId == null) {
            work.coroutineContext.cancelChildren()
            boxes.values.forEach { it.reset() }
            saved = emptyMap()
            synchronized(storing) { store.clear() }
        }
        ownerId = userId
        if (userId != null) {
            saved = store.read(userId)
        }
        mutablePlaces.value = unsent().keys
    }

    private companion object {
        const val SAVE_AFTER_MILLIS = 300L
    }
}

class VerbaDraftBox(private val drafts: VerbaDrafts, initial: VerbaDraft) {

    private val mutableState = MutableStateFlow(initial)
    val state: StateFlow<VerbaDraft> = mutableState.asStateFlow()

    fun change(transform: (VerbaDraft) -> VerbaDraft) {
        val before = mutableState.value
        mutableState.update(transform)
        val after = mutableState.value
        if (before.text != after.text || before.mentioned != after.mentioned) {
            drafts.textChanged()
        }
    }

    internal fun reset() {
        mutableState.value = VerbaDraft()
    }

    fun showProgress(fraction: Float) = change { it.copy(progress = fraction) }

    fun send(limit: VerbaTextLimit, isNotifyingEveryone: Boolean = false, deliver: suspend (VerbaParcel) -> VerbaDelivery) {
        val draft = mutableState.value
        if (draft.isSending || !draft.hasContent || limit.isTooLong(draft.text)) {
            return
        }
        post(draft.parcel(::newKey, isNotifyingEveryone), deliver)
    }

    fun sendGif(url: String, deliver: suspend (VerbaParcel) -> VerbaDelivery) {
        val draft = mutableState.value
        post(VerbaParcel(key = newKey(), kind = VerbaParcelKind.Gif, text = url, parentId = draft.replyTo?.id, isAlsoToChannel = draft.isAlsoToChannel), deliver)
    }

    fun sendVoice(recording: VerbaUpload, seconds: Double, label: String, deliver: suspend (VerbaParcel) -> VerbaDelivery) {
        val voice = VerbaSlackRules.voiceNoteOf(recording, LocalDateTime.now())
        post(VerbaParcel(key = newKey(), kind = VerbaParcelKind.Voice, voice = voice, voiceSeconds = seconds, voiceLabel = label, parentId = mutableState.value.replyTo?.id), deliver)
    }

    fun post(parcel: VerbaParcel, deliver: suspend (VerbaParcel) -> VerbaDelivery) {
        if (mutableState.value.isSending) {
            change { it.keeping(parcel) }
            return
        }
        change { it.starting(parcel) }
        drafts.work.launch {
            val delivery = deliver(parcel)
            change { it.settled(parcel, delivery) }
        }
    }

    fun schedule(moment: ZonedDateTime, isNotifyingEveryone: Boolean, onDone: (VerbaChangeOutcome) -> Unit, deliver: suspend (VerbaParcel) -> VerbaDelivery) {
        val draft = mutableState.value
        if (draft.isSending || !draft.canSchedule) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        val parcel = draft.parcel(::newKey, isNotifyingEveryone)
        change { it.starting(parcel) }
        drafts.work.launch {
            when (val delivery = deliver(parcel)) {
                VerbaDelivery.Sent -> {
                    change { it.after(parcel).copy(sending = null) }
                    onDone(VerbaChangeOutcome.Done)
                }
                VerbaDelivery.AsksEveryone -> change { it.copy(sending = null, everyoneAsk = VerbaEveryoneAsk.SendLater(moment)) }
                else -> {
                    change { it.copy(sending = null) }
                    onDone(VerbaChangeOutcome.Refused((delivery as? VerbaDelivery.Refused)?.reason))
                }
            }
        }
    }

    fun polish(client: VerbaClient, onOutcome: (VerbaPolishOutcome) -> Unit, sendAfter: (() -> Unit)?) {
        val draft = mutableState.value
        val text = draft.text.trim()
        if (text.isEmpty() || draft.isPolishing || draft.isSending) {
            return
        }
        change { it.copy(isPolishing = true, problem = null) }
        drafts.work.launch {
            val result = client.polish(text)
            change { it.copy(isPolishing = false) }
            if (mutableState.value.text.trim() != text) {
                return@launch
            }
            when (result) {
                is GoodsOutResult.Loaded -> {
                    if (result.value.isPolished) {
                        change { it.typed(result.value.text) }
                    }
                    onOutcome(if (result.value.isKept) VerbaPolishOutcome.Kept else VerbaPolishOutcome.Done)
                    sendAfter?.invoke()
                }
                else -> onOutcome(VerbaPolishOutcome.Failed((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason))
            }
        }
    }

    private fun newKey(): String = UUID.randomUUID().toString()
}
