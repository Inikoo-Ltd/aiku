package io.aiku.droid.ui.verba

import android.content.ClipData
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSlackGaps
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.data.api.VerbaVoice
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.time.Instant

@Serializable
data class VerbaDirectSlackChannel(
    val id: Long,
    @SerialName("is_archived") val isArchived: Boolean = false,
    @SerialName("last_read_ts") val lastReadTs: String? = null,
    val write: VerbaSlackWrite? = null,
    val live: String? = null,
)

@Serializable
data class VerbaDirectSlackPage(
    @SerialName("sends_to") val sendsTo: String? = null,
    val channel: VerbaDirectSlackChannel? = null,
    val messages: List<VerbaSlackMessage> = emptyList(),
    @SerialName("has_more") val hasMore: Boolean = false,
)

data class VerbaDirectSlack(
    val channelId: Long? = null,
    val sendsToSlack: Boolean = false,
    val canSend: Boolean = false,
    val writeReason: String? = null,
    val lastReadTs: String? = null,
    val hasOlder: Boolean = false,
    val maxFileBytes: Long? = null,
    val maxLargeFileBytes: Long? = null,
    val liveChannel: String? = null,
    val memberCount: Int? = null,
    val people: List<VerbaSlackMentionable> = emptyList(),
    val channels: List<VerbaSlackMentionable> = emptyList(),
) {
    val limits: VerbaSlackLimits get() = VerbaSlackLimits(maxFileBytes, maxLargeFileBytes, memberCount)

    val slackRoute: Long? get() = channelId?.takeIf { sendsToSlack && canSend }
    val needsOpening: Boolean get() = sendsToSlack && channelId == null
}

sealed interface VerbaSendRoute {
    data object Verba : VerbaSendRoute
    data class Slack(val channelId: Long) : VerbaSendRoute
    data class Blocked(val reason: String?) : VerbaSendRoute
}

sealed interface VerbaDirectSlackNote {
    data object GoesToSlack : VerbaDirectSlackNote
    data class Reason(val text: String) : VerbaDirectSlackNote
}

object VerbaDirectSlackRules {
    const val ID_OFFSET = 1_000_000_000L
    const val SENDS_TO_SLACK = "slack"
    private const val PLACEHOLDER_BASE = -1L

    fun localIdOf(slackMessageId: Long): Long = -ID_OFFSET - slackMessageId

    fun slackIdOf(messageId: Long): Long? = if (messageId <= -ID_OFFSET) -messageId - ID_OFFSET else null

    fun isSlackHalf(messageId: Long): Boolean = messageId <= -ID_OFFSET

    fun wantsSlack(isDirect: Boolean, isSlackAttached: Boolean, isOps: Boolean): Boolean = !isOps && (isDirect || isSlackAttached)

    fun hasRouteMoved(result: GoodsOutResult<*>, parentId: Long?): Boolean =
        parentId == null && result is GoodsOutResult.Invalid && result.errors.containsKey(ROUTE_ERROR)

    private const val ROUTE_ERROR = "slack"

    fun routeOf(slack: VerbaDirectSlack?): VerbaSendRoute = when {
        slack == null -> VerbaSendRoute.Blocked(null)
        !slack.sendsToSlack -> VerbaSendRoute.Verba
        else -> slack.slackRoute?.let { VerbaSendRoute.Slack(it) } ?: VerbaSendRoute.Blocked(slack.writeReason)
    }

    fun stateOf(page: VerbaDirectSlackPage, previous: VerbaDirectSlack?, isOlderPage: Boolean): VerbaDirectSlack {
        val write = page.channel?.write
        return VerbaDirectSlack(
            channelId = page.channel?.id ?: previous?.channelId,
            sendsToSlack = page.sendsTo == SENDS_TO_SLACK,
            canSend = write?.canSend ?: false,
            writeReason = write?.reason,
            lastReadTs = page.channel?.lastReadTs ?: previous?.lastReadTs,
            hasOlder = if (isOlderPage || previous == null || page.messages.isEmpty()) page.hasMore else previous.hasOlder || page.hasMore,
            maxFileBytes = write?.maxFileBytes,
            maxLargeFileBytes = write?.maxLargeFileBytes,
            liveChannel = page.channel?.live,
            memberCount = write?.memberCount,
            people = write?.people.orEmpty(),
            channels = write?.channels.orEmpty(),
        )
    }

    fun note(slack: VerbaDirectSlack?): VerbaDirectSlackNote? = when {
        slack == null || !slack.sendsToSlack -> null
        slack.canSend -> VerbaDirectSlackNote.GoesToSlack
        else -> slack.writeReason?.let { VerbaDirectSlackNote.Reason(it) }
    }

    fun newestTs(messages: List<VerbaSlackMessage>): String? = messages.maxByOrNull { it.ts.toDoubleOrNull() ?: 0.0 }?.ts

