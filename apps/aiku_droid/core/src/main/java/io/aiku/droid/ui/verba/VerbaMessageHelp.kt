package io.aiku.droid.ui.verba

import java.time.temporal.TemporalAdjusters
import java.time.DayOfWeek
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaScheduleTarget
import io.aiku.droid.data.api.VerbaScheduledMessage
import java.net.URI
import java.time.Instant
import java.time.LocalDate
import java.time.LocalTime
import java.time.ZoneId
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter
import java.time.temporal.ChronoUnit

data class VerbaReceipt(val participant: VerbaParticipant, val at: Instant)

data class VerbaReceipts(val read: List<VerbaReceipt>, val deliveredOnly: List<VerbaReceipt>) {
    val isEmpty: Boolean get() = read.isEmpty() && deliveredOnly.isEmpty()

    companion object {
        fun of(message: VerbaMessage, conversation: VerbaConversation?, myId: Long): VerbaReceipts {
            val sentAt = VerbaTime.instantOf(message.createdAt)
            if (message.userId != myId || sentAt == null || conversation == null) {
                return VerbaReceipts(emptyList(), emptyList())
            }
            val others = conversation.participants.filter { it.id != myId }
            val read = others.mapNotNull { participant -> reachedAt(participant.lastReadAt, sentAt)?.let { VerbaReceipt(participant, it) } }
            val readIds = read.map { it.participant.id }.toSet()
            val delivered = others.filterNot { it.id in readIds }.mapNotNull { participant -> reachedAt(participant.lastDeliveredAt, sentAt)?.let { VerbaReceipt(participant, it) } }
            return VerbaReceipts(read.sortedBy { it.at }, delivered.sortedBy { it.at })
        }

        private fun reachedAt(moment: String?, sentAt: Instant): Instant? = VerbaTime.instantOf(moment)?.takeUnless { it.isBefore(sentAt) }
    }
}

object VerbaEditedVersions {
    fun track(current: List<VerbaMessage>, incoming: List<VerbaMessage>, versions: Map<Long, List<String>>): Map<Long, List<String>> {
        val known = current.associateBy { it.id }
        return incoming.fold(versions) { kept, message ->
            val before = known[message.id]?.body
            if (message.isEdited && !before.isNullOrBlank() && before != message.body) kept + (message.id to listOf(before) + kept[message.id].orEmpty()) else kept
        }
    }
}

enum class VerbaTextLimit(val max: Int, private val shownFrom: Int) {
    Verba(max = 5_000, shownFrom = 4_000),
    Slack(max = 40_000, shownFrom = 36_000);

    fun isTooLong(text: String): Boolean = countOf(text) > max

    fun isShownFor(text: String): Boolean = countOf(text) >= shownFrom

    companion object {
        fun of(target: VerbaScheduleTarget): VerbaTextLimit = if (target.kind == VerbaRecordSource.SLACK) Slack else Verba

        fun countOf(text: String): Int = text.trim().let { it.codePointCount(0, it.length) }
    }
}

object VerbaQuickReplies {
    enum class Kind { Thanks, Question }

    private val acknowledgements = setOf("👍", "🙏", "👌", "ok", "okay")

    fun kindFor(message: VerbaMessage?): Kind? {
        val body = message?.body?.trim()?.lowercase().orEmpty()
        return when {
            body.isEmpty() -> null
            "thank" in body || "cheers" in body -> Kind.Thanks
            body.endsWith("?") -> Kind.Question
            else -> null
        }
    }

    fun lastFromOthers(messages: List<VerbaMessage>, myId: Long): VerbaMessage? {
        val talk = messages.filterNot { it.isCallEntry || it.isAlertNote }
        val other = talk.lastOrNull { it.userId != myId } ?: return null
        val mineAfter = talk.filter { it.id > other.id && it.userId == myId }
        return other.takeIf { mineAfter.all { isAcknowledgement(it.body.orEmpty()) } }
    }

    fun added(draft: String, reply: String): String = if (draft.isBlank()) reply else draft.trimEnd() + " " + reply

    fun isAcknowledgement(body: String): Boolean = body.trim().lowercase() in acknowledgements
}

object VerbaMentions {
    const val MAX_SUGGESTIONS = 5

    fun queryOf(draft: String): String? {
        val token = draft.split(' ', '\n').lastOrNull().orEmpty()
        return if (token.startsWith("@")) token.drop(1).lowercase() else null
    }

    fun handleOf(participant: VerbaParticipant): String =
        participant.handle?.takeIf { it.isNotBlank() } ?: participant.name.substringBefore(' ')

