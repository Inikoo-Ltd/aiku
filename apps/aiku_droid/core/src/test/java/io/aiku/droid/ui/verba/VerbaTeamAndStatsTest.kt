package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaTeam
import io.aiku.droid.data.api.VerbaTeamToggle
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDate

class VerbaTeamAndStatsTest {

    @Test
    fun `chat stats are read with the busiest day, the longest burst and who writes most`() {
        val stats = VerbaJson.json.decodeFromString<VerbaChatStats>(
            """
            {"range":"30d","timezone":"Europe/London","from":"2026-11-18","to":"2026-12-17","messages":412,"words":3170,"people":6,
             "active_days":21,"busiest_day":{"day":"2026-12-02","messages":58,"words":410},"streak":4,"best_streak":9,
             "longest_burst":{"messages":23,"minutes":17,"started_at":"2026-12-02T10:04:00+00:00"},
             "days":[{"day":"2026-12-02","messages":58,"words":410}],"hours":[[3,10,58]],
             "top_people":[{"name":"Sarah","avatar":null,"messages":120,"words":900},{"name":"Tom","avatar":{"original":"/a.jpg"},"messages":30,"words":200}]}
            """.trimIndent(),
        )

        assertEquals(412, stats.messages)
        assertEquals(3170, stats.words)
        assertEquals(21, stats.activeDays)
        assertEquals(9, stats.bestStreak)
        assertEquals(LocalDate.of(2026, 12, 2), VerbaStatsRules.busiestDayOf(stats))
        assertEquals(23, VerbaStatsRules.shownBurstOf(stats)?.messages)
        assertFalse(VerbaStatsRules.isUnderAMinute(stats.longestBurst!!))
        assertEquals(listOf("Sarah", "Tom"), stats.topPeople.map { it.name })
        assertEquals(1f, VerbaStatsRules.shareOf(stats.topPeople[0], stats.topPeople))
        assertEquals(0.25f, VerbaStatsRules.shareOf(stats.topPeople[1], stats.topPeople))
    }

    @Test
    fun `a quiet period has no busiest day or burst and counts as empty`() {
        val stats = VerbaJson.json.decodeFromString<VerbaChatStats>(
            """{"messages":0,"words":0,"people":0,"active_days":0,"busiest_day":null,"streak":0,"best_streak":0,"longest_burst":null,"top_people":[]}""",
        )

        assertTrue(VerbaStatsRules.isEmpty(stats))
        assertNull(VerbaStatsRules.busiestDayOf(stats))
        assertNull(VerbaStatsRules.shownBurstOf(stats))
        assertTrue(VerbaStatsRules.isUnderAMinute(VerbaStatsBurst(messages = 3, minutes = 0)))
    }

    @Test
    fun `the stats ranges are the ones aiku accepts`() {
        assertEquals(listOf("7d", "30d", "all"), VerbaStatsRange.entries.map { it.key })
    }

