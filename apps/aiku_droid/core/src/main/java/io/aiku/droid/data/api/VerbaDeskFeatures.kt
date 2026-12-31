package io.aiku.droid.data.api

import io.aiku.droid.ui.verba.VerbaReminderAnswer
import io.aiku.droid.ui.verba.VerbaReminders
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.time.LocalDateTime

@Serializable
data class VerbaMuteAnswer(@SerialName("is_muted") val isMuted: Boolean = false)

@Serializable
data class VerbaWatchAnswer(@SerialName("is_watching") val isWatching: Boolean = false)

@Serializable
data class VerbaDeskRoom(@SerialName("creator_id") val creatorId: Long? = null)

@Serializable
data class VerbaOpenChannel(
    val ulid: String,
    val name: String? = null,
    val purpose: String? = null,
    @SerialName("member_count") val memberCount: Int = 0,
    @SerialName("is_team") val isTeam: Boolean = false,
)

@Serializable
data class VerbaOpenChannels(val data: List<VerbaOpenChannel> = emptyList())

@Serializable
data class VerbaInviteAnswer(val data: VerbaConversation, @SerialName("not_invited") val notInvited: String? = null)

@Serializable
data class VerbaSlackDirectoryDesk(
    val id: Long,
    val name: String? = null,
    val topic: String? = null,
    @SerialName("member_count") val memberCount: Int = 0,
    @SerialName("is_mine") val isMine: Boolean = false,
)

@Serializable
data class VerbaSlackDirectory(val data: List<VerbaSlackDirectoryDesk> = emptyList())

@Serializable
data class VerbaListedDesk(
    val id: Long,
    val name: String? = null,
    @SerialName("member_count") val memberCount: Int = 0,
    val requested: Boolean = false,
)

@Serializable
data class VerbaJoinRequestAnswer(val requested: Boolean = false)

@Serializable
data class VerbaSlackBookmark(val id: Long, val title: String = "", val url: String? = null)

@Serializable
data class VerbaSlackBookmarks(val bookmarks: List<VerbaSlackBookmark> = emptyList())

@Serializable
data class VerbaSlackMember(
    val key: String? = null,
    @SerialName("user_id") val userId: Long? = null,
    val name: String = "",
    val avatar: VerbaAvatar? = null,
    @SerialName("is_bot") val isBot: Boolean = false,
)

@Serializable
data class VerbaSlackFile(
    val id: String? = null,
    val name: String? = null,
    val type: String? = null,
    val size: Long? = null,
    val state: String? = null,
    @SerialName("is_image") val isImage: Boolean = false,
    @SerialName("audio_type") val audioType: String? = null,
    val url: String? = null,
    @SerialName("thumbnail_url") val thumbnailUrl: String? = null,
) {
    fun asFile(): VerbaFile? = url?.let { link ->
        VerbaFile(id = "slack-${id ?: link.hashCode()}", name = name ?: type.orEmpty(), type = type, size = size, isImage = isImage, url = link, thumbnailUrl = thumbnailUrl)
    }
}

@Serializable
data class VerbaSlackUpload(@SerialName("file_id") val fileId: String)

@Serializable
data class VerbaOwnSlackText(val text: String)

@Serializable
data class VerbaTranscript(val text: String = "")

@Serializable
data class VerbaSlackMessageAnswer(val message: VerbaSlackMessage? = null)

@Serializable
data class VerbaMyStatus(
    val emoji: String? = null,
    val text: String? = null,
    val until: String? = null,
    @SerialName("clear_after") val clearAfter: String? = null,
)

@Serializable
data class VerbaQuietHours(val from: String? = null, val to: String? = null)

@Serializable
data class VerbaMyPresence(
    @SerialName("staff_status") val status: VerbaMyStatus? = null,
    @SerialName("focus_until") val focusUntil: String? = null,
    @SerialName("quiet_hours") val quietHours: VerbaQuietHours? = null,
    val row: VerbaCoworker? = null,
)

@Serializable
data class VerbaMyPresenceEnvelope(val data: VerbaMyPresence = VerbaMyPresence())

@Serializable
data class VerbaCoworkerPage(val data: List<VerbaCoworker> = emptyList(), val me: VerbaMyPresence? = null)

suspend fun VerbaClient.coworkerPage(): GoodsOutResult<VerbaCoworkerPage> = getAs("coworkers")

suspend fun VerbaClient.presencePage(): GoodsOutResult<VerbaCoworkerPage> = getInBackgroundAs("coworkers")

suspend fun VerbaClient.setMuted(ulid: String, isMuted: Boolean): GoodsOutResult<Boolean> =
    postAs<VerbaMuteAnswer>("conversations/$ulid/mute", buildJsonObject { put("is_muted", isMuted) }).map { it.isMuted }

suspend fun VerbaClient.setWatching(ulid: String, isWatching: Boolean): GoodsOutResult<Boolean> =
    postAs<VerbaWatchAnswer>("conversations/$ulid/watch", buildJsonObject { put("is_watching", isWatching) }).map { it.isWatching }

