package io.aiku.droid.ui.verba

import androidx.annotation.DrawableRes
import androidx.annotation.StringRes
import androidx.compose.animation.core.animate
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.gestures.Orientation
import androidx.compose.foundation.gestures.draggable
import androidx.compose.foundation.gestures.rememberDraggableState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.customActions
import androidx.compose.ui.semantics.CustomAccessibilityAction
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.ui.components.CountBadge
import io.aiku.droid.ui.components.initialsOf
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.Instant
import java.time.LocalDate
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter
import java.time.format.TextStyle
import java.util.Locale
import kotlin.math.abs
import kotlin.math.roundToInt

@Composable
fun VerbaAvatar(name: String, url: String?, modifier: Modifier = Modifier, size: Dp = 40.dp, presence: VerbaPresence = VerbaPresence.Offline) {
    val colors = LocalAikuColors.current
    val image = rememberRemoteImage(url)
    Box(modifier = modifier.size(size)) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .matchParentSize()
                .clip(CircleShape)
                .background(colors.soft),
        ) {
            if (image != null) {
                Image(bitmap = image, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.matchParentSize())
            } else {
                Text(text = initialsOf(name), color = colors.softInk, fontWeight = FontWeight.Bold, fontSize = (size.value * 0.36f).sp)
            }
        }
        if (presence != VerbaPresence.Offline) {
            val description = stringResource(if (presence == VerbaPresence.Quiet) R.string.verba_dnd else R.string.verba_chat_online)
            Box(
                modifier = Modifier
                    .align(Alignment.BottomEnd)
                    .size(size * 0.3f)
                    .clip(CircleShape)
                    .background(colors.background)
                    .padding(2.dp)
                    .clip(CircleShape)
                    .background(presenceColour(presence))
                    .semantics { contentDescription = description },
            )
        }
    }
}

@Composable
fun presenceColour(presence: VerbaPresence): Color {
    val colors = LocalAikuColors.current
    return when (presence) {
        VerbaPresence.Active -> colors.success
        VerbaPresence.Quiet -> colors.quiet
        VerbaPresence.Offline -> colors.faint
    }
}

@Composable
fun quietLabel(quietUntil: String?, now: ZonedDateTime): String? {
    val end = VerbaPresenceOf.quietEnd(quietUntil, now.toEpochSecond()) ?: return null
    return VerbaMeRules.momentOf(end, now)?.let { stringResource(R.string.verba_dnd_person_until, it) } ?: stringResource(R.string.verba_dnd)
}

data class VerbaSwipeAction(@DrawableRes val icon: Int, val label: String, val onTrigger: () -> Unit)

@Composable
fun VerbaSwipe(
    modifier: Modifier = Modifier,
    toRight: VerbaSwipeAction? = null,
    toLeft: VerbaSwipeAction? = null,
    background: Color = LocalAikuColors.current.softBorder,
    content: @Composable () -> Unit,
) {
    val colors = LocalAikuColors.current
    val haptics = LocalHapticFeedback.current
    val threshold = with(LocalDensity.current) { SWIPE_THRESHOLD.toPx() }
    val maxDrag = threshold * 1.6f
    var offset by remember { mutableFloatStateOf(0f) }
    var isArmed by remember { mutableStateOf(false) }
    val shown = when {
        offset > 0 -> toRight
        offset < 0 -> toLeft
        else -> null
    }

    Box(
        modifier = modifier
            .fillMaxWidth()
            .semantics {
                customActions = listOfNotNull(toRight, toLeft).map { action -> CustomAccessibilityAction(action.label) { action.onTrigger(); true } }
            },
    ) {
        if (shown != null) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = if (offset > 0) Arrangement.Start else Arrangement.End,
                modifier = Modifier
                    .matchParentSize()
                    .background(if (isArmed) colors.soft else background)
                    .padding(horizontal = 20.dp),
            ) {
                Icon(painter = painterResource(shown.icon), contentDescription = null, tint = if (isArmed) colors.softInk else colors.textSecondary, modifier = Modifier.size(20.dp))
                Spacer(modifier = Modifier.width(8.dp))
                Text(text = shown.label, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = if (isArmed) colors.softInk else colors.textSecondary)
            }
        }
        Box(
            modifier = Modifier
                .offset { IntOffset(offset.roundToInt(), 0) }
                .draggable(
                    orientation = Orientation.Horizontal,
                    state = rememberDraggableState { delta ->
                        val next = (offset + delta).coerceIn(if (toLeft != null) -maxDrag else 0f, if (toRight != null) maxDrag else 0f)
                        offset = next
                        val armed = abs(next) >= threshold
                        if (armed != isArmed) {
                            isArmed = armed
                            if (armed) {
                                haptics.performHapticFeedback(HapticFeedbackType.LongPress)
                            }
                        }
                    },
                    onDragStopped = {
                        val action = if (isArmed) (if (offset > 0) toRight else toLeft) else null
                        isArmed = false
                        animate(initialValue = offset, targetValue = 0f) { value, _ -> offset = value }
                        action?.onTrigger?.invoke()
                    },
                ),
        ) {
            content()
        }
    }
}

