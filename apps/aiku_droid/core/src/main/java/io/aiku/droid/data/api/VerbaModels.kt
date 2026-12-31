package io.aiku.droid.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject

@Serializable
data class VerbaAvatar(
    val original: String? = null,
    @SerialName("original_2x") val original2x: String? = null,
) {
    val url: String? get() = original2x ?: original
}

@Serializable
data class VerbaParticipant(
    val id: Long,
    val name: String = "",
    val handle: String? = null,
    val avatar: VerbaAvatar? = null,
    @SerialName("last_read_at") val lastReadAt: String? = null,
    @SerialName("last_delivered_at") val lastDeliveredAt: String? = null,
)

@Serializable
data class VerbaWallpaper(val pattern: String? = null, val colour: String? = null)

@Serializable
data class VerbaTeamCrest(val colour: String? = null, val icon: String? = null, val initials: String? = null)

@Serializable
data class VerbaTeam(
    val region: String? = null,
    val crest: JsonElement? = null,
    val logo: VerbaAvatar? = null,
    @SerialName("is_archived") val isArchived: Boolean = false,
) {
    val crestOrNull: VerbaTeamCrest?
        get() = (crest as? JsonObject)?.takeIf { it.isNotEmpty() }?.let { runCatching { VerbaJson.json.decodeFromJsonElement(VerbaTeamCrest.serializer(), it) }.getOrNull() }
}

@Serializable
data class VerbaMemberEvent(
    @SerialName("user_id") val userId: Long? = null,
    val name: String? = null,
    val kind: String = "",
    val at: String? = null,
    @SerialName("subject_id") val subjectId: Long? = null,
    @SerialName("subject_name") val subjectName: String? = null,
)

@Serializable
data class VerbaConversation(
    val ulid: String,
    val type: String = "dm",
    val name: String? = null,
    val purpose: String? = null,
    @SerialName("is_open") val isOpen: Boolean = false,
    @SerialName("context_type") val contextType: String? = null,
    @SerialName("context_id") val contextId: Long? = null,
    @SerialName("context_label") val contextLabel: String? = null,
    @SerialName("context_url") val contextUrl: String? = null,
    val participants: List<VerbaParticipant> = emptyList(),
    @SerialName("my_left_at") val myLeftAt: String? = null,
    val wallpaper: VerbaWallpaper? = null,
    @SerialName("wallpaper_is_set") val isWallpaperSet: Boolean = false,
    @SerialName("can_call") val canCall: Boolean = false,
    @SerialName("last_message_at") val lastMessageAt: String? = null,
    @SerialName("last_message") val lastMessage: String? = null,
    @SerialName("last_message_is_voice") val isLastMessageVoice: Boolean = false,
    @SerialName("last_message_user_id") val lastMessageUserId: Long? = null,
    @SerialName("unread_count") val unreadCount: Int = 0,
    @SerialName("has_mention") val hasMention: Boolean = false,
    @SerialName("badge_count") val badgeCount: Int? = null,
    @SerialName("is_muted") val isMuted: Boolean = false,
    @SerialName("is_watching") val isWatching: Boolean = false,
    @SerialName("can_invite") val canInvite: Boolean = false,
    @SerialName("can_leave") val canLeave: Boolean? = null,
    @SerialName("is_alerts_feed") val isAlertsFeed: Boolean = false,
    @SerialName("is_bot_direct") val isBotDirect: Boolean? = null,
    @SerialName("pinned_count") val pinnedCount: Int? = null,
    val team: VerbaTeam? = null,
    @SerialName("slack_attached") val isSlackAttached: Boolean = false,
    @SerialName("can_attach_slack") val canAttachSlack: Boolean = false,
    @SerialName("can_manage") val canManage: Boolean = false,
    @SerialName("creator_id") val creatorId: Long? = null,
    @SerialName("members_can_invite") val membersCanInvite: Boolean? = null,
    val image: VerbaAvatar? = null,
    @SerialName("member_events") val memberEvents: List<VerbaMemberEvent> = emptyList(),
    val task: VerbaChatTask? = null,
) {
    val isOps: Boolean get() = contextType != null
    val isDirect: Boolean get() = type == "dm"
    val starKey: String get() = "dm-$ulid"

    val isUnnamedGroup: Boolean get() = !isDirect && !isOps && team == null && !isAlertsFeed && name.isNullOrBlank()

    val isNamedDesk: Boolean get() = type == "group" && !isOps && team == null && !isAlertsFeed && !name.isNullOrBlank()

    val isUnread: Boolean get() = unreadCount > 0 || hasMention

    val badge: Int
        get() = when {
            isMuted -> 0
            badgeCount != null -> badgeCount
            (isDirect && !isOps) || isUnnamedGroup -> unreadCount
            hasMention -> 1
            else -> 0
        }

    fun asRead(): VerbaConversation = copy(unreadCount = 0, hasMention = false, badgeCount = 0)

    fun asUnread(count: Int, isMentioned: Boolean): VerbaConversation = copy(unreadCount = count, hasMention = isMentioned, badgeCount = null)

    fun asMuted(isMuted: Boolean): VerbaConversation = copy(isMuted = isMuted, badgeCount = null)
}

