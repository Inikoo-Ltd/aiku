package io.aiku.droid.ui.verba

import android.content.Context
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.platform.LocalContext
import androidx.core.content.edit
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.theme.VerbaSidebarTheme
import io.aiku.droid.ui.theme.withVerbaSidebar

class VerbaPhoneMemory(context: Context) {
    private val preferences = context.applicationContext.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE)

    var sidebarThemeKey: String?
        get() = preferences.getString(SIDEBAR_THEME_KEY, null)
        set(value) = preferences.edit { putString(SIDEBAR_THEME_KEY, value) }

    var seenRelease: String?
        get() = preferences.getString(SEEN_RELEASE_KEY, null)
        set(value) = preferences.edit { putString(SEEN_RELEASE_KEY, value) }

    var meetingCodes: Set<String>
        get() = preferences.getStringSet(MEETING_CODES_KEY, null).orEmpty().toSet()
        set(value) = preferences.edit { putStringSet(MEETING_CODES_KEY, value) }

    var mutedDesks: Set<Long>
        get() = preferences.getStringSet(MUTED_DESKS_KEY, null).orEmpty().mapNotNull { it.toLongOrNull() }.toSet()
        set(value) = preferences.edit { putStringSet(MUTED_DESKS_KEY, value.map { it.toString() }.toSet()) }

    var foldedNoteCategories: Set<String>
        get() = preferences.getStringSet(FOLDED_NOTE_CATEGORIES_KEY, null).orEmpty().toSet()
        set(value) = preferences.edit { putStringSet(FOLDED_NOTE_CATEGORIES_KEY, value) }

    var changedChatFolds: Set<String>
        get() = preferences.getStringSet(CHANGED_CHAT_FOLDS_KEY, null).orEmpty().toSet()
        set(value) = preferences.edit { putStringSet(CHANGED_CHAT_FOLDS_KEY, value) }

    fun forgetPerson() = preferences.edit {
        remove(CHANGED_CHAT_FOLDS_KEY)
        remove(FOLDED_NOTE_CATEGORIES_KEY)
        remove(SIDEBAR_THEME_KEY)
        remove(MUTED_DESKS_KEY)
    }

    private companion object {
        const val PREFERENCES = "aiku_verba"
        const val SIDEBAR_THEME_KEY = "sidebar_theme"
        const val SEEN_RELEASE_KEY = "seen_release"
        const val MEETING_CODES_KEY = "my_meeting_codes"
        const val MUTED_DESKS_KEY = "muted_desks"
        const val FOLDED_NOTE_CATEGORIES_KEY = "folded_note_categories"
        const val CHANGED_CHAT_FOLDS_KEY = "changed_chat_folds"
    }
}

@Composable
fun rememberVerbaPhoneMemory(): VerbaPhoneMemory {
    val context = LocalContext.current
    return remember(context) { VerbaPhoneMemory(context) }
}

@Composable
fun rememberVerbaSidebarTheme(): VerbaSidebarTheme {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val memory = rememberVerbaPhoneMemory()
    val accountKey = hub.settings?.chatTheme
    LaunchedEffect(accountKey) {
        if (accountKey != null && accountKey != memory.sidebarThemeKey) {
            memory.sidebarThemeKey = accountKey
        }
    }
    return VerbaSidebarTheme.ofKey(accountKey ?: memory.sidebarThemeKey) ?: VerbaSidebarTheme.Default
}

@Composable
fun VerbaSidebarColors(isRail: Boolean = false, isOn: Boolean = true, content: @Composable () -> Unit) {
    if (!isOn) {
        content()
        return
    }
    val theme = rememberVerbaSidebarTheme()
    val colors = LocalAikuColors.current
    CompositionLocalProvider(LocalAikuColors provides remember(colors, theme, isRail) { colors.withVerbaSidebar(theme, isRail) }, content = content)
}
