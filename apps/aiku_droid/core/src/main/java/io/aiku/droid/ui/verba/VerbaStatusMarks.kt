package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaPresenceStatus
import java.time.Instant
import java.time.LocalDate
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter

sealed interface VerbaNameMark {
    val emoji: String

    data class Quiet(val until: Instant) : VerbaNameMark {
        override val emoji: String get() = "🧘"
    }

    data class Leave(val until: String) : VerbaNameMark {
        override val emoji: String get() = "🌴"
    }

    data class Status(override val emoji: String, val text: String?, val until: Instant?) : VerbaNameMark
}

object VerbaNameMarks {
    const val FALLBACK_EMOJI = "💬"
    private const val DATE_LENGTH = 10

    fun of(quietUntil: String?, leaveUntil: String?, status: VerbaPresenceStatus?, now: ZonedDateTime): List<VerbaNameMark> {
        val leave = leaveEnd(leaveUntil, now)?.let(VerbaNameMark::Leave)
        val quiet = VerbaPresenceOf.quietEnd(quietUntil, now.toEpochSecond())?.takeIf { leave == null }?.let(VerbaNameMark::Quiet)
        return listOfNotNull(quiet, leave ?: statusMark(status, now.toInstant()))
    }

    fun of(person: VerbaCoworker?, now: ZonedDateTime): List<VerbaNameMark> = person?.let { of(it.quietUntil, it.leaveUntil, it.status, now) }.orEmpty()

    fun statusMark(status: VerbaPresenceStatus?, now: Instant): VerbaNameMark.Status? {
        val emoji = status?.emoji?.takeIf { it.isNotBlank() }
        val text = status?.text?.takeIf { it.isNotBlank() }
        if (status == null || (emoji == null && text == null) || hasEnded(status.until, now)) {
            return null
        }
        return VerbaNameMark.Status(emoji ?: FALLBACK_EMOJI, text, VerbaTime.instantOf(status.until))
    }

    fun hasEnded(until: String?, now: Instant): Boolean = VerbaTime.instantOf(until)?.isAfter(now) == false

    fun leaveEnd(leaveUntil: String?, now: ZonedDateTime): String? {
        leaveUntil ?: return null
        if (leaveUntil.length == DATE_LENGTH) {
            return dayOf(leaveUntil)?.takeUnless { it.isBefore(now.toLocalDate()) }?.format(DateTimeFormatter.ofPattern("EEE d MMM"))
        }
        val end = VerbaTime.instantOf(leaveUntil)?.takeUnless { it.isBefore(now.toInstant()) }?.atZone(now.zone) ?: return null
        return end.format(DateTimeFormatter.ofPattern(if (end.second == 0) "HH:mm" else "EEE d MMM"))
    }

    fun withPresence(people: List<VerbaCoworker>, fresh: List<VerbaCoworker>): List<VerbaCoworker> {
        val byId = fresh.associateBy { it.id }
        return people.map { person ->
            byId[person.id]?.let {
                person.copy(
                    lastActiveAt = it.lastActiveAt,
                    isSlackActive = it.isSlackActive,
                    status = it.status,
                    quietUntil = it.quietUntil,
                    leaveUntil = it.leaveUntil,
                    isOnCall = it.isOnCall,
                )
            } ?: person
        }
    }

    private fun dayOf(date: String): LocalDate? = runCatching { LocalDate.parse(date) }.getOrNull()
}

@Composable
fun VerbaHubState.rememberNow(): ZonedDateTime = remember(minute) { ZonedDateTime.now() }

@Composable
fun VerbaHubState.nameMarksOf(userId: Long?): List<VerbaNameMark> {
    val now = rememberNow()
    return remember(userId, coworkers, myPresence, now) {
        VerbaNameMarks.of(userId?.let { if (it == myId) myPresence?.row else coworker(it) }, now)
    }
}

@Composable
fun VerbaNameMark.label(now: ZonedDateTime): String = when (this) {
    is VerbaNameMark.Quiet -> VerbaMeRules.momentOf(until, now)?.let { stringResource(R.string.verba_dnd_person_until, it) } ?: stringResource(R.string.verba_dnd)
    is VerbaNameMark.Leave -> stringResource(R.string.verba_on_leave_until, until)
    is VerbaNameMark.Status -> listOfNotNull(
        text,
        until?.let { end -> VerbaMeRules.momentOf(end, now)?.let { stringResource(R.string.verba_me_status_until, it) } },
    ).joinToString(" · ").ifEmpty { emoji }
}

@Composable
fun VerbaNameMark.line(now: ZonedDateTime): String = label(now).let { label -> if (label == emoji || this is VerbaNameMark.Quiet) label else "$emoji $label" }

@Composable
fun nameMarksLine(marks: List<VerbaNameMark>, now: ZonedDateTime): String = marks.lastOrNull()?.label(now).orEmpty()

@Composable
fun VerbaStatusMarks(marks: List<VerbaNameMark>, modifier: Modifier = Modifier, fontSize: TextUnit = 12.sp) {
    if (marks.isEmpty()) {
        return
    }
    val now = remember(marks) { ZonedDateTime.now() }
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(3.dp), modifier = modifier) {
        marks.forEach { mark ->
            val label = mark.label(now)
            Box(modifier = Modifier.clearAndSetSemantics { contentDescription = label }) {
                VerbaEmojiGlyph(emoji = mark.emoji, fontSize = fontSize)
            }
        }
    }
}
