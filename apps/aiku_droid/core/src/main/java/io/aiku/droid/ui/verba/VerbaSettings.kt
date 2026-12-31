package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RadioRow
import io.aiku.droid.ui.components.SegmentedControl
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.theme.VerbaSidebarTheme
import kotlinx.serialization.json.JsonObject

object VerbaSettingsTabs {
    const val LOOK = "look"
    const val NOTIFICATIONS = "notifications"
    const val STATUS = "status"
    val all = listOf(LOOK, NOTIFICATIONS, STATUS)
}

@Composable
fun VerbaSettingsScreen(initialTab: String = VerbaSettingsTabs.LOOK) {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    var tab by rememberSaveable { mutableIntStateOf(VerbaSettingsTabs.all.indexOf(initialTab).coerceAtLeast(0)) }
    val settings = hub.settings
    val save: (JsonObject, VerbaSettings?) -> Unit = { changes, optimistic ->
        val before = hub.settings
        optimistic?.let(hubController::replaceSettings)
        hubController.saveSettings(changes) { isSaved ->
            if (!isSaved) {
                before?.let(hubController::replaceSettings)
                toasts.show(resources.getString(R.string.verba_settings_save_failed), ToastKind.Error)
            }
        }
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_settings_title)) },
        activeTab = MainTab.Verba,
        spacing = 14.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = hub.isRefreshingByHand && settings != null, onRefresh = hubController::refreshByHand),
    ) {
        SegmentedControl(
            options = listOf(stringResource(R.string.verba_settings_look), stringResource(R.string.profile_notifications), stringResource(R.string.verba_status)),
            selectedIndex = tab,
            onSelect = { tab = it },
        )
        if (settings == null) {
            Text(text = stringResource(R.string.verba_settings_loading), color = LocalAikuColors.current.textSecondary)
            SkeletonListCard()
            return@AppScreen
        }
        when (tab) {
            0 -> VerbaLookAndFeel(settings = settings, save = save)
            1 -> VerbaNotificationsAndBox(settings = settings, save = save)
            else -> VerbaAvailabilitySettings()
        }
    }
}

@Composable
private fun VerbaLookAndFeel(settings: VerbaSettings, save: (JsonObject, VerbaSettings?) -> Unit) {
    val colors = LocalAikuColors.current
    val stored = settings.wallpaper.stored
    val isCustom = stored.bubbleColour != VerbaSettingsChanges.THEME_BUBBLE
    var hex by remember(stored.bubbleColour) { mutableStateOf(if (isCustom) stored.bubbleColour else "") }
    val setLook = { key: String, value: String ->
        save(VerbaSettingsChanges.look(key, value), VerbaSettingsChanges.withLook(settings) { current ->
            when (key) {
                "bubble_colour" -> current.copy(bubbleColour = value)
                "style" -> current.copy(style = value)
                "own_side" -> current.copy(ownSide = value)
                "pattern" -> current.copy(pattern = value)
                else -> current.copy(colour = value)
            }
        })
    }

    GroupLabel(text = stringResource(R.string.verba_settings_preview))
    VerbaLookPreview(settings = settings)

    GroupLabel(text = stringResource(R.string.verba_settings_sidebar_colour))
    VerbaSidebarPicker(
        chosen = VerbaSidebarTheme.ofKey(settings.chatTheme) ?: VerbaSidebarTheme.Default,
        offered = VerbaSidebarTheme.offered(settings.chatThemes),
        onChoose = { theme -> save(VerbaSettingsChanges.sidebarTheme(theme.key), settings.copy(chatTheme = theme.key)) },
    )

    GroupLabel(text = stringResource(R.string.verba_settings_bubble_colour))
    SegmentedControl(
        options = listOf(stringResource(R.string.verba_settings_follow_theme), stringResource(R.string.verba_settings_custom_colour)),
        selectedIndex = if (isCustom) 1 else 0,
        onSelect = { index -> setLook("bubble_colour", if (index == 0) VerbaSettingsChanges.THEME_BUBBLE else VerbaSettingsChanges.BUBBLE_PRESETS.first()) },
    )
    if (isCustom) {
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
            VerbaSettingsChanges.BUBBLE_PRESETS.forEach { preset ->
                VerbaSwatch(colour = colourOf(preset), isSelected = stored.bubbleColour.equals(preset, ignoreCase = true), label = stringResource(R.string.verba_settings_use_colour, preset), onClick = { setLook("bubble_colour", preset) })
            }
        }
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(text = stringResource(R.string.verba_settings_any_colour), fontSize = 14.sp, color = colors.text)
            PlainTextField(
                value = hex,
                onValueChange = { input ->
                    hex = input.take(HEX_INPUT_LENGTH)
                    VerbaSettingsChanges.normalisedHex(hex)?.takeIf { it != stored.bubbleColour }?.let { setLook("bubble_colour", it) }
                },
                placeholder = stringResource(R.string.verba_settings_hex_hint),
                modifier = Modifier.widthIn(max = 140.dp),
            )
            VerbaSettingsChanges.normalisedHex(hex)?.let { Box(modifier = Modifier.size(28.dp).clip(CircleShape).background(colourOf(it)).border(1.dp, colors.border, CircleShape)) }
        }
    }

    GroupLabel(text = stringResource(R.string.verba_settings_message_style))
    SegmentedControl(
        options = listOf(stringResource(R.string.verba_settings_rows), stringResource(R.string.verba_settings_bubbles)),
        selectedIndex = if (settings.isBubbles) 1 else 0,
        onSelect = { setLook("style", if (it == 0) "rows" else "bubbles") },
    )
    if (settings.isBubbles) {
        GroupLabel(text = stringResource(R.string.verba_settings_own_chat))
        SegmentedControl(
            options = listOf(stringResource(R.string.verba_settings_left), stringResource(R.string.verba_settings_right)),
            selectedIndex = if (settings.isOwnOnRight) 1 else 0,
            onSelect = { setLook("own_side", if (it == 0) "left" else "right") },
        )
    }

    GroupLabel(text = stringResource(R.string.verba_settings_wallpaper))
    val patterns = listOf(NONE to stringResource(R.string.verba_settings_none)) + settings.wallpaper.patterns.map { it.key to it.label }
    Text(text = stringResource(R.string.verba_settings_pattern), fontSize = 13.sp, color = colors.textSecondary)
    FilterChips(
        options = patterns.map { FilterOption(it.second) },
        selectedIndex = patterns.indexOfFirst { it.first == stored.pattern }.coerceAtLeast(0),
        onSelect = { setLook("pattern", patterns[it].first) },
    )
    Text(text = stringResource(R.string.verba_settings_colour), fontSize = 13.sp, color = colors.textSecondary)
    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
        VerbaSwatch(colour = colors.surface, isSelected = stored.colour == NONE, label = stringResource(R.string.verba_settings_none), onClick = { setLook("colour", NONE) })
        settings.wallpaper.colours.forEach { colour ->
            VerbaSwatch(colour = colourOf(colour.hex), isSelected = stored.colour == colour.key, label = colour.key, onClick = { setLook("colour", colour.key) })
        }
    }
}