@Serializable
data class VerbaChatTask(
    val reference: String = "",
    @SerialName("is_open") val isOpen: Boolean = true,
    @SerialName("status_label") val statusLabel: String? = null,
    val description: String? = null,
    @SerialName("model_label") val recordLabel: String? = null,
    @SerialName("model_url") val recordUrl: String? = null,
)

@Serializable
data class VerbaConversationList(
    val data: List<VerbaConversation> = emptyList(),
    val avatars: Map<String, VerbaAvatar?> = emptyMap(),
)

@Serializable
data class VerbaReplyTo(
    val id: Long,
    @SerialName("user_id") val userId: Long? = null,
    @SerialName("user_name") val userName: String? = null,
    val text: String = "",
)

@Serializable
data class VerbaFile(
    val id: String = "",
    val name: String = "",
    val type: String? = null,
    val size: Long? = null,
    @SerialName("is_image") val isImage: Boolean = false,
    @SerialName("is_video") val isVideo: Boolean = false,
    val mime: String? = null,
    val url: String = "",
    @SerialName("thumbnail_url") val thumbnailUrl: String? = null,
)

@Serializable
data class VerbaVoice(
    val url: String = "",
    val duration: Double? = null,
    val status: String? = null,
    @SerialName("listened_by") val listenedBy: List<Long> = emptyList(),
)

@Serializable
data class VerbaMessage(
    val id: Long,
    @SerialName("conversation_ulid") val conversationUlid: String = "",
    @SerialName("user_id") val userId: Long = 0,
    @SerialName("user_name") val userName: String = "",
    @SerialName("parent_id") val parentId: Long? = null,
    @SerialName("reply_to") val replyTo: VerbaReplyTo? = null,
    @SerialName("is_important") val isImportant: Boolean = false,
    @SerialName("is_pinned") val isPinned: Boolean = false,
    @SerialName("is_forwarded") val isForwarded: Boolean = false,
    @SerialName("is_edited") val isEdited: Boolean = false,
    val body: String? = null,
    val nodes: JsonElement? = null,
    val plain: String? = null,
    @SerialName("translation_nodes") val translationNodes: JsonElement? = null,
    val mentions: List<Long> = emptyList(),
    @SerialName("mentioned_me") val mentionedMe: Boolean = false,
    @SerialName("language_id") val languageId: Long? = null,
    val translations: JsonElement? = null,
    val reactions: JsonElement? = null,
    val image: VerbaAvatar? = null,
    val file: VerbaFile? = null,
    val attachments: List<VerbaFile> = emptyList(),
    val voice: VerbaVoice? = null,
    @SerialName("gif_url") val gifUrl: String? = null,
    @SerialName("is_gap") val isGap: Boolean = false,
    val call: JsonObject? = null,
    val question: JsonElement? = null,
    @SerialName("is_alert_note") val isAlertNote: Boolean = false,
    val alert: VerbaAlert? = null,
    val approval: VerbaApproval? = null,
    val assistant: VerbaAssistant? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val hasQuestion: Boolean get() = question != null && question !is JsonNull
    val questionInfo: VerbaQuestion?
        get() = (question as? JsonObject)?.let { runCatching { VerbaJson.json.decodeFromJsonElement(VerbaQuestion.serializer(), it) }.getOrNull() }
    val reactionsByEmoji: Map<String, List<Long>> get() = VerbaJson.longListsOf(reactions)
    val translationsByLanguage: Map<String, String> get() = VerbaJson.stringsOf(translations)
    fun translationFor(languageId: Long?): String? = languageId?.let { translationsByLanguage[it.toString()] }?.takeIf { it != body }
    fun translationNodesFor(languageKey: String): JsonElement? = (translationNodes as? JsonObject)?.get(languageKey)
    val isCallEntry: Boolean get() = call != null
}