private val SWIPE_THRESHOLD = 72.dp

object VerbaTime {
    private val clock = DateTimeFormatter.ofPattern("HH:mm")
    private val dayMonth = DateTimeFormatter.ofPattern("d MMM")
    private const val MOMENT = "d MMM yyyy, HH:mm"

    fun instantOf(value: String?): Instant? = value?.let {
        runCatching { OffsetDateTime.parse(it).toInstant() }.getOrNull()
            ?: runCatching { Instant.parse(it) }.getOrNull()
            ?: runCatching { java.time.LocalDateTime.parse(it.replace(' ', 'T')).atZone(ZoneId.systemDefault()).toInstant() }.getOrNull()
    }

    fun clockOf(value: String?, zone: ZoneId = ZoneId.systemDefault()): String =
        instantOf(value)?.atZone(zone)?.format(clock).orEmpty()

    fun momentLabel(value: String?, zone: ZoneId = ZoneId.systemDefault(), locale: Locale = Locale.getDefault()): String? =
        instantOf(value)?.atZone(zone)?.format(DateTimeFormatter.ofPattern(MOMENT, locale))

    fun clockOf(atMillis: Long, zone: ZoneId = ZoneId.systemDefault()): String = Instant.ofEpochMilli(atMillis).atZone(zone).format(clock)

    fun listLabel(value: String?, today: LocalDate, yesterday: String, zone: ZoneId = ZoneId.systemDefault()): String {
        val moment = instantOf(value)?.atZone(zone) ?: return ""
        val day = moment.toLocalDate()
        return when {
            day == today -> moment.format(clock)
            day == today.minusDays(1) -> yesterday
            day.isAfter(today.minusDays(7)) -> day.dayOfWeek.getDisplayName(TextStyle.SHORT, Locale.getDefault())
            else -> moment.format(dayMonth)
        }
    }

    fun dayOf(value: String?, zone: ZoneId = ZoneId.systemDefault()): LocalDate? = instantOf(value)?.atZone(zone)?.toLocalDate()

    fun dayLabel(day: LocalDate, today: LocalDate, todayLabel: String, yesterdayLabel: String): String = when (day) {
        today -> todayLabel
        today.minusDays(1) -> yesterdayLabel
        else -> day.format(DateTimeFormatter.ofPattern("EEEE d MMMM"))
    }
}

@StringRes
fun contextLabelOf(contextType: String?): Int = when (contextType) {
    "DeliveryNote" -> R.string.verba_context_delivery_note
    "PickingSession" -> R.string.verba_context_picking_session
    "Order" -> R.string.verba_context_order
    "StaffTask" -> R.string.verba_context_task
    "Ticket" -> R.string.verba_context_ticket
    "ChatSession" -> R.string.verba_context_customer_chat
    else -> R.string.verba_context_record
}

@Composable
fun conversationTitle(conversation: VerbaConversation, myId: Long, hub: VerbaHubState): String {
    if (conversation.isDirect) {
        val other = conversation.participants.firstOrNull { it.id != myId }
        if (other != null) {
            return hub.nameOf(other.id, other.name)
        }
    }
    val named = conversation.name?.takeIf { it.isNotBlank() } ?: conversation.contextLabel?.takeIf { it.isNotBlank() }
    if (named == null && VerbaPeopleRules.isUnnamedGroup(conversation)) {
        return VerbaPeopleRules.groupTitle(conversation.participants.filter { it.id != myId }.map { hub.nameOf(it.id, it.name) })
    }
    return named.orEmpty()
}

