package io.aiku.droid.ui.verba

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.startDirect
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import androidx.compose.ui.platform.LocalResources
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter

private enum class ProfileSheet { None, Nickname, Wallpaper }

@Composable
fun VerbaProfileScreen(userId: Long, conversationUlid: String?) {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val opener = rememberDirectOpener()
    val startCall = rememberCallStarter()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    var card by remember { mutableStateOf<io.aiku.droid.ui.verba.VerbaProfileCard?>(null) }
    var shared by remember { mutableStateOf<VerbaSharedPage?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    var attempt by remember { mutableIntStateOf(0) }
    var sheet by remember { mutableStateOf(ProfileSheet.None) }
    val conversation = conversationUlid?.let { ulid -> hub.conversations.firstOrNull { it.ulid == ulid } }
        ?: hub.conversations.firstOrNull { it.isDirect && it.participants.any { person -> person.id == userId } && it.participants.size <= 2 }

    LaunchedEffect(userId, attempt) {
        isLoading = true
        when (val result = client.profileCard(userId)) {
            is GoodsOutResult.Loaded -> {
                card = result.value
                problem = null
            }
            else -> problem = result.problem()
        }
        conversation?.ulid?.let { ulid -> (client.sharedInChat(ulid, null) as? GoodsOutResult.Loaded)?.let { shared = it.value } }
        isLoading = false
    }

    val name = card?.name ?: hub.coworker(userId)?.name.orEmpty()
    val nickname = hub.settings?.nicknameOf(userId)
    val openChat = {
        if (conversation != null) navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = nickname ?: name)) else opener(userId, nickname ?: name)
    }
    val direct = conversation?.takeIf { it.isDirect } ?: VerbaPeopleRules.existingDirect(hub.conversations, userId, hub.settings?.userId)
    val directUlid: suspend () -> String? = {
        direct?.ulid ?: (client.startDirect(userId) as? GoodsOutResult.Loaded)?.value?.also { hubController.replaceConversation(it) }?.ulid
    }
    val coworker = hub.coworker(userId)
    val toggleTeam = {
        hubController.toggleTeam(userId) { outcome, isInTeam ->
            when (outcome) {
                VerbaChangeOutcome.Done -> toasts.show(resources.getString(if (isInTeam) R.string.verba_profile_added_team else R.string.verba_profile_removed_team), ToastKind.Success)
                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
            }
        }
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_profile_title)) },
        activeTab = MainTab.Verba,
        spacing = 14.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && card != null, onRefresh = { attempt += 1 }),
    ) {
        val loaded = card
        when {
            loaded == null && problem != null -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_profile_failed), onRetry = { attempt += 1 })
            loaded == null -> SkeletonListCard()
            else -> {
                ProfileHead(card = loaded, nickname = nickname, now = hub.rememberNow())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    ProfileAction(icon = R.drawable.ic_ui_chat, label = stringResource(R.string.verba_profile_message), onClick = openChat, modifier = Modifier.weight(1f))
                    if (hub.settings?.isCallsEnabled == true && !loaded.isMe && direct?.canCall != false) {
                        ProfileAction(icon = R.drawable.ic_ui_phone, label = stringResource(R.string.verba_chat_voice_call), onClick = { startCall(nickname ?: name, false, directUlid) }, modifier = Modifier.weight(1f))
                        ProfileAction(icon = R.drawable.ic_verba_video, label = stringResource(R.string.verba_chat_video_call), onClick = { startCall(nickname ?: name, true, directUlid) }, modifier = Modifier.weight(1f))
                    }
                    if (direct != null) {
                        ProfileAction(
                            icon = R.drawable.ic_ui_search,
                            label = stringResource(R.string.verba_profile_search),
                            onClick = { navigator.open(VerbaSearchRoute(conversationUlid = direct.ulid, title = nickname ?: name)) },
                            modifier = Modifier.weight(1f),
                        )
                    }
                }
                ProfileFacts(card = loaded, now = hub.rememberNow())
                if (!loaded.isMe && coworker != null) {
                    AikuButton(
                        text = stringResource(if (coworker.isInTeam) R.string.verba_profile_remove_team else R.string.verba_profile_add_team),
                        onClick = toggleTeam,
                        style = ButtonStyle.Outline,
                        icon = R.drawable.ic_verba_group_line,
                        height = 44.dp,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                if (direct != null) {
                    VerbaDetailsEntry(
                        icon = R.drawable.ic_fa_chart_network,
                        title = stringResource(R.string.verba_stats_title),
                        summary = null,
                        onClick = { navigator.open(VerbaStatsRoute(title = nickname ?: name, conversationUlid = direct.ulid)) },
                    )
                }
                if (conversation != null) {
                    VerbaSharedSummary(
                        page = shared,
                        onOpen = { tab -> navigator.open(verbaMediaRoute(title = nickname ?: name, conversationUlid = conversation.ulid, slackChannelId = null, tab = tab)) },
                    )
                }
                if (!loaded.isMe) {
                    Column(modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(colors.surface).border(1.dp, colors.border, RoundedCornerShape(12.dp))) {
                        if (conversation != null) {
                            ProfileSettingRow(label = stringResource(R.string.verba_menu_wallpaper), value = wallpaperName(conversation.wallpaper?.pattern, conversation.isWallpaperSet), onClick = { sheet = ProfileSheet.Wallpaper })
                            RowDivider()
                        }
                        ProfileSettingRow(label = stringResource(R.string.verba_profile_nickname_row), value = nickname ?: stringResource(R.string.verba_profile_no_nickname), onClick = { sheet = ProfileSheet.Nickname })
                    }
                }
            }
        }
    }

    when (sheet) {
        ProfileSheet.Nickname -> VerbaNicknameSheet(userId = userId, onDismiss = { sheet = ProfileSheet.None })
        ProfileSheet.Wallpaper -> VerbaChatWallpaperSheet(conversationUlid = conversation?.ulid, current = conversation?.wallpaper, isSet = conversation?.isWallpaperSet == true, onDismiss = { sheet = ProfileSheet.None })
        ProfileSheet.None -> Unit
    }
}

