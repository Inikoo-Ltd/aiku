package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaLookStored
import io.aiku.droid.data.api.VerbaSettings
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonObject

object VerbaSettingsChanges {
    val BUBBLE_PRESETS = listOf("#e0e7ff", "#e0f2fe", "#dcfce7", "#fef3c7", "#fce7f3", "#ede9fe", "#f1f5f9", "#334155")
    const val THEME_BUBBLE = "theme"
    const val POLISH_AND_SEND = "polish_and_send"
    const val POLISH = "polish"
    const val PUSH_DIRECT = "direct"
    const val PUSH_GROUP = "group"
    const val PUSH_MENTION = "mention"

    private val hexColour = Regex("^#[0-9a-fA-F]{6}$")

    fun normalisedHex(input: String): String? {
        val trimmed = input.trim().let { if (it.startsWith("#")) it else "#$it" }
        return trimmed.takeIf { hexColour.matches(it) }?.lowercase()
    }

    fun look(key: String, value: String): JsonObject = buildJsonObject { putJsonObject("chat_wallpaper") { put(key, value) } }

    fun sidebarTheme(key: String): JsonObject = buildJsonObject { put("chat_theme", key) }

    fun push(kind: String, isOn: Boolean): JsonObject = buildJsonObject { putJsonObject("chat_push") { put(kind, isOn) } }

    fun polish(choice: String): JsonObject = buildJsonObject { put("verba_polish_button", choice) }

    fun autoTranslate(isOn: Boolean): JsonObject = buildJsonObject { put("chat_auto_translate", isOn) }

    fun sendPickedFiles(isOn: Boolean): JsonObject = buildJsonObject { put("verba_send_on_drop", isOn) }

    fun withLook(settings: VerbaSettings, change: (VerbaLookStored) -> VerbaLookStored): VerbaSettings =
        settings.copy(wallpaper = settings.wallpaper.copy(stored = change(settings.wallpaper.stored)))

}
