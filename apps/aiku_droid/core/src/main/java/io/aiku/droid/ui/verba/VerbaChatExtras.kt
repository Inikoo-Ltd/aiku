package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaWallpaper
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.VerbaDeskDetailsRoute
import io.aiku.droid.ui.navigation.VerbaMediaRoute
import io.aiku.droid.ui.navigation.VerbaProfileRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

fun NavGraphBuilder.verbaChatExtrasDestinations(container: AppContainer) {
    composable<VerbaProfileRoute> { entry ->
        val route = entry.toRoute<VerbaProfileRoute>()
        VerbaProfileScreen(userId = route.userId, conversationUlid = route.conversationUlid)
    }
    composable<VerbaMediaRoute> { entry ->
        val route = entry.toRoute<VerbaMediaRoute>()
        VerbaMediaScreen(title = route.title, conversationUlid = route.conversationUlid, slackChannelId = route.slackChannelId, initialTab = route.tab)
    }
    composable<VerbaDeskDetailsRoute> { entry ->
        val route = entry.toRoute<VerbaDeskDetailsRoute>()
        VerbaDeskDetailsScreen(title = route.title, conversationUlid = route.conversationUlid, slackChannelId = route.slackChannelId)
    }
    composable<VerbaStatsRoute> { entry -> VerbaStatsScreen(route = entry.toRoute<VerbaStatsRoute>()) }
    composable<VerbaDeskHistoryRoute> { entry -> VerbaDeskHistoryScreen(route = entry.toRoute<VerbaDeskHistoryRoute>()) }
    composable<VerbaTeamVotesRoute> { entry -> VerbaTeamVotesScreen(route = entry.toRoute<VerbaTeamVotesRoute>()) }
}

@Composable
fun VerbaChatMenuSheet(
    conversation: VerbaConversation?,
    title: String,
    otherUserId: Long?,
    onSearch: () -> Unit,
    onDismiss: () -> Unit,
    onPinned: (() -> Unit)? = null,
    onScheduled: (() -> Unit)? = null,
    isMuted: Boolean = false,
    onToggleMute: (() -> Unit)? = null,
    onStats: (() -> Unit)? = null,
    onTeamVotes: (() -> Unit)? = null,
    onHistory: (() -> Unit)? = null,
    pinnedCount: Int? = null,
    onConnectSlack: (() -> Unit)? = null,
    onLeave: (() -> Unit)? = null,
    starKey: String? = null,
) {
    var page by remember { mutableStateOf(MenuPage.Menu) }
    val canNickname = otherUserId != null && (conversation == null || conversation.isDirect)
    when (page) {
        MenuPage.Menu -> AikuBottomSheet(title = title, onDismiss = onDismiss) {
            VerbaStarAction(starKey = starKey, onDone = onDismiss)
            onPinned?.let { open ->
                val count = conversation?.pinnedCount ?: pinnedCount
                VerbaSheetAction(
                    icon = R.drawable.ic_verba_pin,
                    label = if (count != null) stringResource(R.string.verba_pinned_title, count) else stringResource(R.string.verba_pinned_menu),
                    onClick = open,
                )
            }
            onScheduled?.let { open -> VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_scheduled_title), onClick = open) }
            if (canNickname) {
                VerbaSheetAction(icon = R.drawable.ic_ui_edit, label = stringResource(R.string.verba_menu_nickname), onClick = { page = MenuPage.Nickname })
            }
            onToggleMute?.let { toggle ->
                VerbaMuteAction(isMuted = isMuted, onClick = {
                    toggle()
                    onDismiss()
                })
            }
            if (conversation != null) {
                VerbaSheetAction(icon = R.drawable.ic_verba_wallpaper, label = stringResource(R.string.verba_menu_wallpaper), onClick = { page = MenuPage.Wallpaper })
            }
            VerbaSheetAction(icon = R.drawable.ic_ui_search, label = stringResource(R.string.verba_search_in_chat), onClick = onSearch)
            onStats?.let { open -> VerbaSheetAction(icon = R.drawable.ic_fa_chart_network, label = stringResource(R.string.verba_stats_title), onClick = open) }
            onTeamVotes?.let { open -> VerbaSheetAction(icon = R.drawable.ic_verba_group_line, label = stringResource(R.string.verba_team_votes_title), onClick = open) }
            onHistory?.let { open -> VerbaSheetAction(icon = R.drawable.ic_fa_history, label = stringResource(R.string.verba_desk_history), onClick = open) }
            onConnectSlack?.let { open -> VerbaSheetAction(icon = R.drawable.ic_verba_link, label = stringResource(R.string.verba_connect_slack), onClick = open) }
            onLeave?.let { leave -> VerbaSheetAction(icon = R.drawable.ic_fa_sign_out, label = stringResource(R.string.verba_desk_leave), onClick = leave) }
        }
        MenuPage.Nickname -> VerbaNicknameSheet(userId = otherUserId ?: 0, onDismiss = onDismiss)
        MenuPage.Wallpaper -> VerbaChatWallpaperSheet(conversationUlid = conversation?.ulid, current = conversation?.wallpaper, isSet = conversation?.isWallpaperSet == true, onDismiss = onDismiss)
    }
}

private enum class MenuPage { Menu, Nickname, Wallpaper }