    @Test
    fun `a team room is read with its votes, options and what the person may do`() {
        val room = VerbaJson.json.decodeFromString<VerbaTeamRoom>(
            """
            {"positions":["Picker"],"is_group_wide":true,"week":{"messages":12,"people":3},"organisations":[],"crest_icons":["box"],
             "can_propose":{"name":false,"crest":true},
             "referendums":[
               {"id":7,"kind":"name","organisation":null,"proposer":"Sarah","phase":"voting",
                "proposals_close_at":"2026-12-16T10:00:00+00:00","votes_close_at":"2026-12-17T10:00:00+00:00",
                "outcome":null,"winning_option_id":null,"may_vote":true,"can_add_option":false,"my_option_id":21,
                "options":[{"id":20,"is_keep":true,"name":null,"region":null,"crest":{},"logo":null,"votes":1},
                           {"id":21,"is_keep":false,"name":"Night Owls","region":null,"crest":{},"logo":null,"votes":3}]},
               {"id":8,"kind":"crest","organisation":null,"proposer":"Tom","phase":"options",
                "proposals_close_at":"2026-12-18T10:00:00+00:00","votes_close_at":"2026-12-19T10:00:00+00:00",
                "outcome":null,"winning_option_id":null,"may_vote":false,"can_add_option":false,"my_option_id":null,
                "options":[{"id":30,"is_keep":false,"name":null,"region":null,"crest":{"colour":"#ff8800","icon":"box","initials":"NO"},"logo":null,"votes":0}]},
               {"id":9,"kind":"independence","organisation":"AW Gifts","proposer":"Ana","phase":"options",
                "proposals_close_at":"2026-12-18T10:00:00+00:00","votes_close_at":"2026-12-19T10:00:00+00:00",
                "outcome":null,"winning_option_id":null,"may_vote":true,"can_add_option":true,"my_option_id":null,"options":[]}
             ]}
            """.trimIndent(),
        )

        assertFalse(room.canProposeName)
        val (name, crest, independence) = room.referendums
        assertTrue(VerbaTeamVotes.canVote(name))
        assertTrue(VerbaTeamVotes.showsCounts(name))
        assertTrue(VerbaTeamVotes.isMyVote(name, name.options[1]))
        assertEquals("Night Owls", VerbaTeamVotes.labelOf(name.options[1]))
        assertNull(VerbaTeamVotes.labelOf(name.options[0]))
        assertFalse(VerbaTeamVotes.canSuggest(name))

        assertTrue(VerbaTeamVotes.isClosedToMe(crest))
        assertFalse(VerbaTeamVotes.showsCounts(crest))
        assertTrue(VerbaTeamVotes.showsCrest(crest, crest.options[0]))
        assertEquals("NO", crest.options[0].asTeam.crestOrNull?.initials)

        assertTrue(VerbaTeamVotes.canSuggest(independence))
        assertEquals("region", VerbaTeamVotes.suggestionField(independence))
        assertEquals(VerbaTeamVotes.REGION_MAX_LENGTH, VerbaTeamVotes.suggestionMaxLength(independence))
        assertEquals("name", VerbaTeamVotes.suggestionField(name))
        assertEquals(VerbaTeamVotes.NAME_MAX_LENGTH, VerbaTeamVotes.suggestionMaxLength(name))
    }

    @Test
    fun `a decided vote names its winner and never offers voting`() {
        val vote = VerbaJson.json.decodeFromString<VerbaTeamVote>(
            """{"id":3,"kind":"name","phase":"decided","outcome":"changed","winning_option_id":5,"may_vote":true,"options":[{"id":5,"name":"Owls","votes":4}]}""",
        )

        assertTrue(VerbaTeamVotes.isWinner(vote, vote.options[0]))
        assertFalse(VerbaTeamVotes.canVote(vote))
        assertTrue(VerbaTeamVotes.showsCounts(vote))
    }

    @Test
    fun `the team toggle answer and my team follow in_team`() {
        assertTrue(VerbaJson.json.decodeFromString<VerbaTeamToggle>("""{"in_team":true}""").isInTeam)
        assertFalse(VerbaJson.json.decodeFromString<VerbaTeamToggle>("""{"in_team":false}""").isInTeam)

        val coworkers = listOf(VerbaCoworker(id = 1, name = "Sarah", isInTeam = true), VerbaCoworker(id = 2, name = "Tom"))
        val changed = VerbaPeopleRules.withTeamMember(coworkers, userId = 2, isInTeam = true)

        assertEquals(listOf(1L), VerbaPeopleRules.myTeam(coworkers).map { it.id })
        assertEquals(listOf(1L, 2L), VerbaPeopleRules.myTeam(changed).map { it.id })
        assertEquals(listOf(2L), VerbaPeopleRules.myTeam(VerbaPeopleRules.withTeamMember(changed, userId = 1, isInTeam = false)).map { it.id })
    }

