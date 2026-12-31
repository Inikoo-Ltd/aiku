package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaLookStored
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaWallpaperCatalogue
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaHubSectionsTest {

    private fun desk(json: String): VerbaSlackChannel = VerbaJson.json.decodeFromString(json)

    private fun chat(ulid: String): VerbaConversation = VerbaJson.json.decodeFromString("""{"ulid":"$ulid"}""")

    @Test
    fun starredDesksGetTheirOwnGroupAndLeaveTheOthers() {
        val desks = listOf(
            desk("""{"id":1,"name":"starred-public","is_joined":false}"""),
            desk("""{"id":2,"name":"joined","is_joined":true}"""),
            desk("""{"id":3,"name":"public","is_joined":false}"""),
            desk("""{"id":4,"name":"private","is_private":true}"""),
            desk("""{"id":5,"name":"old","is_joined":true,"is_archived":true}"""),
            desk("""{"id":6,"name":"starred-old","is_archived":true}"""),
        )
        val teams = listOf(chat("TEAMA"), chat("TEAMB"))
        val starred = setOf(desks[0].starKey, desks[5].starKey, teams[1].starKey)

        val groups = VerbaDeskGroups.of(teams = teams, uncategorised = VerbaChatGroup(listOf(chat("KEPT")), desks), starred = starred)

        assertEquals(listOf("TEAMA"), groups.teams.conversations.map { it.ulid })
        assertEquals(listOf("TEAMB"), groups.starred.conversations.map { it.ulid })
        assertEquals(listOf(1L, 6L), groups.starred.channels.map { it.id })
        assertEquals(listOf("KEPT"), groups.joined.conversations.map { it.ulid })
        assertEquals(listOf(2L, 4L), groups.joined.channels.map { it.id })
        assertEquals(listOf(3L), groups.public.channels.map { it.id })
        assertEquals(listOf(5L), groups.archived.channels.map { it.id })
    }

    @Test
    fun withoutAStarThereIsNoStarredGroup() {
        val groups = VerbaDeskGroups.of(teams = listOf(chat("TEAM")), uncategorised = VerbaChatGroup(channels = listOf(desk("""{"id":1,"is_joined":true}"""))), starred = emptySet())

        assertTrue(groups.starred.isEmpty)
        assertFalse(groups.teams.isEmpty)
        assertFalse(groups.joined.isEmpty)
    }

    @Test
    fun everyGroupStartsOpenExceptArchivedAndEachSectionFoldsOnItsOwn() {
        assertFalse(VerbaFoldRules.isFolded(emptySet(), "desks", VerbaFoldRules.JOINED))
        assertTrue(VerbaFoldRules.isFolded(emptySet(), "desks", VerbaFoldRules.ARCHIVED))

        val changed = VerbaFoldRules.toggled(VerbaFoldRules.toggled(emptySet(), "desks", VerbaFoldRules.STARRED), "desks", VerbaFoldRules.ARCHIVED)

        assertTrue(VerbaFoldRules.isFolded(changed, "desks", VerbaFoldRules.STARRED))
        assertFalse(VerbaFoldRules.isFolded(changed, "desks", VerbaFoldRules.ARCHIVED))
        assertFalse(VerbaFoldRules.isFolded(changed, "verbs", VerbaFoldRules.STARRED))
        assertEquals(emptySet<String>(), VerbaFoldRules.toggled(VerbaFoldRules.toggled(changed, "desks", VerbaFoldRules.STARRED), "desks", VerbaFoldRules.ARCHIVED))
    }

    @Test
    fun linksOpenTheChatTheSlackChannelOrTheCallSummary() {
        assertEquals(
            VerbaLinkTarget.Chat(ulid = "01JD5Z7Q8XK3M4N5P6R7S8T9V0", messageId = 42),
            VerbaLinks.targetOf("https://app.aiku.io/vx/c/01JD5Z7Q8XK3M4N5P6R7S8T9V0?message=42"),
        )
        assertEquals(
            VerbaLinkTarget.Chat(ulid = "01JD5Z7Q8XK3M4N5P6R7S8T9V0"),
            VerbaLinks.targetOf("https://app.aiku.io/vx/groups/c/01JD5Z7Q8XK3M4N5P6R7S8T9V0"),
        )
        assertEquals(VerbaLinkTarget.Slack(channelId = 17, ts = "1733212800.000100"), VerbaLinks.targetOf("https://app.aiku.io/vx/slack/17?around=1733212800.000100"))
        assertEquals(VerbaLinkTarget.Slack(channelId = 9), VerbaLinks.targetOf("https://app.aiku.io/vx/d/slack/9"))
        assertEquals(VerbaLinkTarget.CallSummary(callUlid = "01JD5Z7Q8XK3M4N5P6R7S8T9V1"), VerbaLinks.targetOf("https://app.aiku.io/vx/calls?summary=01JD5Z7Q8XK3M4N5P6R7S8T9V1"))
        assertNull(VerbaLinks.targetOf("https://example.com/somewhere"))
        assertNull(VerbaLinks.targetOf(null))
    }

    @Test
    fun homeSplitsHighlightsFromCelebrationsAndKeepsPeopleOnce() {
        val home = VerbaJson.json.decodeFromString<VerbaHome>(
            """
            {"stories":[
              {"id":1,"category":"announcement","headline":"New picking trolleys","image":{"original":"https://media/1.jpg"}},
              {"id":2,"category":"celebration","headline":"Priya Shah · 5 years with us","image":null},
              {"id":3,"category":"ops","headline":"DPD at 15:30","image":"https://files/3.png"}
            ],
            "people":[{"conversation_ulid":"A","user_id":5,"name":"Maria"},{"conversation_ulid":"B","user_id":6,"name":"Tom"}],
            "starred":[{"conversation_ulid":"B","user_id":6,"name":"Tom"}]}
            """.trimIndent(),
        )

        assertEquals(listOf(1L, 3L), home.highlights.map { it.id })
        assertEquals(listOf(2L), home.celebrations.map { it.id })
        assertEquals(listOf("announcement", "ops"), home.categories)
        assertEquals(listOf(6L, 5L), home.starredAndRecent.map { it.userId })
        assertEquals("https://media/1.jpg", home.stories[0].imageUrl)
        assertEquals("https://files/3.png", home.stories[2].imageUrl)
        assertNull(home.stories[1].imageUrl)
    }

    @Test
    fun celebrationsFindThePersonByName() {
        val story = VerbaStory(id = 2, category = VerbaStory.CELEBRATION, headline = "Priya Shah · 5 years with us")
        assertEquals(7L, celebratedPerson(story, listOf(3L to "Tom Novak", 7L to "Priya Shah")))
        assertEquals(7L, celebratedPerson(story.copy(headline = "Happy birthday Priya!"), listOf(7L to "Priya Shah")))
        assertNull(celebratedPerson(story, listOf(3L to "Tom Novak")))
    }

    @Test
    fun activityItemsAreReadOneByOneOrAllTogether() {
        val page = VerbaJson.json.decodeFromString<VerbaActivityPage>(
            """
            {"items":[
              {"key":"mention-verba-1","kind":"mention","is_unread":true,"read_key":"mention-verba-1","who":"Tom","where":"dispatch","text":"@Alex"},
              {"key":"summary-4","kind":"summary","is_unread":true,"read_key":"summary-summary-4","who":"Stand-up"}
            ],"next_before":"2026-12-01T10:00:00.000000+00:00"}
            """.trimIndent(),
        )

        assertEquals(2, page.items.count { it.isUnread })
        assertTrue(page.items[1].isSummary)
        assertEquals(listOf(false, true), page.items.markedRead("mention-verba-1").map { it.isUnread })
        assertTrue(page.items.allRead().none { it.isUnread })
        assertEquals(2, mergeActivity(page.items, page.items.take(1)).size)
    }

    @Test
    fun callRowsTellLiveMissedAndVideo() {
        val calls = VerbaJson.json.decodeFromString<VerbaCallPage>(
            """
            {"data":[
              {"ulid":"C1","direction":"incoming","who":"Tom","kind":"voice","status":"missed","started_at":"2026-12-04T09:05:00Z"},
              {"ulid":"C2","direction":"outgoing","who":"Priya","kind":"video","status":"answered","duration_seconds":240,"summary":"unread"}
            ],"meta":{"current_page":1,"last_page":3}}
            """.trimIndent(),
        )

        assertTrue(calls.data[0].isMissed)
        assertFalse(calls.data[0].isVideo)
        assertTrue(calls.data[1].isVideo && calls.data[1].isOutgoing)
        assertEquals(3, calls.meta.lastPage)
        assertEquals("4:05", formatClockSeconds(245))
    }

    @Test
    fun recordingSummaryReadsTextDecisionsAndActions() {
        val summary = VerbaJson.json.decodeFromString<VerbaCallSummary>(
            """
            {"call":{"ulid":"C2","title":"Priya Shah","kind":"voice"},
             "recordings":[{"ulid":"R1","status":"done","summary":{"summary":"Agreed the rota","decisions":["Bay 4"],"action_items":["Wrap pallets"]},
               "transcript":[{"at":3,"speaker":"Priya","text":"Hello"}]}]}
            """.trimIndent(),
        )

        val recording = summary.recordings.single()
        assertEquals("Agreed the rota", recording.summaryText)
        assertEquals(listOf("Bay 4"), recording.decisions)
        assertEquals(listOf("Wrap pallets"), recording.actionItems)
        assertEquals("Priya", recording.transcript.single().speaker)
    }

    @Test
    fun translationsShowByDefaultWhenAutoTranslateIsOnAndEachMessageCanFlipBack() {
        val flipped = VerbaChatUiState(flippedTranslationIds = setOf(7L))

        assertTrue(flipped.isShowingTranslation(messageId = 8, isAutoTranslate = true))
        assertFalse(flipped.isShowingTranslation(messageId = 7, isAutoTranslate = true))
        assertFalse(flipped.isShowingTranslation(messageId = 8, isAutoTranslate = false))
        assertTrue(flipped.isShowingTranslation(messageId = 7, isAutoTranslate = false))
        assertTrue(VerbaJson.json.decodeFromString<VerbaSettings>("""{"chat_auto_translate":true,"wallpaper":{"stored":{}}}""").isAutoTranslate)
        assertFalse(VerbaJson.json.decodeFromString<VerbaSettings>("""{"chat_auto_translate":false,"wallpaper":{"stored":{}}}""").isAutoTranslate)
    }

    @Test
    fun thePersonalNotesDeskIsKeptApartFromTheOtherDirectDesks() {
        val desks = VerbaJson.json.decodeFromString<VerbaSlackDesks>(
            """
            {"slack_direct_channels":[
              {"id":31,"name":"Ana","direct_type":"im","other_user_id":42,"is_notes":true},
              {"id":32,"name":"Priya","direct_type":"im","other_user_id":43,"is_notes":false},
              {"id":33,"name":"Ana, Priya","direct_type":"mpim"}
            ]}
            """.trimIndent(),
        )

        assertEquals(31L, desks.personalNotes?.id)
        assertEquals(listOf(32L, 33L), desks.directsWithoutNotes.map { it.id })
        assertNull(VerbaSlackDesks().personalNotes)
    }

    @Test
    fun settingsChangesUseTheKeysTheServerAccepts() {
        assertEquals("bubbles", VerbaSettingsChanges.look("style", "bubbles")["chat_wallpaper"]!!.jsonObject["style"]!!.jsonPrimitive.content)
        assertEquals("false", VerbaSettingsChanges.push("group", false)["chat_push"]!!.jsonObject["group"]!!.jsonPrimitive.content)
        assertEquals("polish", VerbaSettingsChanges.polish("polish")["verba_polish_button"]!!.jsonPrimitive.content)
        assertEquals("false", VerbaSettingsChanges.autoTranslate(false)["chat_auto_translate"]!!.jsonPrimitive.content)
        assertEquals("#dcfce7", VerbaSettingsChanges.normalisedHex(" DCFCE7 "))
        assertEquals("#334155", VerbaSettingsChanges.normalisedHex("#334155"))
        assertNull(VerbaSettingsChanges.normalisedHex("#33415"))

        val settings = VerbaSettings(wallpaper = VerbaWallpaperCatalogue(stored = VerbaLookStored()))
        val changed = VerbaSettingsChanges.withLook(settings) { it.copy(style = "bubbles", ownSide = "right") }
        assertTrue(changed.isBubbles)
        assertTrue(changed.isOwnOnRight)
    }

    @Test
    fun searchResultsKeepTheirHighlightedPieces() {
        val page = VerbaJson.json.decodeFromString<VerbaSearchPage>(
            """
            {"data":[{"id":8,"channel":{"id":3,"name":"dispatch"},"author":{"name":"Tom"},"segments":[{"text":"DPD ","hit":false},{"text":"collection","hit":true}],
              "url":"https://app.aiku.io/vx/slack/3?around=1.2"}],"next_cursor":null,"too_short":false}
            """.trimIndent(),
        )

        assertEquals(listOf(false, true), page.data.single().segments.map { it.hit })
        assertEquals(VerbaLinkTarget.Slack(3, ts = "1.2"), VerbaLinks.targetOf(page.data.single().url))
    }
}