suspend fun VerbaClient.archiveSlackDirect(channelId: Long): GoodsOutResult<Unit> = send("slack/$channelId/archive")

suspend fun VerbaClient.leaveSlackGroup(channelId: Long): GoodsOutResult<Unit> = send("slack/$channelId/leave")

suspend fun VerbaClient.archive(ulid: String): GoodsOutResult<Unit> = send("conversations/$ulid/archive")

suspend fun VerbaClient.openChannels(): GoodsOutResult<List<VerbaOpenChannel>> = getAs<VerbaOpenChannels>("open-channels").map { it.data }

suspend fun VerbaClient.joinOpenChannel(ulid: String): GoodsOutResult<VerbaConversation> =
    postAs<VerbaConversationEnvelope>("conversations/$ulid/join").map { it.data }

suspend fun VerbaClient.leaveGroup(ulid: String): GoodsOutResult<Unit> = send("conversations/$ulid/leave")

suspend fun VerbaClient.addMembers(ulid: String, userIds: List<Long>): GoodsOutResult<VerbaInviteAnswer> =
    postAs("conversations/$ulid/members", buildJsonObject { put("user_ids", JsonArray(userIds.map { JsonPrimitive(it) })) })

suspend fun VerbaClient.setOpenToEveryone(ulid: String, isOpen: Boolean): GoodsOutResult<VerbaConversation> =
    patchAs<VerbaConversationEnvelope>("conversations/$ulid/access", buildJsonObject { put("is_open", isOpen) }).map { it.data }

suspend fun VerbaClient.removeMember(ulid: String, userId: Long): GoodsOutResult<VerbaConversation> =
    removeAs<VerbaConversationEnvelope>("conversations/$ulid/members/$userId").map { it.data }

suspend fun VerbaClient.setMembersCanInvite(ulid: String, isAllowed: Boolean): GoodsOutResult<VerbaConversation> =
    patchAs<VerbaConversationEnvelope>("conversations/$ulid/settings", buildJsonObject { put("members_can_invite", isAllowed) }).map { it.data }

suspend fun VerbaClient.setDeskPhoto(ulid: String, photo: VerbaUpload): GoodsOutResult<VerbaConversation> =
    postPartsAs<VerbaConversationEnvelope>("conversations/$ulid/image", fields = emptyList(), files = listOf("image" to photo)).map { it.data }

suspend fun VerbaClient.removeDeskPhoto(ulid: String): GoodsOutResult<VerbaConversation> =
    removeAs<VerbaConversationEnvelope>("conversations/$ulid/image").map { it.data }

suspend fun VerbaClient.deskCreatorId(ulid: String): GoodsOutResult<Long?> = getAs<VerbaDeskRoom>("conversations/$ulid/desk-room").map { it.creatorId }

suspend fun VerbaClient.slackDirectory(): GoodsOutResult<List<VerbaSlackDirectoryDesk>> = getAs<VerbaSlackDirectory>("slack-channels").map { it.data }

suspend fun VerbaClient.joinSlackDesk(channelId: Long): GoodsOutResult<Unit> =
    patchAs<JsonElement>("slack/$channelId/channel", buildJsonObject { put("operation", "join") }).map { }

suspend fun VerbaClient.askToJoinSlackDesk(channelId: Long): GoodsOutResult<Boolean> =
    postAs<VerbaJoinRequestAnswer>("groups/slack/$channelId/join-request").map { it.requested }

suspend fun VerbaClient.addBookmark(channelId: Long, title: String, link: String): GoodsOutResult<List<VerbaSlackBookmark>> =
    postAs<VerbaSlackBookmarks>("slack/$channelId/bookmarks", bookmarkBody(title, link)).map { it.bookmarks }

suspend fun VerbaClient.editBookmark(channelId: Long, bookmarkId: Long, title: String, link: String): GoodsOutResult<List<VerbaSlackBookmark>> =
    patchAs<VerbaSlackBookmarks>("slack/$channelId/bookmarks/$bookmarkId", bookmarkBody(title, link)).map { it.bookmarks }

suspend fun VerbaClient.removeBookmark(channelId: Long, bookmarkId: Long): GoodsOutResult<List<VerbaSlackBookmark>> =
    removeAs<VerbaSlackBookmarks>("slack/$channelId/bookmarks/$bookmarkId").map { it.bookmarks }

private fun bookmarkBody(title: String, link: String) = buildJsonObject {
    put("title", title.trim())
    put("link", link.trim())
}

suspend fun VerbaClient.slackMembers(channelId: Long): GoodsOutResult<List<VerbaSlackMember>> = getAs("slack/$channelId/members")

suspend fun VerbaClient.uploadSlackFile(channelId: Long, upload: VerbaUpload): GoodsOutResult<String> =
    postPartsAs<VerbaSlackUpload>("slack/$channelId/files", emptyList(), listOf("file" to upload)).map { it.fileId }