@Composable
fun VerbaNicknameSheet(userId: Long, onDismiss: () -> Unit) {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val colors = LocalAikuColors.current
    val realName = hub.coworker(userId)?.name.orEmpty()
    var draft by remember { mutableStateOf(hub.settings?.nicknameOf(userId).orEmpty()) }
    var isSaving by remember { mutableStateOf(false) }
    val save = { nickname: String? ->
        isSaving = true
        scope.launch {
            val result = client.setNickname(userId, nickname?.trim()?.ifBlank { null })
            isSaving = false
            if (result is GoodsOutResult.Loaded) {
                hubController.refresh()
                toasts.show(resources.getString(R.string.verba_nickname_saved), ToastKind.Success)
                onDismiss()
            } else {
                toasts.show(resources.getString(R.string.verba_nickname_failed), ToastKind.Error)
            }
        }
        Unit
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_menu_nickname),
        subtitle = stringResource(R.string.verba_nickname_only_you),
        onDismiss = onDismiss,
        footer = {
            AikuButton(text = stringResource(R.string.verba_nickname_save), onClick = { save(draft) }, isLoading = isSaving, enabled = !isSaving, modifier = Modifier.fillMaxWidth())
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                AikuButton(text = stringResource(R.string.verba_nickname_use_own), onClick = { save(null) }, style = ButtonStyle.Outline, enabled = !isSaving, modifier = Modifier.weight(1f))
                AikuButton(text = stringResource(R.string.verba_cancel), onClick = onDismiss, style = ButtonStyle.Outline, modifier = Modifier.weight(1f))
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            PlainTextField(value = draft, onValueChange = { draft = it.take(NICKNAME_MAX_LENGTH) }, placeholder = realName)
            Text(text = stringResource(R.string.verba_nickname_explained, realName), fontSize = 13.sp, color = colors.textSecondary)
            Text(text = stringResource(R.string.verba_nickname_count, draft.length, NICKNAME_MAX_LENGTH), fontSize = 12.sp, color = colors.textTertiary)
        }
    }
}

const val NICKNAME_MAX_LENGTH = 40

@Composable
fun VerbaChatWallpaperSheet(conversationUlid: String?, current: VerbaWallpaper?, isSet: Boolean, onDismiss: () -> Unit, slackChannelId: Long? = null) {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var pattern by remember { mutableStateOf(if (isSet) current?.pattern ?: VerbaWallpaperKeys.NONE else VerbaWallpaperKeys.NONE) }
    var colour by remember { mutableStateOf(if (isSet) current?.colour ?: VerbaWallpaperKeys.NONE else VerbaWallpaperKeys.NONE) }
    var isSaving by remember { mutableStateOf(false) }
    val save = { chosenPattern: String?, chosenColour: String? ->
        isSaving = true
        scope.launch {
            val result = client.saveChatWallpaper(conversationUlid, slackChannelId, chosenPattern, chosenColour)
            isSaving = false
            if (result is GoodsOutResult.Loaded) {
                result.value.wallpaper?.let { saved -> VerbaWallpaperMemory.remember(current, saved) }
                hubController.refresh()
                toasts.show(resources.getString(R.string.verba_wallpaper_saved), ToastKind.Success)
                onDismiss()
            } else {
                toasts.show(resources.getString(R.string.verba_wallpaper_failed), ToastKind.Error)
            }
        }
        Unit
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_menu_wallpaper),
        subtitle = stringResource(R.string.verba_wallpaper_only_you),
        onDismiss = onDismiss,
        footer = {
            AikuButton(text = stringResource(R.string.verba_wallpaper_save), onClick = { save(pattern, colour) }, isLoading = isSaving, enabled = !isSaving, modifier = Modifier.fillMaxWidth())
            AikuButton(text = stringResource(R.string.verba_wallpaper_default), onClick = { save(null, null) }, style = ButtonStyle.Outline, enabled = !isSaving, modifier = Modifier.fillMaxWidth())
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            VerbaWallpaperPreview(pattern = pattern, colour = colour, settings = hub.settings)
            VerbaWallpaperChoices(
                settings = hub.settings,
                pattern = pattern,
                colour = colour,
                onPattern = { pattern = it },
                onColour = { colour = it },
                patternLabel = stringResource(R.string.verba_wallpaper_pattern),
                colourLabel = stringResource(R.string.verba_wallpaper_colour),
                noneLabel = stringResource(R.string.verba_wallpaper_none),
            )
        }
    }
}

object VerbaWallpaperMemory {
    private val replaced = androidx.compose.runtime.mutableStateMapOf<VerbaWallpaper?, VerbaWallpaper>()

    fun remember(before: VerbaWallpaper?, after: VerbaWallpaper) {
        replaced[before] = after
    }

    fun shown(wallpaper: VerbaWallpaper?): VerbaWallpaper? = replaced[wallpaper] ?: wallpaper

    fun forget(after: VerbaWallpaper?) {
        replaced.entries.removeAll { it.value == after }
    }

    fun clear() = replaced.clear()
}

@Composable
fun Modifier.verbaWallpaper(wallpaper: VerbaWallpaper?, settings: VerbaSettings?): Modifier {
    val shown = VerbaWallpaperMemory.shown(wallpaper)
    androidx.compose.runtime.DisposableEffect(wallpaper) {
        onDispose { VerbaWallpaperMemory.forget(shown) }
    }
    val look = rememberVerbaWallpaperLook(shown?.pattern, shown?.colour, settings)
    return drawVerbaWallpaper(look)
}

fun verbaMediaRoute(title: String, conversationUlid: String?, slackChannelId: Long?, tab: String = VerbaSharedItem.KIND_MEDIA): VerbaMediaRoute =
    VerbaMediaRoute(title = title, conversationUlid = conversationUlid, slackChannelId = slackChannelId, tab = tab)

fun verbaDeskRoute(title: String, conversationUlid: String?, slackChannelId: Long?): VerbaDeskDetailsRoute =
    VerbaDeskDetailsRoute(title = title, conversationUlid = conversationUlid, slackChannelId = slackChannelId)