@Composable
private fun wallpaperName(pattern: String?, isSet: Boolean): String = when {
    !isSet -> stringResource(R.string.verba_wallpaper_default_short)
    pattern == VerbaWallpaperKeys.DOTS -> stringResource(R.string.verba_wallpaper_dots)
    pattern == VerbaWallpaperKeys.WAVES -> stringResource(R.string.verba_wallpaper_waves)
    pattern == VerbaWallpaperKeys.WATERCOLOUR -> stringResource(R.string.verba_wallpaper_watercolour)
    pattern == VerbaWallpaperKeys.SNOW -> stringResource(R.string.verba_wallpaper_snow)
    else -> stringResource(R.string.verba_wallpaper_colour_only)
}

@Composable
private fun ProfileHead(card: io.aiku.droid.ui.verba.VerbaProfileCard, nickname: String?, now: ZonedDateTime) {
    val colors = LocalAikuColors.current
    val presence = card.presence(now.toEpochSecond())
    val presenceText = when (presence) {
        VerbaPresence.Active -> stringResource(R.string.verba_profile_online)
        VerbaPresence.Quiet -> quietLabel(card.quietUntil, now)
        else -> VerbaShared.lastSeenSeconds(card, now.toInstant())?.let { seconds -> stringResource(R.string.verba_profile_last_seen, lastSeenText(seconds)) }
    }
    val status = VerbaNameMarks.statusMark(card.status, now.toInstant())?.line(now)
    val localTime = card.zone()?.let { zone -> now.withZoneSameInstant(zone).format(DateTimeFormatter.ofPattern("HH:mm")) }

    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth()) {
        LargeAvatar(name = nickname ?: card.name, url = card.avatar?.url, presence = presence)
        Text(text = nickname ?: card.name, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = colors.text, textAlign = TextAlign.Center)
        if (nickname != null) {
            Text(text = stringResource(R.string.verba_profile_real_name, card.name), fontSize = 13.sp, color = colors.textSecondary, textAlign = TextAlign.Center)
        }
        card.organisations.takeIf { it.isNotEmpty() }?.let { organisations ->
            Text(text = organisations.joinToString(" · ") { it.code.ifBlank { it.name } }, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary)
        }
        val line = listOfNotNull(presenceText, status).joinToString(" · ")
        if (line.isNotBlank()) {
            Text(text = line, fontSize = 13.sp, color = if (presence == VerbaPresence.Active) colors.success else colors.textSecondary, textAlign = TextAlign.Center)
        }
        localTime?.let { Text(text = stringResource(R.string.verba_profile_local_time, it), fontSize = 12.sp, color = colors.textTertiary) }
    }
}

@Composable
private fun ProfileFacts(card: VerbaProfileCard, now: ZonedDateTime) {
    val colors = LocalAikuColors.current
    val office = card.workplace?.title
    val leaveEnd = VerbaNameMarks.leaveEnd(card.leaveUntil, now)
    if (office == null && leaveEnd == null) {
        return
    }
    val shape = RoundedCornerShape(12.dp)
    Column(modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape)) {
        if (office != null) {
            ProfileFact(icon = R.drawable.ic_ui_map_pin, label = stringResource(R.string.verba_profile_office), value = office, note = card.workplace.address())
        }
        if (office != null && leaveEnd != null) {
            RowDivider()
        }
        if (leaveEnd != null) {
            ProfileFact(icon = R.drawable.ic_fa_calendar, label = stringResource(R.string.verba_profile_on_leave), value = stringResource(R.string.verba_profile_until, leaveEnd), note = null)
        }
    }
}

