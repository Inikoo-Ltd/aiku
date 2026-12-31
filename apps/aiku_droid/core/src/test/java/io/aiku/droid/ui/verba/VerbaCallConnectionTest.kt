package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaJson
import livekit.org.webrtc.RTCStats
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.ZoneOffset
import java.util.Locale

class VerbaCallConnectionTest {

    private fun report(vararg stats: RTCStats) = stats.associateBy { it.id }

    private fun stat(type: String, id: String, vararg members: Pair<String, Any>) = RTCStats(0L, type, id, mapOf(*members))

    @Test
    fun `the numbers are the same as on the iPhone`() {
        val connection = VerbaCallConnection.to("wss://calls.aiku.io:7880/rtc")
            .with(VerbaConnectionReading(roundTripSeconds = 0.04, packetsSent = 100, packetsLost = 0, jitterSeconds = 0.0123), atMillis = 1_000)
            .with(VerbaConnectionReading(roundTripSeconds = 0.06, packetsSent = 190, packetsLost = 10), atMillis = 3_000)

        assertEquals("calls.aiku.io", connection.server)
        assertEquals(60, connection.lastPing)
        assertEquals(50, connection.averagePing)
        assertEquals(10.0, connection.packetLoss)
        assertEquals(12, connection.jitterMs)
        assertEquals(100, connection.chartTop)
        assertEquals(listOf(VerbaPing(40, 1_000), VerbaPing(60, 3_000)), connection.chartPings)
    }

    @Test
    fun `a microphone sent anew starts counting again without negative loss`() {
        val connection = VerbaCallConnection.to("wss://calls.aiku.io")
            .with(VerbaConnectionReading(packetsSent = 90, packetsLost = 10), atMillis = 1_000)
            .with(VerbaConnectionReading(packetsSent = 5, packetsLost = 0), atMillis = 3_000)
            .with(VerbaConnectionReading(packetsSent = 105, packetsLost = 0), atMillis = 5_000)

        assertEquals(0.0, connection.packetLoss)
        assertNull(connection.lastPing)
    }

    @Test
    fun `the chart keeps the last two minutes and grows with a high ping`() {
        val connection = (1..200).fold(VerbaCallConnection.to("wss://calls.aiku.io")) { current, index ->
            current.with(VerbaConnectionReading(roundTripSeconds = if (index == 200) 0.32 else 0.05), atMillis = index * 2_000L)
        }

        assertEquals(150, connection.pings.size)
        assertEquals(60, connection.chartPings.size)
        assertEquals(320, connection.chartTop)
    }

    @Test
    fun `the reading comes from my own voice, and the ping from the connection while nothing is spoken`() {
        val transport = arrayOf(
            stat("transport", "T01", "selectedCandidatePairId" to "CP1"),
            stat("candidate-pair", "CP1", "currentRoundTripTime" to 0.08),
        )
        val speaking = report(
            stat("outbound-rtp", "OA", "kind" to "audio", "packetsSent" to 500L),
            stat("outbound-rtp", "OV", "kind" to "video", "packetsSent" to 9_000L),
            stat("remote-inbound-rtp", "RA", "kind" to "audio", "packetsLost" to 4, "jitter" to 0.01, "roundTripTime" to 0.05),
            stat("remote-inbound-rtp", "RV", "kind" to "video", "packetsLost" to 70, "jitter" to 0.09, "roundTripTime" to 0.5),
            *transport,
        )

        assertEquals(VerbaConnectionReading(roundTripSeconds = 0.05, packetsSent = 500, packetsLost = 4, jitterSeconds = 0.01), VerbaCallConnection.readingOf(speaking))
        assertEquals(VerbaConnectionReading(roundTripSeconds = 0.08), VerbaCallConnection.readingOf(report(*transport)))
        assertNull(VerbaCallConnection.readingOf(emptyMap()))
    }

    @Test
    fun `a pasted meeting link gives its code`() {
        val code = "AbCdEfGhIjKlMnOpQrStUvWx"

        listOf(
            "https://app.aiku.io/meet/$code",
            "  https://app.aiku.io/meet/$code?from=mail \n",
            "app.aiku.io/meet/$code/",
            "Join us: https://app.aiku.io/meet/$code.",
            " $code ",
        ).forEach { assertEquals(it, code, VerbaLinks.meetingCodeIn(it)) }
        listOf("", "https://app.aiku.io/meet/", "https://app.aiku.io/meet/${code}Y", "https://app.aiku.io/vx/calls", "${code}Y").forEach { assertNull(it, VerbaLinks.meetingCodeIn(it)) }
    }

    @Test
    fun `call back rings with the same kind of call, a shared screen as voice, and never during a call`() {
        val page = VerbaJson.json.decodeFromString<VerbaCallPage>(
            """{"data":[
                {"ulid":"A","who":"Vika","kind":"video","can_call_back":true,"conversation_ulid":"C1"},
                {"ulid":"B","who":"Vika","kind":"screen","can_call_back":true,"conversation_ulid":"C1"},
                {"ulid":"C","who":"Vika","kind":"voice","can_call_back":false,"conversation_ulid":"C1"},
                {"ulid":"D","who":"Meeting","kind":"video","can_call_back":true,"conversation_ulid":null}
            ]}""",
        ).data

        assertEquals(
            listOf(VerbaCallBack("C1", isVideo = true), VerbaCallBack("C1", isVideo = false), null, null),
            page.map { VerbaCallBack.of(it, isInCall = false) },
        )
        assertTrue(page.all { VerbaCallBack.of(it, isInCall = true) == null })
    }

    @Test
    fun `a summary says who could not be recorded and until when the audio is kept`() {
        val recordings = VerbaJson.json.decodeFromString<VerbaCallSummary>(
            """{"call":{"ulid":"A"},"recordings":[
                {"ulid":"R1","status":"done","audio":"kept","audio_url":"/vx/calls/recordings/R1/audio","delete_audio_at":"2027-01-30T08:05:00Z","missing_speakers":["Vika"]},
                {"ulid":"R2","status":"done","audio":"deleted","audio_url":null,"delete_audio_at":null,"missing_speakers":[]}
            ]}""",
        ).recordings

        assertEquals(listOf("Vika"), recordings[0].missingSpeakers)
        assertEquals("30 Jan 2027, 08:05", VerbaTime.momentLabel(recordings[0].deleteAudioAt, ZoneOffset.UTC, Locale.ENGLISH))
        assertTrue(recordings[1].isAudioDeleted)
        assertNull(recordings[1].keptAudioUrl)
        assertNull(VerbaTime.momentLabel(recordings[1].deleteAudioAt))
    }
}
