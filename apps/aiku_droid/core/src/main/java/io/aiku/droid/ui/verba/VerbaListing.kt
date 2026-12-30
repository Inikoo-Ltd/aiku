package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.push.PushData
import io.aiku.droid.push.VerbaPushMessage
import java.time.Instant

enum class VerbaPresence { Active, Quiet, Offline }

object VerbaPresenceOf {
    const val ACTIVE_WINDOW_SECONDS = 15 * 60L

    fun quietEnd(quietUntil: String?, nowEpochSeconds: Long): Instant? =
        VerbaTime.instantOf(quietUntil)?.takeIf { it.isAfter(Instant.ofEpochSecond(nowEpochSeconds)) }

    fun of(quietUntil: String?, lastActiveAt: Long?, isSlackActive: Boolean, nowEpochSeconds: Long): VerbaPresence = when {
        quietEnd(quietUntil, nowEpochSeconds) != null -> VerbaPresence.Quiet
        isSlackActive || (lastActiveAt != null && nowEpochSeconds - lastActiveAt < ACTIVE_WINDOW_SECONDS) -> VerbaPresence.Active
        else -> VerbaPresence.Offline
    }
}

fun VerbaCoworker.presence(nowEpochSeconds: Long): VerbaPresence = VerbaPresenceOf.of(quietUntil, lastActiveAt, isSlackActive, nowEpochSeconds)

fun VerbaProfileCard.presence(nowEpochSeconds: Long): VerbaPresence = VerbaPresenceOf.of(quietUntil, lastActiveAt, isSlackActive, nowEpochSeconds)

object VerbaListing {
    fun partnerOf(conversation: VerbaConversation, myId: Long): Long? =
        if (conversation.isDirect && !conversation.isOps) conversation.participants.firstOrNull { it.id != myId }?.id else null

    fun isInVerbs(conversation: VerbaConversation): Boolean =
        !conversation.isOps && !conversation.isAlertsFeed && conversation.team == null && (conversation.isDirect || conversation.isUnnamedGroup)

    fun isInDesks(conversation: VerbaConversation): Boolean =
        !conversation.isOps && !conversation.isAlertsFeed && !isInVerbs(conversation) && conversation.team?.isArchived != true

    fun isSeparateDirect(channel: VerbaSlackChannel, peopleWithChat: Set<Long>, starred: Set<String>): Boolean = when {
        channel.isNotes || channel.otherUserId in peopleWithChat -> false
        channel.isHidden -> channel.isUnread
        else -> !channel.isClosed || channel.starKey in starred || channel.isUnread
    }

    fun isListedDesk(channel: VerbaSlackChannel, starred: Set<String>, categorised: Set<String>): Boolean =
        channel.isInList || (channel.isUnread && !channel.isQuiet(starred)) || channel.starKey in starred || channel.starKey in categorised

    fun categorisedDesks(categories: List<VerbaChatCategory>): Set<String> =
        VerbaChatCategoryRules.inSection(categories, VerbaSections.DESKS).flatMap { it.items }.toSet()

    fun matches(conversation: VerbaConversation, query: String, hub: VerbaHubState): Boolean =
        conversation.name?.contains(query.trim(), ignoreCase = true)
            ?: conversation.participants.any { it.id != hub.myId && hub.isCalled(it.id, it.name, query) }

    fun peopleFound(hub: VerbaHubState, query: String, shownChats: List<VerbaConversation>, shownDirects: List<VerbaSlackChannel> = emptyList()): List<VerbaCoworker> {
        val shown = (shownChats.map { partnerOf(it, hub.myId) } + shownDirects.map { it.otherUserId }).toSet()
        return hub.coworkers.filter { it.id !in shown && hub.isCalled(it.id, it.name, query) }
    }
}

object VerbaReading {
    fun keysReadWith(hub: VerbaHubState, key: String): Set<String> {
        val conversation = hub.conversations.firstOrNull { it.starKey == key }
        return setOfNotNull(key, conversation?.let(hub::slackDirectOf)?.starKey)
    }

    fun read(hub: VerbaHubState, keys: Set<String>): VerbaHubState {
        if (keys.isEmpty()) {
            return hub
        }
        val readChannel = { channel: VerbaSlackChannel -> if (channel.starKey in keys) channel.asRead() else channel }
        return hub.copy(
            conversations = hub.conversations.map { if (it.starKey in keys) it.asRead() else it },
            desks = hub.desks.copy(
                channels = hub.desks.channels.map(readChannel),
                privateChannels = hub.desks.privateChannels.map(readChannel),
                directChannels = hub.desks.directChannels.map(readChannel),
            ),
        )
    }

    fun readWhole(hub: VerbaHubState, key: String?): VerbaHubState = key?.let { read(hub, keysReadWith(hub, it)) } ?: hub

    fun onOwnReadElsewhere(hub: VerbaHubState, conversationUlid: String, lastReadAt: String?, keptUnread: Set<String>): VerbaOwnRead {
        val conversation = hub.conversations.firstOrNull { it.ulid == conversationUlid } ?: return VerbaOwnRead.Unknown
        if (conversation.starKey in keptUnread) {
            return VerbaOwnRead.KeptUnread
        }
        val readAt = VerbaTime.instantOf(lastReadAt) ?: return VerbaOwnRead.Unknown
        val newestAt = VerbaTime.instantOf(conversation.lastMessageAt)
        return if (newestAt == null || !newestAt.isAfter(readAt)) VerbaOwnRead.Cleared(read(hub, setOf(conversation.starKey))) else VerbaOwnRead.Unknown
    }

