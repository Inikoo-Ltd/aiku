package io.aiku.droid.ui.verba

import androidx.compose.ui.graphics.Color
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.settings.AppLanguage
import io.aiku.droid.ui.theme.DeepSeaLight
import io.aiku.droid.ui.theme.VerbaSidebarTheme
import io.aiku.droid.ui.theme.withVerbaSidebar
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaCallsAndLookTest {

    private val code = "AbCdEfGhIjKlMnOpQrStUvWx"
    private val link = "https://app.aiku.test/meet/$code"

    @Test
    fun `a meeting link can be ended only when it was made on this phone`() {
        val codes = VerbaMeetingCodes()

        assertFalse(codes.canEnd(link))
        codes.rememberCode(code)
        assertTrue(codes.canEnd(link))
        assertFalse(codes.canEnd("https://app.aiku.test/meet/ZZZZZZZZZZZZZZZZZZZZZZZZ"))
        assertFalse(codes.canEnd(null))
        assertFalse(codes.canEnd(link, madeByUserId = 7, myId = 8))
        assertTrue(VerbaMeetingCodes().canEnd(link, madeByUserId = 7, myId = 7))
    }

    @Test
    fun `links made on this phone are kept until they are ended`() {
        var saved = emptySet<String>()
        val codes = VerbaMeetingCodes().apply { keepIn(emptySet()) { saved = it } }

        codes.rememberLink(link)
        assertEquals(setOf(code), saved)
        assertTrue(VerbaMeetingCodes().apply { keepIn(saved) { } }.canEnd(link))

        codes.forgetLink(link)
        assertTrue(saved.isEmpty())
    }

    @Test
    fun `a link shared from a call is remembered by its code`() {
        val codes = VerbaMeetingCodes()

        codes.rememberLink("$link?x=1")

        assertTrue(codes.canEnd(link))
        assertEquals(code, VerbaMeetingCodes.codeOf(" $link "))
        assertNull(VerbaMeetingCodes.codeOf("https://app.aiku.test/meet/short"))
    }

    @Test
    fun `ending a meeting reads whether it ended`() {
        assertTrue(VerbaJson.json.decodeFromString<VerbaMeetingEnded>("""{"ended":true}""").isEnded)
        assertFalse(VerbaJson.json.decodeFromString<VerbaMeetingEnded>("""{}""").isEnded)
    }

    @Test
    fun `the translated parts of a recording are read from each answer`() {
        val summary = answer("""{"part":"summary","language":"de","content":"Wir liefern am Montag."}""")
        val decisions = answer("""{"part":"decisions","language":"de","content":["Montag liefern"]}""")
        val actionItems = answer("""{"part":"action_items","language":"de","content":[]}""")
        val transcript = answer("""{"part":"transcript","language":"de","content":[{"at":12,"speaker":"Sarah","text":"Hallo"},{"at":20,"speaker":"Tom","text":"Guten Tag","extra":1}]}""")

        val translation = VerbaRecordingTranslations.of(summary, decisions, actionItems, transcript)

        assertEquals("Wir liefern am Montag.", translation.summary)
        assertEquals(listOf("Montag liefern"), translation.decisions)
        assertEquals(emptyList<String>(), translation.actionItems)
        assertEquals(listOf(VerbaTranscriptLine(12, "Sarah", "Hallo"), VerbaTranscriptLine(20, "Tom", "Guten Tag")), translation.transcript)
        assertNull(VerbaRecordingTranslations.textOf(decisions))
    }

    @Test
    fun `a finished recording is offered a translation only when the app is not in English`() {
        val done = VerbaRecording(ulid = "01JREC", status = "done")

        assertNull(VerbaRecordingTranslations.languageFor("en-GB"))
        assertEquals(AppLanguage.German, VerbaRecordingTranslations.languageFor("de-DE"))
        assertEquals(AppLanguage.ChineseSimplified, VerbaRecordingTranslations.languageFor("zh-Hans-CN"))
        assertTrue(VerbaRecordingTranslations.canTranslate(done, AppLanguage.German))
        assertFalse(VerbaRecordingTranslations.canTranslate(done.copy(status = "processing"), AppLanguage.German))
        assertFalse(VerbaRecordingTranslations.canTranslate(done, null))
    }

    @Test
    fun `sidebar colours use the keys aiku stores`() {
        val serverKeys = listOf("classic", "light", "sky", "blush", "sand", "mint", "dracula", "nord", "gruvbox", "monokai", "onedark", "solarized", "midnight")

        assertEquals(serverKeys, VerbaSidebarTheme.entries.map { it.key })
        assertEquals(VerbaSidebarTheme.OneDark, VerbaSidebarTheme.ofKey("onedark"))
        assertNull(VerbaSidebarTheme.ofKey("purple"))
        assertEquals(listOf(VerbaSidebarTheme.Classic, VerbaSidebarTheme.Nord), VerbaSidebarTheme.offered(listOf("nord", "classic")))
        assertEquals(VerbaSidebarTheme.entries, VerbaSidebarTheme.offered(emptyList()))
    }

    @Test
    fun `the sidebar colour takes over the bar and header colours`() {
        val header = DeepSeaLight.withVerbaSidebar(VerbaSidebarTheme.Sky)
        val bar = DeepSeaLight.withVerbaSidebar(VerbaSidebarTheme.Dracula, isRail = true)

        assertEquals(Color(0xFFEEF6FB), header.nav)
        assertEquals(Color(0xFF2563EB), header.navAccent)
        assertEquals(Color(0xFF111827), header.onNav)
        assertEquals(Color(0xFF21222C), bar.nav)
        assertEquals(Color.White, bar.onNav)
        assertEquals(DeepSeaLight.primary, bar.primary)
    }

    @Test
    fun `choosing a sidebar colour sends chat_theme`() {
        assertEquals("onedark", VerbaSettingsChanges.sidebarTheme("onedark")["chat_theme"]?.jsonPrimitive?.content)
    }

    @Test
    fun `what's new shows the newest release until it has been seen`() {
        val latest = VerbaReleases.latest

        assertEquals(VerbaReleases.notes.maxOf { it.date }, latest.date)
        assertTrue(VerbaReleases.earlier.none { it == latest })
        assertEquals(VerbaReleases.earlier.sortedByDescending { it.date }, VerbaReleases.earlier)
        assertTrue(VerbaReleases.isUnseen(null))
        assertTrue(VerbaReleases.isUnseen("2026-12-01"))
        assertFalse(VerbaReleases.isUnseen(latest.id))
    }

    private fun answer(json: String): JsonObject = VerbaJson.json.parseToJsonElement(json).jsonObject
}