@Composable
private fun ProfileFact(icon: Int, label: String, value: String, note: String?) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().semantics(mergeDescendants = true) {}.heightIn(min = 52.dp).padding(horizontal = 14.dp, vertical = 8.dp),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(18.dp))
        Text(text = label, fontSize = 15.sp, color = colors.textSecondary)
        Column(horizontalAlignment = Alignment.End, modifier = Modifier.weight(1f)) {
            Text(text = value, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, textAlign = TextAlign.End)
            note?.let { Text(text = it, fontSize = 13.sp, color = colors.textSecondary, textAlign = TextAlign.End) }
        }
    }
}

@Composable
internal fun lastSeenText(seconds: Long): String = when {
    seconds < SECONDS_IN_HOUR -> stringResource(R.string.verba_profile_minutes_ago, (seconds / SECONDS_IN_MINUTE).coerceAtLeast(1))
    seconds < SECONDS_IN_DAY -> stringResource(R.string.verba_profile_hours_ago, seconds / SECONDS_IN_HOUR)
    else -> pluralStringResource(R.plurals.verba_profile_days_ago, (seconds / SECONDS_IN_DAY).toInt(), seconds / SECONDS_IN_DAY)
}

private const val SECONDS_IN_MINUTE = 60L
private const val SECONDS_IN_HOUR = 3_600L
private const val SECONDS_IN_DAY = 86_400L

@Composable
private fun LargeAvatar(name: String, url: String?, presence: VerbaPresence) {
    VerbaAvatar(name = name, url = url, size = 96.dp, presence = presence)
}

@Composable
private fun ProfileAction(icon: Int, label: String, onClick: () -> Unit, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(4.dp),
        modifier = modifier
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(vertical = 10.dp),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.link, modifier = Modifier.size(22.dp))
        Text(text = label, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
fun ProfileSettingRow(label: String, value: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onClick).heightIn(min = 52.dp).padding(horizontal = 14.dp),
    ) {
        Text(text = label, fontSize = 15.sp, color = colors.text, modifier = Modifier.weight(1f))
        Text(text = value, fontSize = 14.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.faint, modifier = Modifier.size(18.dp))
    }
}

@Composable
fun VerbaSharedSummary(page: VerbaSharedPage?, onOpen: (String) -> Unit) {
    val colors = LocalAikuColors.current
    val items = page?.items.orEmpty()
    val shape = RoundedCornerShape(12.dp)
    val total = if (page?.cursor != null) "${items.size}+" else items.size.toString()
    Column(
        verticalArrangement = Arrangement.spacedBy(10.dp),
        modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape).clickable(role = Role.Button) { onOpen(VerbaSharedItem.KIND_MEDIA) }.padding(14.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(text = stringResource(R.string.verba_media_title), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, modifier = Modifier.weight(1f))
            Text(text = total, fontSize = 14.sp, color = colors.textSecondary)
            Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.faint, modifier = Modifier.size(18.dp))
        }
        val latest = items.take(LATEST_SHOWN)
        if (latest.isNotEmpty()) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                latest.forEach { item -> VerbaSharedTile(item = item, modifier = Modifier.weight(1f)) }
                repeat(LATEST_SHOWN - latest.size) { Box(modifier = Modifier.weight(1f)) }
            }
        }
    }
}

private const val LATEST_SHOWN = 4

@Composable
fun VerbaSharedTile(item: VerbaSharedItem, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val image = rememberRemoteImage(item.media?.thumbnailUrl)
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .heightIn(min = 64.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(colors.surfaceMuted),
    ) {
        when {
            image != null -> Image(bitmap = image, contentDescription = item.media?.name, contentScale = ContentScale.Crop, modifier = Modifier.size(72.dp))
            item.isLink -> Icon(painter = painterResource(R.drawable.ic_verba_link), contentDescription = item.link?.url, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
            item.file != null -> Text(text = item.file.type ?: "FILE", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.danger)
            else -> Icon(painter = painterResource(R.drawable.ic_ui_photo), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
        }
        if (item.media?.gifUrl != null) {
            Text(text = "GIF", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = colors.text, modifier = Modifier.align(Alignment.BottomEnd).padding(4.dp).clip(RoundedCornerShape(4.dp)).background(colors.surface).padding(horizontal = 4.dp))
        }
    }
}