    fun matches(participants: List<VerbaParticipant>, myId: Long, query: String, nameOf: (VerbaParticipant) -> String = { it.name }): List<VerbaParticipant> =
        participants
            .filter { it.id != myId }
            .filter { person -> query.isEmpty() || listOf(handleOf(person), person.name, nameOf(person)).any { it.lowercase().startsWith(query) } }
            .take(MAX_SUGGESTIONS)

    fun insert(draft: String, participant: VerbaParticipant): String {
        val at = draft.lastIndexOf('@')
        return if (at < 0) draft else draft.substring(0, at) + "@${handleOf(participant)} "
    }
}

object VerbaRecordLinks {
    const val CARDS_PER_MESSAGE = 3
    const val URLS_PER_REQUEST = 20
    const val IDS_PER_REQUEST = 200

    private val urlPattern = Regex("""https?://[^\s<>"'`|]+""", RegexOption.IGNORE_CASE)
    private val trailing = Regex("""[.,;:!?)\]}>*_~]+$""")
    private val referencePattern = Regex("""(^|[^\p{L}\p{N}_/-])((HELP|INI|CUS|PRE|MER|TASK)-\d{1,7})(?![\p{L}\p{N}_]|-[\p{L}\p{N}])""")

    fun webBaseOf(apiUrl: String): String? = runCatching {
        val uri = URI(apiUrl)
        val port = if (uri.port > 0) ":${uri.port}" else ""
        uri.host?.let { "${uri.scheme}://$it$port" }
    }.getOrNull()

    fun urlsIn(text: String?, webBase: String?): List<String> {
        if (text.isNullOrBlank() || webBase == null) {
            return emptyList()
        }
        val host = runCatching { URI(webBase).host?.lowercase() }.getOrNull() ?: return emptyList()
        val links = urlPattern.findAll(text).map { it.value.replace(trailing, "") }.filter { link ->
            runCatching { URI(link) }.getOrNull()?.let { it.host?.lowercase() == host && (it.path?.length ?: 0) > 1 } == true
        }
        val references = referencePattern.findAll(text).map { match ->
            val reference = match.groupValues[2]
            val section = if (match.groupValues[3] == "TASK") "tasks" else "tickets"
            "$webBase/$section/$reference"
        }
        return (links + references).distinct().toList()
    }
}

object VerbaSchedule {
    private const val MORNING_HOUR = 9
    private const val WEEK_DAYS = 7L
    private val wire = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm")
    private val clock = DateTimeFormatter.ofPattern("HH:mm")

    fun inAnHour(now: ZonedDateTime): ZonedDateTime = now.plusHours(1).truncatedTo(ChronoUnit.MINUTES)

    fun tomorrowMorning(now: ZonedDateTime): ZonedDateTime = now.toLocalDate().plusDays(1).atTime(LocalTime.of(MORNING_HOUR, 0)).atZone(now.zone)

    fun nextMondayMorning(now: ZonedDateTime): ZonedDateTime = now.toLocalDate().with(TemporalAdjusters.next(DayOfWeek.MONDAY)).atTime(LocalTime.of(MORNING_HOUR, 0)).atZone(now.zone)

    fun dayOf(moment: ZonedDateTime): String = moment.format(DateTimeFormatter.ofPattern("d MMM"))

    fun zoneOrNull(name: String?): ZoneId? = name?.takeIf { it.isNotBlank() }?.let { runCatching { ZoneId.of(it) }.getOrNull() }

    fun wireOf(moment: ZonedDateTime, accountZone: ZoneId): String = moment.withZoneSameInstant(accountZone).format(wire)

    fun momentOf(iso: String, zone: ZoneId): ZonedDateTime? = VerbaTime.instantOf(iso)?.atZone(zone)

    fun sendAtOf(item: VerbaScheduledMessage, accountZone: ZoneId): String =
        item.sendAtLocal.ifBlank { momentOf(item.sendAt, accountZone)?.let { wireOf(it, accountZone) }.orEmpty() }

    fun clockOf(moment: ZonedDateTime): String = moment.format(clock)

    fun label(moment: ZonedDateTime, today: LocalDate, todayWord: String): String {
        val days = ChronoUnit.DAYS.between(today, moment.toLocalDate())
        return when {
            days == 0L -> "$todayWord ${clockOf(moment)}"
            days in 1 until WEEK_DAYS -> moment.format(DateTimeFormatter.ofPattern("EEE HH:mm"))
            else -> moment.format(DateTimeFormatter.ofPattern("d MMM HH:mm"))
        }
    }
}