@Composable
fun conversationPreview(conversation: VerbaConversation, myId: Long, hub: VerbaHubState): String {
    VerbaReading.newestHalfOf(conversation, hub.slackDirectOf(conversation))?.lastMessage?.takeIf { it.isNotBlank() }?.let { return it }
    val text = when {
        conversation.isLastMessageVoice -> stringResource(R.string.verba_voice_message)
        conversation.lastMessageAt == null && conversation.lastMessage.isNullOrBlank() -> return ""
        conversation.lastMessage.isNullOrBlank() -> stringResource(R.string.verba_attachment)
        else -> conversation.lastMessage
    }
    val authorId = conversation.lastMessageUserId ?: return text
    if (authorId == myId) {
        return stringResource(R.string.verba_you_prefix, text)
    }
    if (conversation.isDirect) {
        return text
    }
    val author = conversation.participants.firstOrNull { it.id == authorId } ?: return text
    return "${hub.nameOf(author.id, author.name).substringBefore(' ')}: $text"
}

@Composable
@OptIn(androidx.compose.foundation.ExperimentalFoundationApi::class)
fun VerbaChatRow(
    title: String,
    preview: String,
    time: String,
    unread: Int,
    isStarred: Boolean,
    onClick: () -> Unit,
    onToggleStar: (() -> Unit)?,
    modifier: Modifier = Modifier,
    leading: @Composable () -> Unit,
    tag: String? = null,
    hasMention: Boolean = false,
    isMuted: Boolean = false,
    onLongPress: (() -> Unit)? = null,
    isUnread: Boolean = unread > 0,
    hasFaintNew: Boolean = false,
    hasDraft: Boolean = false,
    marks: List<VerbaNameMark> = emptyList(),
) {
    val colors = LocalAikuColors.current
    val unreadLabel = stringResource(R.string.verba_ops_filter_unread)
    val starLabel = stringResource(if (isStarred) R.string.verba_unstar else R.string.verba_star)
    val action = onToggleStar?.let { VerbaSwipeAction(if (isStarred) R.drawable.ic_verba_star else R.drawable.ic_verba_star_filled, starLabel, it) }

    VerbaSwipe(modifier = modifier, toRight = action, toLeft = action) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier
                .fillMaxWidth()
                .background(colors.surface)
                .combinedClickable(role = Role.Button, onClick = onClick, onLongClick = onLongPress, onLongClickLabel = onLongPress?.let { stringResource(R.string.verba_chat_options) })
                .heightIn(min = 64.dp)
                .padding(horizontal = 14.dp, vertical = 10.dp),
        ) {
            leading()
            Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    if (isStarred) {
                        Icon(painter = painterResource(R.drawable.ic_verba_star_filled), contentDescription = starLabel, tint = colors.warn, modifier = Modifier.size(14.dp))
                    }
                    Text(
                        text = title,
                        fontSize = 15.sp,
                        fontWeight = if (isUnread) FontWeight.Bold else FontWeight.SemiBold,
                        color = colors.text,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f, fill = false),
                    )
                    VerbaStatusMarks(marks = marks)
                    if (hasDraft) {
                        VerbaDraftPencil()
                    }
                    if (hasFaintNew) {
                        Box(modifier = Modifier.size(7.dp).clip(CircleShape).background(colors.textSecondary).semantics { contentDescription = unreadLabel })
                    }
                    tag?.let { VerbaTag(text = it) }
                }
                Text(text = preview, fontSize = 13.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(text = time, fontSize = 12.sp, color = if (isUnread) colors.link else colors.textTertiary, fontWeight = if (isUnread) FontWeight.SemiBold else FontWeight.Normal)
                Row(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalAlignment = Alignment.CenterVertically) {
                    if (isMuted) {
                        Icon(painter = painterResource(R.drawable.ic_verba_bell_off), contentDescription = stringResource(R.string.verba_muted_label), tint = colors.textTertiary, modifier = Modifier.size(14.dp))
                    }
                    if (hasMention) {
                        Text(text = "@", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.dangerDot)
                    }
                    if (unread > 0) {
                        CountBadge(count = unread)
                    }
                }
            }
        }
    }
}

