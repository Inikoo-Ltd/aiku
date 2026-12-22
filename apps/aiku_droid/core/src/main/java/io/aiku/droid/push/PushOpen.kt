package io.aiku.droid.push

import io.aiku.droid.data.api.MyWorkKind
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.WorkRecord
import io.aiku.droid.ui.inbox.RecordOpening
import io.aiku.droid.ui.inbox.openingIn
import io.aiku.droid.ui.navigation.VerbaCallRoute
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.verba.VerbaChatKeys
import io.aiku.droid.ui.verba.VerbaDeskMutes

data class PushOpen(val notificationId: String, val record: WorkRecord?, val verba: VerbaPushOpen? = null)

sealed interface VerbaPushOpen {
    val route: Any

    data class Chat(val conversationUlid: String, val title: String, val messageId: Long?) : VerbaPushOpen {
        override val route: Any get() = VerbaChatRoute(ulid = conversationUlid, title = title, messageId = messageId)
    }

    data class SlackChat(val channelId: Long, val title: String) : VerbaPushOpen {
        override val route: Any get() = VerbaSlackChatRoute(channelId = channelId, title = title)
    }

    data class Call(
        val callId: Long,
        val callUlid: String,
        val conversationUlid: String,
        val title: String,
        val isVideo: Boolean,
        val isIncoming: Boolean = true,
        val isAnswering: Boolean = false,
        val isMeeting: Boolean = false,
    ) : VerbaPushOpen {
        override val route: Any
            get() = VerbaCallRoute(
                callId = callId,
                conversationUlid = conversationUlid,
                title = title,
                isVideo = isVideo,
                isIncoming = isIncoming,
                callUlid = callUlid,
                isAnswering = isAnswering,
                isMeeting = isMeeting,
            )
    }

    data object CallList : VerbaPushOpen {
        override val route: Any get() = VerbaRoute(VerbaSections.CALLS)
    }
}

sealed interface PushDestination {
    data class Record(val opening: RecordOpening) : PushDestination
    data object Inbox : PushDestination
    data class Verba(val route: Any) : PushDestination
}

fun PushOpen.destination(warehouseIds: Collection<Long>): PushDestination =
    verba?.let { PushDestination.Verba(it.route) }
        ?: record?.openingIn(warehouseIds)?.let { PushDestination.Record(it) }
        ?: PushDestination.Inbox

object PushData {
    const val NOTIFICATION_ID = "notification_id"
    const val KIND = "kind"
    const val EVENT = "event"
    const val RECORD_TYPE = "record_type"
    const val RECORD_ID = "record_id"
    const val REFERENCE = "reference"
    const val WAREHOUSE_ID = "warehouse_id"
    const val STATE = "state"
    const val TYPE_GROUP = "type_group"
    const val TYPE = "type"
    const val TITLE = "title"
    const val BODY = "body"
    const val TAG = "tag"
    const val CONVERSATION = "conversation"
    const val MESSAGE_ID = "message_id"
    const val SLACK_CHANNEL = "slack_channel"
    const val IN_THREAD = "in_thread"
    const val THREAD_TS = "thread_ts"
    const val CALL = "call"
    const val CALL_ID = "call_id"
    const val IS_VIDEO = "is_video"
    const val IS_MEETING = "is_meeting"
    const val CALLER_ID = "caller_id"
    const val VERBA_ACTION = "verba_action"

    const val TYPE_VERBA = "verba"
    const val TYPE_VERBA_CALL = "verba_call"
    const val CALL_RING = "call"
    const val CALL_MISSED = "missed_call"
    const val CALL_OVER = "call_over"
    const val MEETING_STARTED = "meeting_started"
    const val ACTION_ANSWER = "answer"
    const val ACTION_RING = "ring"
    const val ACTION_JOIN = "join"
    const val ACTION_RETURN = "return"
    const val ACTION_OPEN = "open"

    val keys = listOf(
        NOTIFICATION_ID, KIND, EVENT, RECORD_TYPE, RECORD_ID, REFERENCE, WAREHOUSE_ID, STATE, TYPE_GROUP,
        TYPE, TITLE, CONVERSATION, MESSAGE_ID, SLACK_CHANNEL, CALL, CALL_ID, IS_VIDEO, IS_MEETING, VERBA_ACTION,
    )

    fun openOf(data: Map<String, String?>): PushOpen? {
        verbaOf(data)?.let { return PushOpen(notificationId = "", record = null, verba = it) }
        val notificationId = data[NOTIFICATION_ID].trimmedOrNull() ?: return null
        return PushOpen(notificationId = notificationId, record = recordOf(data))
    }