suspend fun VerbaClient.sendSlackFiles(
    channelId: Long,
    uploads: List<VerbaUpload>,
    text: String?,
    idempotencyKey: String,
    threadTs: String? = null,
    largeAbove: Long? = null,
    isNotifyingEveryone: Boolean = false,
    onProgress: (Float) -> Unit = {},
): GoodsOutResult<Unit> {
    val totalBytes = uploads.sumOf { it.sizeBytes ?: 0L }
    var sentBefore = 0L
    val fileIds = mutableListOf<String>()
    for (upload in uploads) {
        val result = if (largeAbove != null && VerbaChunks.isLargeSlackFile(upload.sizeBytes, largeAbove)) {
            uploadLargeSlackFile(channelId, upload, onSent = { sent -> onProgress(VerbaChunks.progress(sentBefore + sent, totalBytes)) })
        } else {
            uploadSlackFile(channelId, upload)
        }
        when (result) {
            is GoodsOutResult.Loaded -> fileIds += result.value
            else -> return result.map { }
        }
        sentBefore += upload.sizeBytes ?: 0L
        onProgress(VerbaChunks.progress(sentBefore, totalBytes))
    }
    return send("slack/$channelId/files/send", verbaFileIdsBody(fileIds, text, threadTs, idempotencyKey, isNotifyingEveryone))
}

suspend fun VerbaClient.transcribeVoice(voice: VerbaUpload): GoodsOutResult<String> =
    postPartsAs<VerbaTranscript>("voice/transcribe", emptyList(), listOf("voice" to voice)).map { it.text }

suspend fun VerbaClient.reactSlack(channelId: Long, ts: String, reaction: VerbaSlackReactionChoice, isAdding: Boolean): GoodsOutResult<VerbaSlackMessage?> =
    postAs<VerbaSlackMessageAnswer>("slack/$channelId/reactions", buildJsonObject {
        put("ts", ts)
        put("add", isAdding)
        when (reaction) {
            is VerbaSlackReactionChoice.Named -> put("name", reaction.name)
            is VerbaSlackReactionChoice.Emoji -> put("emoji", reaction.emoji)
        }
    }).map { it.message }

sealed interface VerbaSlackReactionChoice {
    data class Named(val name: String) : VerbaSlackReactionChoice
    data class Emoji(val emoji: String) : VerbaSlackReactionChoice
}

suspend fun VerbaClient.pinSlack(channelId: Long, ts: String, isPinned: Boolean): GoodsOutResult<Unit> =
    send("slack/$channelId/pin", buildJsonObject {
        put("ts", ts)
        put("pinned", isPinned)
    })

suspend fun VerbaClient.ownSlackText(channelId: Long, ts: String): GoodsOutResult<String> =
    getAs<VerbaOwnSlackText>("slack/$channelId/messages/own-text", listOf("ts" to ts)).map { it.text }

suspend fun VerbaClient.editSlack(channelId: Long, ts: String, text: String, isNotifyingEveryone: Boolean = false): GoodsOutResult<VerbaSlackMessage?> =
    patchAs<VerbaSlackMessageAnswer>("slack/$channelId/messages", buildJsonObject {
        put("ts", ts)
        put("text", text)
        put("format", "readable")
        if (isNotifyingEveryone) {
            put("notify_everyone", true)
        }
    }).map { it.message }

suspend fun VerbaClient.deleteSlack(channelId: Long, ts: String): GoodsOutResult<Unit> =
    removeAs<JsonElement>("slack/$channelId/messages", buildJsonObject { put("ts", ts) }).map { }

suspend fun VerbaClient.remindSlack(channelId: Long, ts: String, moment: LocalDateTime): GoodsOutResult<VerbaReminderAnswer> =
    postAs("slack/$channelId/reminders", buildJsonObject {
        put("ts", ts)
        put("remind_at", VerbaReminders.wireOf(moment))
    })

suspend fun VerbaClient.updateStatus(emoji: String?, text: String, until: String?, clearAfter: String): GoodsOutResult<VerbaMyPresence> =
    patchAs<VerbaMyPresenceEnvelope>("presence", buildJsonObject {
        put("staff_status", buildJsonObject {
            put("emoji", emoji)
            put("text", text)
            put("until", until?.let { JsonPrimitive(it) } ?: JsonNull)
            put("clear_after", clearAfter)
        })
    }).map { it.data }

suspend fun VerbaClient.clearStatus(): GoodsOutResult<VerbaMyPresence> =
    patchAs<VerbaMyPresenceEnvelope>("presence", buildJsonObject { put("staff_status", JsonNull) }).map { it.data }

suspend fun VerbaClient.updateFocus(minutes: Int): GoodsOutResult<VerbaMyPresence> =
    patchAs<VerbaMyPresenceEnvelope>("presence", buildJsonObject { put("focus_minutes", minutes) }).map { it.data }

suspend fun VerbaClient.updateQuietHours(hours: VerbaQuietHours?): GoodsOutResult<VerbaMyPresence> =
    patchAs<VerbaMyPresenceEnvelope>("presence", buildJsonObject {
        put("quiet_hours", hours?.let { buildJsonObject { put("from", it.from); put("to", it.to) } } ?: JsonNull)
    }).map { it.data }