@Composable
fun VerbaTag(text: String, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    Text(
        text = text,
        fontSize = 11.sp,
        fontWeight = FontWeight.SemiBold,
        color = colors.textSecondary,
        maxLines = 1,
        modifier = modifier
            .clip(RoundedCornerShape(6.dp))
            .border(1.dp, colors.border, RoundedCornerShape(6.dp))
            .padding(horizontal = 6.dp, vertical = 1.dp),
    )
}

@Composable
fun VerbaChannelBadge(isPrivate: Boolean, modifier: Modifier = Modifier, size: Dp = 40.dp, isNotes: Boolean = false) {
    val colors = LocalAikuColors.current
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(10.dp))
            .background(colors.surfaceMuted),
    ) {
        val icon = when {
            isNotes -> R.drawable.ic_verba_notes
            isPrivate -> R.drawable.ic_ui_lock
            else -> R.drawable.ic_verba_hashtag
        }
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(size * 0.5f))
    }
}

@Composable
fun VerbaContextBadge(contextType: String?, modifier: Modifier = Modifier, size: Dp = 40.dp) {
    val colors = LocalAikuColors.current
    val icon = when (contextType) {
        "DeliveryNote" -> R.drawable.ic_ui_delivery_note
        "PickingSession" -> R.drawable.ic_ui_trolley
        "Order" -> R.drawable.ic_ui_order
        "StaffTask" -> R.drawable.ic_ui_clipboard
        "Ticket" -> R.drawable.ic_verba_ticket
        else -> R.drawable.ic_ui_chat
    }
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(10.dp))
            .background(colors.soft),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(size * 0.5f))
    }
}

fun VerbaSlackChannel.displayName(): String = name?.let { if (isPrivate) it else "#$it" }.orEmpty()


fun Modifier.verbaDescription(description: String): Modifier = semantics { contentDescription = description }

@Composable
fun VerbaConversationAvatar(conversation: VerbaConversation, myId: Long, hub: VerbaHubState, modifier: Modifier = Modifier, size: Dp = 40.dp) {
    val other = conversation.participants.firstOrNull { it.id != myId }
    val team = conversation.team
    when {
        conversation.isOps -> VerbaContextBadge(contextType = conversation.contextType, modifier = modifier, size = size)
        conversation.isDirect && other != null -> VerbaAvatar(
            name = hub.nameOf(other.id, other.name),
            url = hub.avatarOf(other.id) ?: other.avatar?.url,
            modifier = modifier,
            size = size,
            presence = hub.presenceOf(other.id, java.time.Instant.now().epochSecond),
        )
        team != null -> VerbaTeamCrest(name = conversation.name.orEmpty(), team = team, modifier = modifier, size = size)
        else -> VerbaDeskPhoto(url = conversation.image?.url, modifier = modifier, size = size, whenMissing = { VerbaGroupBadge(isOpen = conversation.isOpen, size = size) })
    }
}

@Composable
fun VerbaTeamCrest(name: String, team: io.aiku.droid.data.api.VerbaTeam, modifier: Modifier = Modifier, size: Dp = 40.dp) {
    val colors = LocalAikuColors.current
    val logo = rememberRemoteImage(team.logo?.url)
    val crest = team.crestOrNull
    val fill = crest?.colour?.takeIf { it.startsWith("#") }?.let { hex -> runCatching { Color(android.graphics.Color.parseColor(hex)) }.getOrNull() } ?: colors.soft
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(size * 0.28f))
            .background(fill),
    ) {
        if (logo != null) {
            Image(bitmap = logo, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.matchParentSize())
        } else {
            Text(
                text = crest?.initials?.takeIf { it.isNotBlank() } ?: initialsOf(name),
                color = if (crest?.colour != null) textOn(fill) else colors.softInk,
                fontWeight = FontWeight.Bold,
                fontSize = (size.value * 0.36f).sp,
            )
        }
    }
}

@Composable
fun VerbaGroupBadge(isOpen: Boolean, modifier: Modifier = Modifier, size: Dp = 40.dp) {
    val colors = LocalAikuColors.current
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(size * 0.28f))
            .background(colors.soft),
    ) {
        Icon(painter = painterResource(if (isOpen) R.drawable.ic_verba_hash_line else R.drawable.ic_verba_group_line), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(size * 0.5f))
    }
}
