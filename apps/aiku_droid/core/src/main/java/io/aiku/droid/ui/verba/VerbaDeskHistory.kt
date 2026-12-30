package io.aiku.droid.ui.verba

import androidx.annotation.StringRes
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaMemberEvent
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.serialization.Serializable
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

@Serializable
data class VerbaDeskHistoryRoute(val conversationUlid: String, val title: String)

object VerbaMemberEvents {
    const val OPENED = "opened"

    @StringRes
    fun lineOf(kind: String): Int? = when (kind) {
        "created" -> R.string.verba_event_created
        "invited" -> R.string.verba_event_invited
        "joined" -> R.string.verba_event_joined
        "left" -> R.string.verba_event_left
        "removed" -> R.string.verba_event_removed
        "kicked" -> R.string.verba_event_kicked
        OPENED -> R.string.verba_event_opened
        "made_private" -> R.string.verba_event_made_private
        "members_invite" -> R.string.verba_event_members_invite
        "creator_invites" -> R.string.verba_event_creator_invites
        "photo_changed" -> R.string.verba_event_photo_changed
        "photo_removed" -> R.string.verba_event_photo_removed
        else -> null
    }

    fun namesSubject(kind: String): Boolean = kind == "invited" || kind == "removed" || kind == "kicked"

    fun nameOf(userId: Long?, name: String?, hub: VerbaHubState): String? {
        val known = userId?.let { hub.coworker(it)?.name } ?: name
        return known?.takeIf { it.isNotBlank() }?.let { hub.nameOf(userId, it) }
    }

    fun newestFirst(events: List<VerbaMemberEvent>): List<VerbaMemberEvent> = known(events).asReversed()

    fun afterMessages(events: List<VerbaMemberEvent>, messages: List<VerbaMessage>, hasOlder: Boolean): Map<Long?, List<VerbaMemberEvent>> {
        val shownFrom = if (hasOlder) messages.firstNotNullOfOrNull { VerbaTime.instantOf(it.createdAt) } else null
        val sentAt = messages.map { VerbaTime.instantOf(it.createdAt) ?: Instant.MIN }
        var next = 0
        return known(events)
            .mapNotNull { event -> VerbaTime.instantOf(event.at)?.let { it to event } }
            .filter { (at, _) -> shownFrom == null || at >= shownFrom }
            .groupBy(
                keySelector = { (at, _) ->
                    while (next < messages.size && sentAt[next] <= at) {
                        next += 1
                    }
                    messages.getOrNull(next - 1)?.id
                },
                valueTransform = { (_, event) -> event },
            )
    }

    private fun known(events: List<VerbaMemberEvent>): List<VerbaMemberEvent> =
        events.filter { lineOf(it.kind) != null }.sortedBy { VerbaTime.instantOf(it.at) ?: Instant.MIN }
}

@Composable
private fun memberEventText(event: VerbaMemberEvent, hub: VerbaHubState): String? {
    val line = VerbaMemberEvents.lineOf(event.kind) ?: return null
    val someone = stringResource(R.string.verba_event_someone)
    val who = VerbaMemberEvents.nameOf(event.userId, event.name, hub) ?: someone
    if (!VerbaMemberEvents.namesSubject(event.kind)) {
        return stringResource(line, who)
    }
    return stringResource(line, who, VerbaMemberEvents.nameOf(event.subjectId, event.subjectName, hub) ?: someone)
}

@Composable
fun VerbaMemberLines(events: List<VerbaMemberEvent>?, hub: VerbaHubState) {
    if (events.isNullOrEmpty()) {
        return
    }
    Column(modifier = Modifier.fillMaxWidth().padding(vertical = 6.dp)) {
        events.forEach { event ->
            memberEventText(event, hub)?.let { line ->
                Text(
                    text = line,
                    fontSize = 12.sp,
                    color = LocalAikuColors.current.textSecondary,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth().padding(horizontal = 24.dp, vertical = 4.dp),
                )
            }
        }
    }
}

@Composable
fun VerbaDeskHistoryScreen(route: VerbaDeskHistoryRoute) {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val conversation = hub.conversations.firstOrNull { it.ulid == route.conversationUlid }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_desk_history), kicker = route.title) },
        activeTab = MainTab.Verba,
        spacing = 14.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = hub.isRefreshingByHand && conversation != null, onRefresh = hubController::refreshByHand),
    ) {
        if (conversation == null && hub.isLoading) {
            SkeletonListCard()
        } else {
            conversation?.let {
                Text(
                    text = stringResource(if (it.isOpen) R.string.verba_desk_history_open else R.string.verba_desk_history_private),
                    fontSize = 14.sp,
                    color = colors.textSecondary,
                )
            }
            val events = remember(conversation?.memberEvents) { VerbaMemberEvents.newestFirst(conversation?.memberEvents.orEmpty()) }
            if (events.isEmpty()) {
                Text(
                    text = stringResource(R.string.verba_desk_history_empty),
                    fontSize = 14.sp,
                    color = colors.textSecondary,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth().padding(vertical = 32.dp),
                )
            } else {
                VerbaHistoryList(events = events, hub = hub)
            }
        }
    }
}

@Composable
private fun VerbaHistoryList(events: List<VerbaMemberEvent>, hub: VerbaHubState) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    val locale = LocalConfiguration.current.locales[0]
    val moment = remember(locale) { DateTimeFormatter.ofLocalizedDateTime(FormatStyle.MEDIUM, FormatStyle.SHORT).withLocale(locale).withZone(ZoneId.systemDefault()) }
    Column(modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape)) {
        events.forEachIndexed { index, event ->
            if (index > 0) {
                RowDivider()
            }
            val isOpening = event.kind == VerbaMemberEvents.OPENED
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp).padding(horizontal = 14.dp, vertical = 10.dp),
            ) {
                VerbaAvatar(name = VerbaMemberEvents.nameOf(event.userId, event.name, hub) ?: stringResource(R.string.verba_event_someone), url = event.userId?.let(hub::avatarOf), size = 32.dp)
                Column(verticalArrangement = Arrangement.spacedBy(2.dp), modifier = Modifier.weight(1f)) {
                    Text(
                        text = memberEventText(event, hub).orEmpty(),
                        fontSize = 14.sp,
                        fontWeight = if (isOpening) FontWeight.SemiBold else FontWeight.Normal,
                        color = if (isOpening) colors.warnInk else colors.text,
                    )
                    VerbaTime.instantOf(event.at)?.let { Text(text = moment.format(it), fontSize = 12.sp, color = colors.textSecondary) }
                }
            }
        }
    }
}