@Serializable
data class VerbaAlert(
    val id: Long,
    val status: String = OPEN,
    val occurrences: Int = 1,
    @SerialName("last_seen_at") val lastSeenAt: String? = null,
    @SerialName("acknowledged_by") val acknowledgedBy: String? = null,
    @SerialName("acknowledged_at") val acknowledgedAt: String? = null,
    @SerialName("resolved_by") val resolvedBy: String? = null,
    @SerialName("resolved_at") val resolvedAt: String? = null,
) {
    val isOpen: Boolean get() = status == OPEN
    val isResolved: Boolean get() = status == RESOLVED

    companion object {
        const val OPEN = "open"
        const val ACKNOWLEDGED = "acknowledged"
        const val RESOLVED = "resolved"
    }
}

@Serializable
data class VerbaApproval(
    val ulid: String,
    val status: String = EXPIRED,
    val tool: String = "",
    val details: String? = null,
) {
    val isPending: Boolean get() = status == PENDING

    companion object {
        const val PENDING = "pending"
        const val APPROVED = "approved"
        const val DECLINED = "declined"
        const val EXPIRED = "expired"

        fun decidedStatusOf(status: String?): String = status?.takeIf { it == APPROVED || it == DECLINED } ?: EXPIRED
    }
}

@Serializable
data class VerbaQuestion(
    val route: String? = null,
    val status: String? = null,
    @SerialName("is_private") val isPrivate: Boolean = false,
    @SerialName("is_shared") val isShared: Boolean = false,
    val asker: String? = null,
) {
    companion object {
        const val OWN_ASSISTANT = "own_assistant"
        const val WAITING = "waiting"
        const val WORKING = "working"
        const val ANSWERED = "answered"
    }
}

@Serializable
data class VerbaAssistant(val of: String? = null, val share: String? = null)

@Serializable
data class VerbaMessages(val data: List<VerbaMessage> = emptyList())

@Serializable
data class VerbaMessageEnvelope(val data: VerbaMessage)

@Serializable
data class VerbaSlackForward(
    val message: VerbaMessage? = null,
    @SerialName("sends_to") val sendsTo: String? = null,
) {
    val addedMessage: VerbaMessage? get() = message?.takeIf { sendsTo == SENDS_TO_AIKU }

    companion object {
        const val SENDS_TO_AIKU = "aiku"
    }
}

@Serializable
data class VerbaWallpaperPattern(val key: String, val label: String = "", @SerialName("is_seasonal") val isSeasonal: Boolean = false)

@Serializable
data class VerbaWallpaperColour(val key: String, val hex: String)

@Serializable
data class VerbaLookStored(
    val pattern: String = "none",
    val colour: String = "none",
    val style: String = "rows",
    @SerialName("own_side") val ownSide: String = "left",
    @SerialName("bubble_colour") val bubbleColour: String = "theme",
)

@Serializable
data class VerbaWallpaperCatalogue(
    val patterns: List<VerbaWallpaperPattern> = emptyList(),
    val colours: List<VerbaWallpaperColour> = emptyList(),
    val stored: VerbaLookStored = VerbaLookStored(),
)

@Serializable
data class VerbaJoinState(
    val dm: JsonObject? = null,
    val ops: JsonObject? = null,
    @SerialName("ops_deadline") val opsDeadline: String? = null,
    @SerialName("deadline_passed") val isDeadlinePassed: Boolean = false,
    @SerialName("web_url") val webUrl: String? = null,
) {
    val isPending: Boolean get() = dm != null || ops != null
}