    fun tagOf(data: Map<String, String?>): String? {
        if (data[TYPE].trimmedOrNull() in setOf(TYPE_VERBA, TYPE_VERBA_CALL)) {
            return data[TAG].trimmedOrNull()
        }
        val kind = data[KIND].trimmedOrNull() ?: data[RECORD_TYPE].trimmedOrNull()
        val recordId = data[RECORD_ID].trimmedOrNull()
        return if (kind != null && recordId != null) "$kind:$recordId" else data[NOTIFICATION_ID].trimmedOrNull()
    }

    fun isVerba(data: Map<String, String?>): Boolean = data[TYPE].trimmedOrNull() in setOf(TYPE_VERBA, TYPE_VERBA_CALL)

    fun showsVerba(data: Map<String, String?>, isPhonePushOn: Boolean, openChat: String? = null, openThread: String? = null, mutedDesks: Set<Long> = emptySet()): Boolean = when {
        data[TYPE].trimmedOrNull() == TYPE_VERBA_CALL -> true
        !VerbaDeskMutes.showsPush(slackChannelOf(data), mutedDesks) -> false
        isInThread(data) -> isPhonePushOn && (openThread == null || openThread != threadKeyOf(data))
        openChat != null && openChat in chatKeysOf(data) -> false
        else -> isPhonePushOn
    }

    fun isInThread(data: Map<String, String?>): Boolean = data[IN_THREAD].trimmedOrNull() == "1"

    fun threadKeyOf(data: Map<String, String?>): String? =
        slackChannelOf(data)?.let { channel -> data[THREAD_TS].trimmedOrNull()?.let { VerbaChatKeys.slackThread(channel, it) } }

    private fun chatKeysOf(data: Map<String, String?>): List<String> = listOfNotNull(
        data[CONVERSATION].trimmedOrNull()?.let(VerbaChatKeys::conversation),
        slackChannelOf(data)?.let(VerbaChatKeys::slack),
    )

    private fun slackChannelOf(data: Map<String, String?>): Long? = data[SLACK_CHANNEL].trimmedOrNull()?.toLongOrNull()

    private fun verbaOf(data: Map<String, String?>): VerbaPushOpen? {
        val conversation = data[CONVERSATION].trimmedOrNull()
        val title = data[TITLE].trimmedOrNull().orEmpty()
        return when (data[TYPE].trimmedOrNull()) {
            TYPE_VERBA -> conversation?.let { VerbaPushOpen.Chat(conversationUlid = it, title = title, messageId = data[MESSAGE_ID].trimmedOrNull()?.toLongOrNull()) }
                ?: slackChannelOf(data)?.let { VerbaPushOpen.SlackChat(channelId = it, title = title) }
            TYPE_VERBA_CALL -> {
                val callUlid = data[CALL].trimmedOrNull()
                val callId = data[CALL_ID].trimmedOrNull()?.toLongOrNull() ?: 0L
                val action = data[VERBA_ACTION].trimmedOrNull()
                val isVideo = data[IS_VIDEO].trimmedOrNull() == "1"
                val isMeeting = data[IS_MEETING].trimmedOrNull() == "1"
                val call = callUlid?.takeIf { isMeeting || conversation != null }?.let {
                    VerbaPushOpen.Call(callId = callId, callUlid = it, conversationUlid = conversation.orEmpty(), title = title, isVideo = isVideo, isMeeting = isMeeting)
                }
                when {
                    call != null && action == ACTION_RETURN -> call.copy(callId = 0, isIncoming = false)
                    call != null && action == ACTION_JOIN -> call.copy(isIncoming = false)
                    call != null && action in setOf(ACTION_ANSWER, ACTION_RING) -> call.copy(isAnswering = action == ACTION_ANSWER)
                    isMeeting -> VerbaPushOpen.CallList
                    else -> conversation?.let { VerbaPushOpen.Chat(conversationUlid = it, title = title, messageId = null) }
                }
            }
            else -> null
        }
    }

    private fun recordOf(data: Map<String, String?>): WorkRecord? {
        val kind = MyWorkKind.ofKey(data[KIND].trimmedOrNull() ?: data[RECORD_TYPE].trimmedOrNull()) ?: return null
        val id = data[RECORD_ID].trimmedOrNull()?.toLongOrNull() ?: return null
        return WorkRecord(
            kind = kind,
            id = id,
            reference = data[REFERENCE].trimmedOrNull().orEmpty(),
            state = data[STATE].trimmedOrNull().orEmpty(),
            warehouseId = data[WAREHOUSE_ID].trimmedOrNull()?.toLongOrNull(),
            typeGroup = data[TYPE_GROUP].trimmedOrNull(),
        )
    }

    private fun String?.trimmedOrNull(): String? = this?.trim()?.takeIf { it.isNotEmpty() && it != "null" }
}