@Composable
private fun VerbaSidebarPicker(chosen: VerbaSidebarTheme, offered: List<VerbaSidebarTheme>, onChoose: (VerbaSidebarTheme) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
        offered.chunked(SIDEBAR_COLUMNS).forEach { row ->
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                row.forEach { theme ->
                    VerbaSidebarTile(theme = theme, isSelected = theme == chosen, onClick = { onChoose(theme) }, modifier = Modifier.weight(1f))
                }
                repeat(SIDEBAR_COLUMNS - row.size) { Spacer(modifier = Modifier.weight(1f)) }
            }
        }
    }
}

@Composable
private fun VerbaSidebarTile(theme: VerbaSidebarTheme, isSelected: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(10.dp)
    val swatchShape = RoundedCornerShape(6.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = modifier
            .clip(shape)
            .background(if (isSelected) colors.soft else colors.surface)
            .border(if (isSelected) 2.dp else 1.dp, if (isSelected) colors.focus else colors.border, shape)
            .selectable(selected = isSelected, role = Role.RadioButton, onClick = onClick)
            .padding(6.dp),
    ) {
        Row(modifier = Modifier.fillMaxWidth().height(36.dp).clip(swatchShape).border(1.dp, colors.border, swatchShape)) {
            Box(modifier = Modifier.width(44.dp).fillMaxHeight().background(Color(theme.sidebar)), contentAlignment = Alignment.CenterStart) {
                Box(modifier = Modifier.padding(start = 6.dp).size(width = 5.dp, height = 16.dp).clip(RoundedCornerShape(2.dp)).background(Color(theme.accent)))
            }
            Box(modifier = Modifier.weight(1f).fillMaxHeight().background(colors.surface))
        }
        Text(text = stringResource(theme.label), fontSize = 13.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun VerbaLookPreview(settings: VerbaSettings) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    val own = ownBubbleColour(settings)
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .border(1.dp, colors.border, shape)
            .verbaWallpaper(null, settings)
            .padding(12.dp),
    ) {
        VerbaPreviewBubble(name = stringResource(R.string.verba_settings_preview), text = stringResource(R.string.verba_settings_preview_question), fill = colors.surface, textColour = colors.text, alignEnd = false, isBubble = settings.isBubbles)
        VerbaPreviewBubble(
            name = settings.chatName,
            text = stringResource(R.string.verba_settings_preview_answer),
            fill = if (settings.isBubbles) own else colors.surface,
            textColour = if (settings.isBubbles) textOn(own) else colors.text,
            alignEnd = settings.isBubbles && settings.isOwnOnRight,
            isBubble = settings.isBubbles,
        )
    }
}

@Composable
private fun VerbaPreviewBubble(name: String, text: String, fill: Color, textColour: Color, alignEnd: Boolean, isBubble: Boolean) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(if (isBubble) 14.dp else 6.dp)
    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = if (alignEnd) Arrangement.End else Arrangement.Start) {
        Column(
            modifier = Modifier
                .widthIn(max = 260.dp)
                .clip(shape)
                .background(fill)
                .then(if (isBubble) Modifier.border(1.dp, colors.border, shape) else Modifier)
                .padding(horizontal = 12.dp, vertical = 8.dp),
        ) {
            Text(text = name, fontWeight = FontWeight.Bold, fontSize = 13.sp, color = textColour)
            Text(text = text, fontSize = 14.sp, color = textColour)
        }
    }
}