@Serializable
data class VerbaSettings(
    @SerialName("user_id") val userId: Long = 0,
    @SerialName("chat_name") val chatName: String = "",
    @SerialName("language_id") val languageId: Long? = null,
    val nickname: String? = null,
    @SerialName("chat_theme") val chatTheme: String = "classic",
    @SerialName("chat_themes") val chatThemes: List<String> = emptyList(),
    val wallpaper: VerbaWallpaperCatalogue = VerbaWallpaperCatalogue(),
    @SerialName("chat_push") val chatPush: Map<String, Boolean> = emptyMap(),
    @SerialName("polish_button") val polishButton: String = "polish_and_send",
    @SerialName("chat_auto_translate") val isAutoTranslate: Boolean = true,
    @SerialName("verba_send_on_drop") val isSendingPickedFiles: Boolean = false,
    val starred: List<String> = emptyList(),
    val categories: List<VerbaChatCategory> = emptyList(),
    @SerialName("muted_desks") val mutedDesks: List<Long> = emptyList(),
    val nicknames: Map<String, String> = emptyMap(),
    @SerialName("calls_enabled") val isCallsEnabled: Boolean = false,
    val timezone: String? = null,
    val join: VerbaJoinState = VerbaJoinState(),
) {
    val isBubbles: Boolean get() = wallpaper.stored.style == "bubbles"
    val isOwnOnRight: Boolean get() = wallpaper.stored.ownSide == "right"
    fun isStarred(key: String): Boolean = key in starred
    fun nicknameOf(userId: Long): String? = nicknames[userId.toString()]?.takeIf { it.isNotBlank() }
}

@Serializable
data class VerbaChatCategory(
    val id: String,
    val section: String,
    val name: String,
    val items: List<String> = emptyList(),
)

@Serializable
data class VerbaSettingsEnvelope(val data: VerbaSettings)

@Serializable
data class VerbaPresenceStatus(val emoji: String? = null, val text: String? = null, val until: String? = null)

@Serializable
data class VerbaCoworker(
    val id: Long,
    val name: String = "",
    val avatar: VerbaAvatar? = null,
    @SerialName("in_team") val isInTeam: Boolean = false,
    @SerialName("is_close") val isClose: Boolean = false,
    @SerialName("last_active_at") val lastActiveAt: Long? = null,
    @SerialName("slack_active") val isSlackActive: Boolean = false,
    val status: VerbaPresenceStatus? = null,
    @SerialName("quiet_until") val quietUntil: String? = null,
    @SerialName("leave_until") val leaveUntil: String? = null,
    @SerialName("on_call") val isOnCall: Boolean = false,
)

@Serializable
data class VerbaCoworkers(val data: List<VerbaCoworker> = emptyList())

@Serializable
data class VerbaSlackChannel(
    val id: Long,
    val name: String? = null,
    @SerialName("is_private") val isPrivate: Boolean = false,
    @SerialName("is_archived") val isArchived: Boolean = false,
    @SerialName("is_member") val isMember: Boolean = false,
    @SerialName("in_list") val isInList: Boolean = true,
    @SerialName("is_joined") val isJoined: Boolean? = null,
    val workspace: String? = null,
    @SerialName("unread_count") val unread: Int = 0,
    @SerialName("unread_mentions") val mentions: Int = 0,
    @SerialName("other_user_id") val otherUserId: Long? = null,
    @SerialName("last_message_at") val lastMessageAt: String? = null,
    @SerialName("last_message") val lastMessage: String? = null,
    @SerialName("direct_type") val directType: String? = null,
    @SerialName("is_notes") val isNotes: Boolean = false,
    @SerialName("is_closed") val isClosed: Boolean = false,
    @SerialName("is_hidden") val isHidden: Boolean = false,
    @SerialName("is_muted") val isMuted: Boolean = false,
    @SerialName("counts_mentions") val countsMentions: Boolean = true,
    @SerialName("can_leave_group") val canLeaveGroup: Boolean = false,
) {
    val starKey: String get() = "slack-$id"

    val isUnread: Boolean get() = unread > 0 || mentions > 0

    val badge: Int get() = if (directType != null) unread else mentions

    fun isQuiet(starred: Set<String>): Boolean = isJoined == false && mentions == 0 && !isPrivate && directType == null && starKey !in starred

    fun asRead(): VerbaSlackChannel = copy(unread = 0, mentions = 0)
}

