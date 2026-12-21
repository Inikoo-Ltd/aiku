package io.aiku.droid.ui.verba

import androidx.compose.runtime.Composable
import androidx.compose.runtime.key
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.compose.runtime.getValue
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.data.live.LiveChannels
import io.aiku.droid.ui.live.LiveEffect
import io.aiku.droid.ui.live.LiveEventEffect
import io.aiku.droid.ui.live.LiveReconnectEffect
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.longOrNull

object VerbaLive {
    private const val KIND_CHANGED = "changed"

    fun payloadOf(data: String): JsonObject? = runCatching { VerbaJson.json.parseToJsonElement(data) as? JsonObject }.getOrNull()

    fun isAboutSlackChannel(data: String, channelId: Long): Boolean =
        (payloadOf(data)?.get("channel_id") as? JsonPrimitive)?.longOrNull?.let { it == channelId } ?: true

    fun movesUnreadCounts(data: String): Boolean = (payloadOf(data)?.get("kind") as? JsonPrimitive)?.contentOrNull != KIND_CHANGED

    fun channelsOf(myId: Long, vararg names: String?): List<String> =
        (listOf(LiveChannelNames.slackDirects(myId)) + names.filterNotNull().map(LiveChannelNames::private)).distinct()
}

@Composable
fun VerbaHubLiveEffects(hub: VerbaHubController, userId: Long, live: LiveChannels) {
    val state by hub.state.collectAsStateWithLifecycle()
    val personal = LiveChannelNames.personal(userId)
    LiveEffect(channel = personal, events = LIVE_VERBA_LIST_EVENTS, live = live) { hub.refresh() }
    LiveEffect(channel = personal, events = LIVE_VERBA_COUNT_EVENTS, live = live) { hub.refreshCounts() }
    LiveEventEffect(channel = personal, event = LIVE_STAFF_READ, live = live) { event ->
        val payload = VerbaLive.payloadOf(event.data) ?: return@LiveEventEffect
        hub.onConversationRead(
            conversationUlid = (payload["conversation_ulid"] as? JsonPrimitive)?.contentOrNull.orEmpty(),
            userId = (payload["user_id"] as? JsonPrimitive)?.longOrNull ?: 0L,
            lastReadAt = (payload["last_read_at"] as? JsonPrimitive)?.contentOrNull,
        )
    }
    LiveEffect(
        channel = LiveChannelNames.slackDirects(userId),
        events = LIVE_VERBA_SLACK_EVENTS,
        live = live,
        isWanted = { VerbaLive.movesUnreadCounts(it.data) },
    ) { hub.refresh() }
    (listOfNotNull(state.desks.liveChannel) + state.desks.liveTeamChannels).distinct().forEach { name ->
        key(name) {
            LiveEffect(
                channel = LiveChannelNames.private(name),
                events = LIVE_VERBA_SLACK_EVENTS,
                live = live,
                isWanted = { VerbaLive.movesUnreadCounts(it.data) },
            ) { hub.refreshDesks() }
        }
    }
    LiveReconnectEffect(live = live) { hub.refresh() }
}

@Composable
fun VerbaWatchEffect(chatKey: String, isKeptUnread: () -> Boolean, onStart: () -> Unit, onStop: () -> Unit) {
    val hub = LocalVerbaHub.current
    LifecycleStartEffect(chatKey, hub) {
        hub.openChat(chatKey, isReading = !isKeptUnread())
        onStart()
        onStopOrDispose {
            onStop()
            hub.closeChat(chatKey)
        }
    }
}