@Composable
private fun VerbaSwatch(colour: Color, isSelected: Boolean, label: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    Box(
        modifier = Modifier
            .size(36.dp)
            .clip(CircleShape)
            .border(if (isSelected) 3.dp else 1.dp, if (isSelected) colors.focus else colors.border, CircleShape)
            .padding(4.dp)
            .clip(CircleShape)
            .background(colour)
            .clickable(role = Role.RadioButton, onClick = onClick)
            .semantics {
                contentDescription = label
                selected = isSelected
            },
    )
}

@Composable
private fun VerbaNotificationsAndBox(settings: VerbaSettings, save: (JsonObject, VerbaSettings?) -> Unit) {
    val colors = LocalAikuColors.current
    val push = { kind: String, isOn: Boolean ->
        save(VerbaSettingsChanges.push(kind, isOn), settings.copy(chatPush = settings.chatPush + (kind to isOn)))
    }
    val phonePush = LocalVerbaPhonePush.current
    val isPhonePushOn by phonePush.isOn.collectAsStateWithLifecycle()
    GroupLabel(text = stringResource(R.string.verba_settings_push))
    ToggleRow(
        label = stringResource(R.string.verba_settings_push_phone),
        description = stringResource(R.string.verba_settings_push_phone_body),
        checked = isPhonePushOn,
        onCheckedChange = phonePush::update,
    )
    ToggleRow(
        label = stringResource(R.string.verba_settings_push_direct),
        description = stringResource(R.string.verba_settings_push_direct_body),
        checked = settings.chatPush[VerbaSettingsChanges.PUSH_DIRECT] == true,
        onCheckedChange = { push(VerbaSettingsChanges.PUSH_DIRECT, it) },
    )
    ToggleRow(
        label = stringResource(R.string.verba_settings_push_group),
        description = stringResource(R.string.verba_settings_push_group_body),
        checked = settings.chatPush[VerbaSettingsChanges.PUSH_GROUP] == true,
        onCheckedChange = { push(VerbaSettingsChanges.PUSH_GROUP, it) },
    )
    ToggleRow(
        label = stringResource(R.string.verba_settings_push_mention),
        description = stringResource(R.string.verba_settings_push_mention_body),
        checked = settings.chatPush[VerbaSettingsChanges.PUSH_MENTION] == true,
        onCheckedChange = { push(VerbaSettingsChanges.PUSH_MENTION, it) },
    )
    Text(text = stringResource(R.string.verba_settings_push_note), fontSize = 13.sp, color = colors.textSecondary)

    GroupLabel(text = stringResource(R.string.verba_settings_message_box))
    RadioRow(
        label = stringResource(R.string.verba_settings_polish_send),
        description = stringResource(R.string.verba_settings_polish_send_body),
        selected = settings.polishButton == VerbaSettingsChanges.POLISH_AND_SEND,
        onClick = { save(VerbaSettingsChanges.polish(VerbaSettingsChanges.POLISH_AND_SEND), settings.copy(polishButton = VerbaSettingsChanges.POLISH_AND_SEND)) },
    )
    RadioRow(
        label = stringResource(R.string.verba_settings_polish),
        description = stringResource(R.string.verba_settings_polish_body),
        selected = settings.polishButton == VerbaSettingsChanges.POLISH,
        onClick = { save(VerbaSettingsChanges.polish(VerbaSettingsChanges.POLISH), settings.copy(polishButton = VerbaSettingsChanges.POLISH)) },
    )
    ToggleRow(
        label = stringResource(R.string.verba_settings_translate),
        description = stringResource(R.string.verba_settings_translate_body),
        checked = settings.isAutoTranslate,
        onCheckedChange = { isOn -> save(VerbaSettingsChanges.autoTranslate(isOn), settings.copy(isAutoTranslate = isOn)) },
    )
    ToggleRow(
        label = stringResource(R.string.verba_settings_send_picked),
        description = stringResource(R.string.verba_settings_send_picked_body),
        checked = settings.isSendingPickedFiles,
        onCheckedChange = { isOn -> save(VerbaSettingsChanges.sendPickedFiles(isOn), settings.copy(isSendingPickedFiles = isOn)) },
    )
}

fun colourOf(hex: String): Color = runCatching { Color(android.graphics.Color.parseColor(hex)) }.getOrDefault(Color.Transparent)

private const val NONE = "none"
private const val SIDEBAR_COLUMNS = 3
private const val HEX_INPUT_LENGTH = 7