@Serializable
data class VerbaSlackDesks(
    @SerialName("slack_channels") val channels: List<VerbaSlackChannel> = emptyList(),
    @SerialName("slack_private_channels") val privateChannels: List<VerbaSlackChannel> = emptyList(),
    @SerialName("slack_direct_channels") val directChannels: List<VerbaSlackChannel> = emptyList(),
    @SerialName("slack_live_channel") val liveChannel: String? = null,
    @SerialName("slack_live_team_channels") val liveTeamChannels: List<String> = emptyList(),
    @SerialName("desk_starred") val starred: List<String> = emptyList(),
    @SerialName("slack_listed_channels") val listedChannels: List<VerbaListedDesk> = emptyList(),
    @SerialName("is_verba_admin") val isVerbaAdmin: Boolean = false,
    @SerialName("aiku_user_id") val aikuUserId: Long? = null,
) {
    val everyChannel: List<VerbaSlackChannel> get() = (channels + privateChannels.map { it.copy(isPrivate = true) }).distinctBy { it.id }

    val directs: List<VerbaSlackChannel> get() = directChannels.map { it.copy(isPrivate = true, directType = it.directType ?: "mpim") }

    val personalNotes: VerbaSlackChannel? get() = directs.firstOrNull { it.isNotes }

    val directsWithoutNotes: List<VerbaSlackChannel> get() = directs.filterNot { it.isNotes }
}

@Serializable
data class VerbaSlackDesksEnvelope(val data: VerbaSlackDesks)

@Serializable
data class VerbaSlackWrite(
    val allowed: Boolean = false,
    val reason: String? = null,
    @SerialName("stand_in") val isStandIn: Boolean = false,
    @SerialName("max_file_bytes") val maxFileBytes: Long? = null,
    @SerialName("max_large_file_bytes") val maxLargeFileBytes: Long? = null,
    @SerialName("member_count") val memberCount: Int? = null,
    val people: List<VerbaSlackMentionable> = emptyList(),
    val channels: List<VerbaSlackMentionable> = emptyList(),
) {
    val canSend: Boolean get() = allowed && (reason == null || isStandIn)
}

@Serializable
data class VerbaSlackMentionable(val id: String, val label: String = "", val outside: Boolean = false)

@Serializable
data class VerbaSlackGapAuthor(@SerialName("user_id") val userId: Long, val name: String = "", val asked: Boolean = false)

@Serializable
data class VerbaSlackGaps(
    val workspace: String? = null,
    val mine: Boolean = false,
    val others: List<VerbaSlackGapAuthor> = emptyList(),
)

@Serializable
data class VerbaSlackChannelHeader(
    val id: Long,
    val name: String? = null,
    @SerialName("is_direct") val isDirect: Boolean = false,
    @SerialName("other_user_id") val otherUserId: Long? = null,
    val topic: String? = null,
    val purpose: String? = null,
    @SerialName("is_archived") val isArchived: Boolean = false,
    @SerialName("is_private") val isPrivate: Boolean = false,
    @SerialName("live_channel") val liveChannel: String? = null,
    @SerialName("last_read_ts") val lastReadTs: String? = null,
    @SerialName("member_count") val memberCount: Int = 0,
    @SerialName("brought_by") val broughtBy: String? = null,
    val write: VerbaSlackWrite = VerbaSlackWrite(),
    val bookmarks: List<VerbaSlackBookmark> = emptyList(),
    @SerialName("is_mine") val isMine: Boolean? = null,
    @SerialName("is_listed") val isListed: Boolean? = null,
    @SerialName("direct_gaps") val directGaps: VerbaSlackGaps? = null,
    @SerialName("pinned_count") val pinnedCount: Int = 0,
    val wallpaper: VerbaWallpaper? = null,
    @SerialName("wallpaper_is_set") val isWallpaperSet: Boolean = false,
    val options: VerbaSlackDeskAllowed? = null,
)

@Serializable
data class VerbaSlackDeskAllowed(
    @SerialName("can_add_people") val canAddPeople: Boolean = false,
    @SerialName("can_change_topic") val canChangeTopic: Boolean = false,
    @SerialName("can_rename") val canRename: Boolean = false,
    @SerialName("can_leave") val canLeave: Boolean = false,
    @SerialName("can_archive") val canArchive: Boolean = false,
    @SerialName("can_join") val canJoin: Boolean = false,
    @SerialName("can_move_to_verba") val canMoveToVerba: Boolean = false,
)