    fun newestUnreadTs(slack: VerbaDirectSlack?, messages: List<VerbaSlackMessage>): String? {
        val newest = newestTs(messages) ?: return null
        val lastRead = slack?.lastReadTs?.toDoubleOrNull() ?: 0.0
        return newest.takeIf { (it.toDoubleOrNull() ?: 0.0) > lastRead }
    }

    fun orderOf(message: VerbaSlackMessage): Long = VerbaSavedPlaces.slackOrderOf(message.ts) ?: 0L

    fun merge(current: List<VerbaSlackMessage>, incoming: List<VerbaSlackMessage>): List<VerbaSlackMessage> =
        (current.associateBy { it.id } + incoming.associateBy { it.id }).values.sortedBy { it.ts.toDoubleOrNull() ?: 0.0 }

    fun oldestTs(messages: List<VerbaSlackMessage>): String? = messages.minByOrNull { it.ts.toDoubleOrNull() ?: Double.MAX_VALUE }?.ts

    fun loadsSlackNext(slack: VerbaDirectSlack?, slackMessages: List<VerbaSlackMessage>, hasOlderVerba: Boolean, oldestVerbaAt: String?): Boolean {
        if (slack?.hasOlder != true) {
            return false
        }
        if (!hasOlderVerba) {
            return true
        }
        val oldestSlack = slackMessages.mapNotNull { VerbaTime.instantOf(it.sentAt) }.minOrNull() ?: return true
        val oldestVerba = VerbaTime.instantOf(oldestVerbaAt) ?: return false
        return oldestSlack > oldestVerba
    }

    fun asMessage(slack: VerbaSlackMessage, conversationUlid: String, myId: Long): VerbaMessage? {
        if (slack.isGap) {
            return VerbaMessage(id = localIdOf(slack.id), conversationUlid = conversationUlid, isGap = true, createdAt = slack.sentAt)
        }
        if (slack.isSystem || slack.isDeleted) {
            return null
        }
        val files = slack.fileList
        val voiceFile = files.firstOrNull { it.audioType != null && it.url != null }
        val shownFiles = files.filterNot { it === voiceFile }.mapNotNull { it.asFile() }
        return VerbaMessage(
            id = localIdOf(slack.id),
            conversationUlid = conversationUlid,
            userId = slack.author.userId ?: 0L,
            userName = slack.author.name.orEmpty(),
            isPinned = slack.isPinned,
            isEdited = slack.isEdited,
            body = slack.text.ifBlank { null },
            gifUrl = VerbaSlackGif.urlOf(slack.nodes),
            reactions = reactionsOf(slack, myId),
            attachments = shownFiles,
            voice = voiceFile?.url?.let { url -> VerbaVoice(url = url, listenedBy = slack.voiceListenedBy) },
            createdAt = slack.sentAt,
        )
    }

    fun timeline(verba: List<VerbaMessage>, slack: List<VerbaSlackMessage>, conversationUlid: String, myId: Long): List<VerbaMessage> {
        val slackHalf = slack.mapNotNull { asMessage(it, conversationUlid, myId) }
        return ordered(verba + slackHalf)
    }

    fun ordered(messages: List<VerbaMessage>): List<VerbaMessage> {
        val (slackHalf, verbaHalf) = messages.partition { isSlackHalf(it.id) }
        val verba = verbaHalf.sortedBy { it.id }
        if (slackHalf.isEmpty()) {
            return verba
        }
        val slack = slackHalf.sortedWith(compareBy<VerbaMessage> { VerbaTime.instantOf(it.createdAt) ?: Instant.MAX }.thenByDescending { it.id })
        val ordered = ArrayList<VerbaMessage>(messages.size)
        var verbaIndex = 0
        var slackIndex = 0
        while (verbaIndex < verba.size || slackIndex < slack.size) {
            val nextVerba = verba.getOrNull(verbaIndex)
            val nextSlack = slack.getOrNull(slackIndex)
            val takesSlack = when {
                nextSlack == null -> false
                nextVerba == null -> true
                else -> (VerbaTime.instantOf(nextSlack.createdAt) ?: Instant.MAX) < (VerbaTime.instantOf(nextVerba.createdAt) ?: Instant.MAX)
            }
            if (takesSlack) {
                ordered += nextSlack!!
                slackIndex += 1
            } else {
                ordered += nextVerba!!
                verbaIndex += 1
            }
        }
        return ordered
    }

    private fun reactionsOf(slack: VerbaSlackMessage, myId: Long): JsonObject? {
        if (slack.reactions.isEmpty()) {
            return null
        }
        return JsonObject(
            slack.reactions.filter { it.count > 0 }.associate { reaction ->
                val isMine = reaction.name in slack.myReactions && myId > 0
                val others = (0 until (reaction.count - if (isMine) 1 else 0).coerceAtLeast(0)).map { PLACEHOLDER_BASE - it }
                (reaction.unicode ?: ":${reaction.name}:") to JsonArray((if (isMine) listOf(myId) + others else others).map { JsonPrimitive(it) })
            },
        )
    }
}