    fun newestHalfOf(conversation: VerbaConversation, slack: VerbaSlackChannel?): VerbaSlackChannel? {
        val slackAt = VerbaTime.instantOf(slack?.lastMessageAt) ?: return null
        val verbaAt = VerbaTime.instantOf(conversation.lastMessageAt) ?: return slack
        return slack.takeUnless { slackAt.isBefore(verbaAt) }
    }
}

sealed interface VerbaOwnRead {
    data class Cleared(val hub: VerbaHubState) : VerbaOwnRead

    data object KeptUnread : VerbaOwnRead

    data object Unknown : VerbaOwnRead
}

class VerbaFront(
    private val dismissReadNotifications: (shownBefore: Long, isRead: (tag: String) -> Boolean) -> Unit = { _, _ -> },
    private val dismissThreadNotifications: (threadKey: String) -> Unit = {},
    private val keptMutedDesks: () -> Set<Long> = { emptySet() },
    private val keepMutedDesks: (Set<Long>) -> Unit = {},
    private val dismissNotification: (tag: String) -> Unit = {},
) {

    val mutedDesks: Set<Long> get() = keptMutedDesks()

    fun muteDesks(channelIds: Set<Long>) {
        val kept = keptMutedDesks()
        if (channelIds == kept) {
            return
        }
        keepMutedDesks(channelIds)
        dismiss(VerbaPushTags.of((channelIds - kept).map(VerbaChatKeys::slack)))
    }

    @Volatile
    private var openKey: String? = null

    @Volatile
    private var callPushes: ((VerbaPushMessage) -> Unit)? = null

    val openChat: String? get() = openKey

    @Volatile
    var openThread: String? = null
        private set

    fun openThread(channelId: Long, threadTs: String) {
        val threadKey = VerbaChatKeys.slackThread(channelId, threadTs)
        openThread = threadKey
        dismiss(VerbaPushTags.of(listOf(VerbaChatKeys.slack(channelId))))
        dismissThreadNotifications(threadKey)
    }

    fun closeThread(channelId: Long, threadTs: String) {
        if (openThread == VerbaChatKeys.slackThread(channelId, threadTs)) {
            openThread = null
        }
    }

    fun dismissRead(hub: VerbaHubState, shownBefore: Long) = dismissReadNotifications(shownBefore) { VerbaPushTags.isRead(it, hub) }

    fun takeCallPushes(onPush: (VerbaPushMessage) -> Unit) {
        callPushes = onPush
    }

    fun leaveCallPushes() {
        callPushes = null
    }

    fun takes(message: VerbaPushMessage): Boolean {
        val take = callPushes?.takeIf { message.isCall && message.kind in IN_APP_KINDS } ?: return false
        take(message)
        return true
    }

    fun open(key: String, tags: Collection<String>) {
        openKey = key
        dismiss(tags)
    }

    fun dismiss(tags: Collection<String>) = tags.forEach(dismissNotification)

    fun close(key: String) {
        if (openKey == key) {
            openKey = null
        }
    }

    private companion object {
        val IN_APP_KINDS = setOf(PushData.CALL_RING, PushData.MEETING_STARTED)
    }
}

object VerbaPushTags {
    fun isRead(tag: String, hub: VerbaHubState): Boolean {
        val slackId = listOf(SLACK_DIRECT, SLACK_MENTION).firstOrNull(tag::startsWith)?.let { tag.removePrefix(it).toLongOrNull() }
        if (slackId != null) {
            val desks = hub.desks
            return (desks.channels + desks.privateChannels + desks.directChannels).firstOrNull { it.id == slackId }?.isUnread == false
        }
        val ulid = tag.takeIf { it.startsWith(CONVERSATION) }?.removePrefix(CONVERSATION) ?: return false
        val conversation = hub.conversations.firstOrNull { it.ulid == ulid } ?: return false
        return !conversation.isUnread && hub.slackDirectOf(conversation)?.isUnread != true
    }

    private const val CONVERSATION = "staff-"
    private const val SLACK_DIRECT = "slack-direct-"
    private const val SLACK_MENTION = "slack-mention-"

    fun of(keys: Collection<String>): List<String> = keys.flatMap { key ->
        when {
            key.startsWith(VerbaChatKeys.VERBA) -> listOf(CONVERSATION + key.removePrefix(VerbaChatKeys.VERBA))
            key.startsWith(VerbaChatKeys.SLACK) -> key.removePrefix(VerbaChatKeys.SLACK).let { listOf(SLACK_DIRECT + it, SLACK_MENTION + it) }
            else -> emptyList()
        }
    }
}

object VerbaChatKeys {
    const val VERBA = "dm-"
    const val SLACK = "slack-"

    fun conversation(ulid: String): String = VERBA + ulid

    fun slack(channelId: Long): String = SLACK + channelId

    fun slackThread(channelId: Long, threadTs: String): String = "$SLACK$channelId:$threadTs"
}
