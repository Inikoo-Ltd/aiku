package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaWallpaper
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Instant
import java.time.YearMonth
import java.time.ZoneOffset

class VerbaExtrasTest {

    @Test
    fun sharedItemsGroupByMonthNewestFirst() {
        val items = listOf(
            VerbaSharedItem(key = "a", kind = "file", sentAt = "2026-11-20T10:00:00+00:00"),
            VerbaSharedItem(key = "b", kind = "file", sentAt = "2026-12-03T10:00:00+00:00"),
            VerbaSharedItem(key = "c", kind = "file", sentAt = "2026-12-01T10:00:00+00:00"),
        )

        val groups = VerbaShared.groupByMonth(items, ZoneOffset.UTC)

        assertEquals(listOf(YearMonth.of(2026, 12), YearMonth.of(2026, 11)), groups.map { it.month })
        assertEquals(listOf("b", "c"), groups.first().items.map { it.key })

        val oldestFirst = VerbaShared.groupByMonth(items.sortedBy { it.sentAt }, ZoneOffset.UTC, isOldestFirst = true)
        assertEquals(listOf(YearMonth.of(2026, 11), YearMonth.of(2026, 12)), oldestFirst.map { it.month })
        assertEquals(listOf("c", "b"), oldestFirst.last().items.map { it.key })
    }

    @Test
    fun imageAttachmentsCountAsMediaAndOthersAsFiles() {
        assertTrue(VerbaSharedItem(kind = "file", file = VerbaFile(isImage = true)).isMedia)
        assertTrue(VerbaSharedItem(kind = "file", file = VerbaFile(isImage = false)).isFile)
        assertTrue(VerbaSharedItem(kind = "media").isMedia)
        assertTrue(VerbaSharedItem(kind = "link").isLink)
    }

    @Test
    fun aVerbaLinkOpensItsChatInTheApp() {
        assertEquals("01KBYQ0Z7ZJ4W7Y3MW2Q6V9T1C", VerbaShared.chatUlidOf("https://app.aiku.io/vx/c/01KBYQ0Z7ZJ4W7Y3MW2Q6V9T1C?message=4"))
        assertEquals("01KBYQ0Z7ZJ4W7Y3MW2Q6V9T1C", VerbaShared.chatUlidOf("https://app.aiku.io/vx/ops/c/01KBYQ0Z7ZJ4W7Y3MW2Q6V9T1C"))
        assertNull(VerbaShared.chatUlidOf("https://example.com/lavender-diffuser"))
    }

    @Test
    fun thePageCursorIsReadWhetherNumberOrText() {
        val numeric = VerbaJson.json.decodeFromString<VerbaSharedPage>("""{"items":[],"next_cursor":481}""")
        val slack = VerbaJson.json.decodeFromString<VerbaSharedPage>("""{"items":[],"next_cursor":"1733212345.000100"}""")
        val last = VerbaJson.json.decodeFromString<VerbaSharedPage>("""{"items":[],"next_cursor":null}""")

        assertEquals("481", numeric.cursor)
        assertEquals("1733212345.000100", slack.cursor)
        assertNull(last.cursor)
    }

    @Test
    fun aProfileIsOnlineWithinFifteenMinutesOrWhenActiveInSlack() {
        val now = Instant.parse("2026-12-04T10:00:00Z").epochSecond

        assertEquals(VerbaPresence.Active, VerbaProfileCard(lastActiveAt = now - 60).presence(now))
        assertEquals(VerbaPresence.Offline, VerbaProfileCard(lastActiveAt = now - 16 * 60).presence(now))
        assertEquals(VerbaPresence.Active, VerbaProfileCard(isSlackActive = true).presence(now))
    }

    @Test
    fun aSavedWallpaperShowsUntilTheChatHasTheNewOne() {
        val before = VerbaWallpaper(pattern = "dots", colour = "sand")
        val after = VerbaWallpaper(pattern = "waves", colour = "sky")

        VerbaWallpaperMemory.remember(before, after)
        assertEquals(after, VerbaWallpaperMemory.shown(before))

        VerbaWallpaperMemory.forget(after)
        assertEquals(before, VerbaWallpaperMemory.shown(before))
    }

    @Test
    fun onlyKnownColourKeysGiveAColour() {
        assertFalse(VerbaWallpaperKeys.isShown("none"))
        assertFalse(VerbaWallpaperKeys.isShown(null))
        assertTrue(VerbaWallpaperKeys.isShown("dots"))
        assertNull(VerbaWallpaperKeys.hexOf("sand", null))
    }
}