suspend fun VerbaClient.directSlackPage(ulid: String, beforeTs: String? = null): GoodsOutResult<VerbaDirectSlackPage> =
    getAs("conversations/$ulid/slack-messages", listOfNotNull(beforeTs?.let { "before_ts" to it }))

suspend fun VerbaClient.openSlackDirect(ulid: String): GoodsOutResult<VerbaDirectSlackPage> = postAs("conversations/$ulid/slack-direct")

suspend fun VerbaClient.askToBring(channelId: Long, userId: Long): GoodsOutResult<Unit> =
    send("slack/$channelId/bring-ask", buildJsonObject { put("user_id", userId) })

suspend fun VerbaClient.markSlackVoiceListened(slackMessageId: Long): GoodsOutResult<Unit> = send("slack/messages/$slackMessageId/voice/listened")

@Composable
fun VerbaDirectSlackNoteLine(note: VerbaDirectSlackNote?) {
    note ?: return
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_verba_hash_line), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(14.dp))
        Text(
            text = when (note) {
                VerbaDirectSlackNote.GoesToSlack -> stringResource(R.string.verba_direct_slack_note)
                is VerbaDirectSlackNote.Reason -> note.text
            },
            fontSize = 12.sp,
            color = colors.textSecondary,
        )
    }
}

@Composable
fun VerbaSlackGapsNotice(gaps: VerbaSlackGaps?, channelId: Long) {
    gaps ?: return
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val resources = LocalResources.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val asked = remember(gaps) { mutableStateMapOf<Long, Boolean>() }
    val problems = remember(gaps) { mutableStateMapOf<Long, String>() }
    var askingId by remember { mutableStateOf<Long?>(null) }
    Column(verticalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp)) {
        if (gaps.mine) {
            Text(
                text = gaps.workspace?.let { stringResource(R.string.verba_gaps_mine_from, it) } ?: stringResource(R.string.verba_gaps_mine),
                fontSize = 12.sp,
                color = colors.textSecondary,
            )
        }
        gaps.others.forEach { other ->
            val name = hub.nameOf(other.userId, other.name)
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(
                    text = gaps.workspace?.let { stringResource(R.string.verba_gaps_other_from, name, it) } ?: stringResource(R.string.verba_gaps_other, name),
                    fontSize = 12.sp,
                    color = colors.textSecondary,
                    modifier = Modifier.weight(1f),
                )
                if (other.asked || asked[other.userId] == true) {
                    Text(text = stringResource(R.string.verba_gaps_asked, name), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.success)
                } else {
                    Text(
                        text = stringResource(R.string.verba_gaps_ask, name),
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = colors.link,
                        modifier = Modifier
                            .clip(RoundedCornerShape(6.dp))
                            .clickable(role = Role.Button, enabled = askingId == null) {
                                askingId = other.userId
                                problems.remove(other.userId)
                                scope.launch {
                                    when (val result = client.askToBring(channelId, other.userId)) {
                                        is GoodsOutResult.Loaded -> asked[other.userId] = true
                                        else -> problems[other.userId] = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
                                            ?: resources.getString(R.string.verba_change_failed)
                                    }
                                    askingId = null
                                }
                            }
                            .heightIn(min = 36.dp)
                            .padding(horizontal = 4.dp, vertical = 8.dp),
                    )
                }
            }
            problems[other.userId]?.let { Text(text = it, fontSize = 12.sp, color = colors.danger) }
        }
    }
}

@Composable
fun VerbaCopyOnlySheet(message: VerbaMessage, onDismiss: () -> Unit, onForward: (() -> Unit)? = null) {
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val text = message.body.orEmpty()
    AikuBottomSheet(title = text.take(80).ifBlank { stringResource(R.string.verba_message_actions) }, onDismiss = onDismiss) {
        onForward?.let { forward ->
            VerbaSheetAction(
                icon = R.drawable.ic_verba_forward,
                label = stringResource(R.string.verba_action_forward),
                onClick = {
                    forward()
                    onDismiss()
                },
            )
        }
        if (text.isNotBlank()) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_copy,
                label = stringResource(R.string.verba_action_copy),
                onClick = {
                    scope.launch {
                        clipboard.setClipEntry(ClipEntry(ClipData.newPlainText("verba", text)))
                        toasts.show(resources.getString(R.string.verba_copied), ToastKind.Info)
                    }
                    onDismiss()
                },
            )
        }
        VerbaCopyImageAction(pictures = VerbaPictures.of(message), onDone = onDismiss)
        Spacer(modifier = Modifier.padding(bottom = 8.dp))
    }
}