    @Test
    fun `starting a group chat reuses the unnamed group of exactly those people`() {
        val me = 1L
        val group = VerbaConversation(ulid = "G1", type = "group", participants = listOf(VerbaParticipant(1), VerbaParticipant(2), VerbaParticipant(3)))
        val named = group.copy(ulid = "G2", name = "Returns")
        val team = group.copy(ulid = "G3", team = VerbaTeam())
        val left = group.copy(ulid = "G4", myLeftAt = "2026-12-01T10:00:00Z")
        val direct = VerbaConversation(ulid = "D1", type = "dm", participants = listOf(VerbaParticipant(1), VerbaParticipant(2)))

        assertEquals("G1", VerbaPeopleRules.existingGroup(listOf(named, team, left, group), setOf(2, 3), me)?.ulid)
        assertNull(VerbaPeopleRules.existingGroup(listOf(named, team, left), setOf(2, 3), me))
        assertNull(VerbaPeopleRules.existingGroup(listOf(group), setOf(2), me))
        assertEquals("D1", VerbaPeopleRules.existingDirect(listOf(group, direct), userId = 2, myId = me)?.ulid)
    }

    @Test
    fun `picking a person twice takes them out and an unnamed group is titled by its people`() {
        val picked = VerbaPeopleRules.picked(VerbaPeopleRules.picked(emptyList(), 4), 9)

        assertEquals(listOf(4L, 9L), picked)
        assertEquals(listOf(9L), VerbaPeopleRules.picked(picked, 4))
        assertEquals("Sarah, Tom", VerbaPeopleRules.groupTitle(listOf("Sarah", "", "Tom")))
        assertTrue(VerbaPeopleRules.isUnnamedGroup(VerbaConversation(ulid = "G", type = "group")))
        assertFalse(VerbaPeopleRules.isUnnamedGroup(VerbaConversation(ulid = "O", type = "group", contextType = "Order")))
    }

    @Test
    fun `messages per day fill whole weeks from Monday and days without messages count as none`() {
        val stats = VerbaJson.json.decodeFromString<VerbaChatStats>(
            """{"messages":9,"from":"2026-12-02","to":"2026-12-08","days":[{"day":"2026-12-02","messages":8,"words":40},{"day":"2026-12-07","messages":1}]}""",
        )
        val heat = VerbaStatsHeat.perDay(stats)!!

        assertEquals(2, heat.columns)
        assertEquals(7, heat.counts.size)
        assertEquals(VerbaHeatCell(column = 0, row = 2), heat.busiest)
        assertEquals(4, heat.levelOf(VerbaHeatCell(0, 2)))
        assertEquals(1, heat.levelOf(VerbaHeatCell(1, 0)))
        assertEquals(0, heat.levelOf(VerbaHeatCell(1, 1)))
        assertNull(heat.levelOf(VerbaHeatCell(0, 0)))
        assertEquals(LocalDate.of(2026, 12, 7), VerbaStatsHeat.dayAt(VerbaHeatCell(1, 0), VerbaStatsHeat.firstDayOf(stats)!!))
    }

    @Test
    fun `all time shows the last 26 weeks`() {
        val stats = VerbaChatStats(messages = 1, from = "2024-01-01", to = "2026-12-31")

        assertEquals(LocalDate.of(2026, 7, 3), VerbaStatsHeat.firstDayOf(stats))
        assertEquals(182, VerbaStatsHeat.perDay(stats)!!.counts.size)
        assertNull(VerbaStatsHeat.perDay(VerbaChatStats(messages = 1)))
    }

    @Test
    fun `messages per hour are read as weekday, hour and count`() {
        val stats = VerbaJson.json.decodeFromString<VerbaChatStats>("""{"messages":15,"hours":[[1,9,12],[7,23,3],[8,1,5],[2]]}""")
        val heat = VerbaStatsHeat.perHour(stats)

        assertEquals(168, heat.counts.size)
        assertEquals(12, heat.most)
        assertEquals(VerbaHeatCell(column = 9, row = 0), heat.busiest)
        assertEquals(1, heat.levelOf(VerbaHeatCell(column = 23, row = 6)))
        assertNull(VerbaStatsHeat.perHour(VerbaChatStats()).busiest)
    }

    @Test
    fun `the desks say who Aiku is for Ask Aiku`() {
        assertEquals(41L, VerbaJson.json.decodeFromString<VerbaSlackDesks>("""{"aiku_user_id":41}""").aikuUserId)
        assertNull(VerbaJson.json.decodeFromString<VerbaSlackDesks>("""{"aiku_user_id":null}""").aikuUserId)
    }
}