@Serializable
data class VerbaSlackAuthor(
    @SerialName("user_id") val userId: Long? = null,
    val name: String? = null,
    val avatar: VerbaAvatar? = null,
    @SerialName("is_bot") val isBot: Boolean = false,
)

@Serializable
data class VerbaSlackReaction(val name: String = "", val unicode: String? = null, val count: Int = 0)

@Serializable
data class VerbaSlackMessage(
    val id: Long,
    val ts: String = "",
    @SerialName("thread_ts") val threadTs: String? = null,
    @SerialName("is_deleted") val isDeleted: Boolean = false,
    @SerialName("is_system") val isSystem: Boolean = false,
    @SerialName("is_gap") val isGap: Boolean = false,
    @SerialName("sent_at") val sentAt: String? = null,
    @SerialName("reply_count") val replyCount: Int = 0,
    @SerialName("is_broadcast") val isBroadcast: Boolean = false,
    @SerialName("is_edited") val isEdited: Boolean = false,
    @SerialName("is_pinned") val isPinned: Boolean = false,
    @SerialName("versions_url") val versionsUrl: String? = null,
    val author: VerbaSlackAuthor = VerbaSlackAuthor(),
    val nodes: JsonElement? = null,
    val reactions: List<VerbaSlackReaction> = emptyList(),
    @SerialName("my_reactions") val myReactions: List<String> = emptyList(),
    val files: JsonElement? = null,
    @SerialName("voice_listened_by") val voiceListenedBy: List<Long> = emptyList(),
) {
    val text: String get() = VerbaJson.textOf(nodes).trim()

    val fileList: List<VerbaSlackFile>
        get() = (files as? kotlinx.serialization.json.JsonArray)
            ?.mapNotNull { runCatching { VerbaJson.json.decodeFromJsonElement(VerbaSlackFile.serializer(), it) }.getOrNull() }
            .orEmpty()
}

@Serializable
data class VerbaSlackMessages(
    val channel: VerbaSlackChannelHeader? = null,
    val data: List<VerbaSlackMessage> = emptyList(),
    @SerialName("next_cursor") val nextCursor: String? = null,
)

data class VerbaUpload(val name: String, val mimeType: String, val sizeBytes: Long?, val open: () -> java.io.InputStream?) {
    @Volatile
    private var pendingUploadId: String? = null

    val uploadId: String
        @Synchronized get() = pendingUploadId ?: java.util.UUID.randomUUID().toString().also { pendingUploadId = it }

    @Synchronized
    fun forgetUploadId() {
        pendingUploadId = null
    }

    val isVideo: Boolean get() = mimeType.startsWith("video/") || name.substringAfterLast('.', "").lowercase() in VIDEO_EXTENSIONS

    val isChunkedVideo: Boolean get() = sizeBytes != null && name.length <= MAX_NAME_LENGTH && name.substringAfterLast('.', "").lowercase() in VIDEO_EXTENSIONS

    val maxBytes: Long get() = when {
        isChunkedVideo -> VerbaChunks.CHUNKED_VIDEO_MAX_BYTES
        isVideo -> VIDEO_MAX_BYTES
        else -> FILE_MAX_BYTES
    }

    val isTooBig: Boolean get() = (sizeBytes ?: 0L) > maxBytes

    companion object {
        const val VIDEO_MAX_BYTES = 100L * 1024L * 1024L
        const val FILE_MAX_BYTES = 25L * 1024L * 1024L
        const val MAX_NAME_LENGTH = 200
        val VIDEO_EXTENSIONS = setOf("mp4", "m4v", "mov", "qt", "webm", "mkv", "avi", "3gp", "3g2", "mpeg", "mpg", "ogv", "wmv", "flv", "ts", "mts", "m2ts")
    }
}

data class VerbaOutgoing(
    val idempotencyKey: String,
    val body: String? = null,
    val parentId: Long? = null,
    val attachments: List<VerbaUpload> = emptyList(),
    val voice: VerbaUpload? = null,
    val voiceSeconds: Double? = null,
)

object VerbaSections {
    const val HOME = "home"
    const val OPS = "ops"
    const val VERBS = "verbs"
    const val DESKS = "desks"
    const val ACTIVITY = "activity"
    const val CALLS = "calls"
    const val ALERTS = "alerts"

    val all = listOf(HOME, OPS, VERBS, DESKS, ACTIVITY, CALLS, ALERTS)
}
