package io.aiku.droid.ui.theme

import androidx.annotation.StringRes
import androidx.compose.ui.graphics.Color
import io.aiku.droid.R

enum class VerbaSidebarTheme(
    val key: String,
    @StringRes val label: Int,
    val sidebar: Long,
    val rail: Long,
    val accent: Long,
    val isLight: Boolean,
) {
    Classic("classic", R.string.verba_sidebar_classic, 0xFF3F0E40, 0xFF2B0A2C, 0xFFFFFFFF, isLight = false),
    Light("light", R.string.verba_sidebar_light, 0xFFFFFFFF, 0xFFF1F0F4, 0xFF4F46E5, isLight = true),
    Sky("sky", R.string.verba_sidebar_sky, 0xFFEEF6FB, 0xFFDCEBF5, 0xFF2563EB, isLight = true),
    Blush("blush", R.string.verba_sidebar_blush, 0xFFFDF2F6, 0xFFF7E1EA, 0xFFDB2777, isLight = true),
    Sand("sand", R.string.verba_sidebar_sand, 0xFFFAF6EE, 0xFFF0E8D8, 0xFFB45309, isLight = true),
    Mint("mint", R.string.verba_sidebar_mint, 0xFFEFFAF4, 0xFFDDF2E6, 0xFF059669, isLight = true),
    Dracula("dracula", R.string.verba_sidebar_dracula, 0xFF282A36, 0xFF21222C, 0xFFBD93F9, isLight = false),
    Nord("nord", R.string.verba_sidebar_nord, 0xFF2E3440, 0xFF242933, 0xFF88C0D0, isLight = false),
    Gruvbox("gruvbox", R.string.verba_sidebar_gruvbox, 0xFF282828, 0xFF1D2021, 0xFFD3869B, isLight = false),
    Monokai("monokai", R.string.verba_sidebar_monokai, 0xFF272822, 0xFF1E1F1C, 0xFFAE81FF, isLight = false),
    OneDark("onedark", R.string.verba_sidebar_one_dark, 0xFF282C34, 0xFF21252B, 0xFFC678DD, isLight = false),
    Solarized("solarized", R.string.verba_sidebar_solarized, 0xFF002B36, 0xFF00212B, 0xFF6C71C4, isLight = false),
    Midnight("midnight", R.string.verba_sidebar_midnight, 0xFF000000, 0xFF0B0B0F, 0xFF4A90E2, isLight = false),
    ;

    val ink: Color get() = if (isLight) SidebarLightInk else SidebarDarkInk

    val softInk: Color get() = if (isLight) SidebarLightText else SidebarDarkInk.copy(alpha = DARK_TEXT_ALPHA)

    companion object {
        val Default = Classic

        fun ofKey(key: String?): VerbaSidebarTheme? = entries.firstOrNull { it.key == key }

        fun offered(keys: List<String>): List<VerbaSidebarTheme> =
            if (keys.isEmpty()) entries else entries.filter { it.key in keys }
    }
}

fun AikuColors.withVerbaSidebar(theme: VerbaSidebarTheme, isRail: Boolean = false): AikuColors = copy(
    nav = Color(if (isRail) theme.rail else theme.sidebar),
    onNav = theme.ink,
    onNavSecondary = theme.softInk,
    navActive = theme.ink.copy(alpha = if (theme.isLight) LIGHT_CHIP_ALPHA else DARK_CHIP_ALPHA),
    navAccent = Color(theme.accent),
    navRing = if (theme.isLight) SidebarLightBorder else SidebarDarkInk.copy(alpha = DARK_BORDER_ALPHA),
)

private val SidebarLightInk = Color(0xFF111827)
private val SidebarLightText = Color(0xFF4B5563)
private val SidebarLightBorder = Color(0xFFE5E7EB)
private val SidebarDarkInk = Color(0xFFFFFFFF)
private const val DARK_TEXT_ALPHA = 0.72f
private const val LIGHT_CHIP_ALPHA = 0.06f
private const val DARK_CHIP_ALPHA = 0.1f
private const val DARK_BORDER_ALPHA = 0.12f
