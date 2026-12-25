package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaUpload
import java.time.ZonedDateTime

data class VerbaAttachmentDraft(val key: String, val upload: VerbaUpload, val isImage: Boolean)

data class VerbaTooBig(val name: String, val limitBytes: Long) {
    val limitMegabytes: Long get() = limitBytes / (1024L * 1024L)
}

class VerbaFileRules(val maxFiles: Int, val maxBytesOf: (VerbaUpload) -> Long) {

    fun fit(files: List<VerbaAttachmentDraft>): VerbaFittedFiles {
        val (fitting, tooBig) = files.distinctBy { it.key }.partition { (it.upload.sizeBytes ?: 0L) <= maxBytesOf(it.upload) }
        return VerbaFittedFiles(
            kept = fitting.take(maxFiles),
            tooBig = tooBig.firstOrNull()?.upload?.let { VerbaTooBig(it.name, maxBytesOf(it)) },
            leftOutCount = (fitting.size - maxFiles).coerceAtLeast(0),
            maxFiles = maxFiles,
        )
    }

    companion object {
        const val MAX_VERBA_FILES = 5
        const val MAX_SLACK_FILES = 10

        val Verba = VerbaFileRules(MAX_VERBA_FILES) { it.maxBytes }

        fun slack(maxFileBytes: Long?, maxLargeFileBytes: Long?) = VerbaFileRules(MAX_SLACK_FILES) { VerbaSlackRules.sendLimit(maxFileBytes, maxLargeFileBytes) }
    }
}

data class VerbaFittedFiles(val kept: List<VerbaAttachmentDraft>, val tooBig: VerbaTooBig?, val leftOutCount: Int, val maxFiles: Int) {
    val isComplete: Boolean get() = tooBig == null && leftOutCount == 0
}

enum class VerbaParcelKind { Message, Voice, Gif }

data class VerbaParcel(
    val key: String,
    val kind: VerbaParcelKind = VerbaParcelKind.Message,
    val text: String = "",
    val mentioned: List<VerbaSlackMentionable> = emptyList(),
    val attachments: List<VerbaAttachmentDraft> = emptyList(),
    val voice: VerbaUpload? = null,
    val voiceSeconds: Double? = null,
    val voiceLabel: String = "",
    val parentId: Long? = null,
    val isAlsoToChannel: Boolean = false,
    val isNotifyingEveryone: Boolean = false,
) {
    val slackText: String get() = VerbaSlackMentions.encode(text, mentioned)

    fun voiceTextOf(transcript: String?): String = "🎤 " + transcript.orEmpty().trim().ifEmpty { voiceLabel }

    val signature: List<Any?> get() = listOf(slackText, attachments.map { it.key }, parentId, isAlsoToChannel)
}

data class VerbaAttempt(val signature: List<Any?>, val key: String)

sealed interface VerbaDelivery {
    data object Sent : VerbaDelivery
    data object AsksEveryone : VerbaDelivery
    data class Refused(val reason: String?) : VerbaDelivery
    data class DoesNotFit(val files: VerbaFittedFiles) : VerbaDelivery

    companion object {
        fun of(result: GoodsOutResult<*>): VerbaDelivery = when {
            result is GoodsOutResult.Loaded -> Sent
            result is GoodsOutResult.Invalid && result.errors.containsKey(VerbaSlackMentions.NOTIFY_EVERYONE) -> AsksEveryone
            else -> Refused((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason)
        }
    }
}

sealed interface VerbaEveryoneAsk {
    data object SendNow : VerbaEveryoneAsk
    data class SendLater(val moment: ZonedDateTime) : VerbaEveryoneAsk
}

data class VerbaDraft(
    val text: String = "",
    val mentioned: List<VerbaSlackMentionable> = emptyList(),
    val attachments: List<VerbaAttachmentDraft> = emptyList(),
    val replyTo: VerbaMessage? = null,
    val isAlsoToChannel: Boolean = false,
    val sending: VerbaParcelKind? = null,
    val isPolishing: Boolean = false,
    val progress: Float? = null,
    val problem: String? = null,
    val fitted: VerbaFittedFiles? = null,
    val unsent: List<VerbaParcel> = emptyList(),
    val attempt: VerbaAttempt? = null,
    val everyoneAsk: VerbaEveryoneAsk? = null,
    val sentCount: Int = 0,
) {
    val hasContent: Boolean get() = text.isNotBlank() || attachments.isNotEmpty()

    val isSending: Boolean get() = sending != null

    val canSchedule: Boolean get() = text.isNotBlank() && attachments.isEmpty()

    fun typed(newText: String): VerbaDraft = copy(
        text = newText,
        mentioned = VerbaSlackMentions.stillChosen(newText, mentioned),
        problem = null,
        attempt = attempt?.takeUnless { newText.isBlank() && attachments.isEmpty() },
    )

    fun mentioning(person: VerbaSlackMentionable): VerbaDraft =
        copy(text = VerbaSlackMentions.insert(text, person), mentioned = (mentioned + person).distinctBy { it.id }, problem = null)

    fun attaching(files: List<VerbaAttachmentDraft>, rules: VerbaFileRules): VerbaDraft {
        val result = rules.fit(attachments + files)
        return copy(attachments = result.kept, fitted = result.takeUnless { it.isComplete }, problem = null)
    }

    fun withoutFile(key: String): VerbaDraft = copy(attachments = attachments.filterNot { it.key == key }, fitted = null)

    fun parcel(newKey: () -> String, isNotifyingEveryone: Boolean = false): VerbaParcel {
        val parcel = VerbaParcel(
            key = "",
            text = text.trim(),
            mentioned = VerbaSlackMentions.stillChosen(text, mentioned),
            attachments = attachments,
            parentId = replyTo?.id,
            isAlsoToChannel = isAlsoToChannel && attachments.isEmpty(),
            isNotifyingEveryone = isNotifyingEveryone,
        )
        return parcel.copy(key = attempt?.takeIf { it.signature == parcel.signature }?.key ?: newKey())
    }

    fun starting(parcel: VerbaParcel): VerbaDraft = copy(
        sending = parcel.kind,
        problem = null,
        fitted = null,
        progress = null,
        everyoneAsk = null,
        attempt = if (parcel.kind == VerbaParcelKind.Message) VerbaAttempt(parcel.signature, parcel.key) else attempt,
    )

    fun keeping(parcel: VerbaParcel): VerbaDraft = copy(unsent = unsent.filterNot { it.key == parcel.key } + parcel)

    fun discarding(parcel: VerbaParcel): VerbaDraft = copy(unsent = unsent.filterNot { it.key == parcel.key }, problem = null)

    fun settled(parcel: VerbaParcel, delivery: VerbaDelivery): VerbaDraft {
        val rested = copy(sending = null, progress = null)
        return when (delivery) {
            VerbaDelivery.Sent -> rested.after(parcel).copy(sentCount = sentCount + 1)
            VerbaDelivery.AsksEveryone -> rested.copy(everyoneAsk = VerbaEveryoneAsk.SendNow)
            is VerbaDelivery.DoesNotFit -> rested.copy(attachments = delivery.files.kept, fitted = delivery.files)
            is VerbaDelivery.Refused -> rested.copy(problem = delivery.reason.orEmpty()).let { if (parcel.kind == VerbaParcelKind.Message) it else it.keeping(parcel) }
        }
    }

    fun after(parcel: VerbaParcel): VerbaDraft {
        val replyLeft = replyTo?.takeUnless { it.id == parcel.parentId }
        if (parcel.kind != VerbaParcelKind.Message) {
            return discarding(parcel).copy(replyTo = replyLeft, isAlsoToChannel = isAlsoToChannel && text.isNotBlank())
        }
        val textLeft = text.trimStart().let { if (it.startsWith(parcel.text)) it.removePrefix(parcel.text).trimStart() else text }
        val sentFiles = parcel.attachments.map { it.key }.toSet()
        return copy(
            text = textLeft,
            mentioned = VerbaSlackMentions.stillChosen(textLeft, mentioned),
            attachments = attachments.filterNot { it.key in sentFiles },
            replyTo = replyLeft,
            isAlsoToChannel = false,
            attempt = null,
        )
    }
}
