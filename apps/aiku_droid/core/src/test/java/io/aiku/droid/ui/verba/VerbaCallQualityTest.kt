package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaJson
import io.livekit.android.room.participant.ConnectionQuality
import kotlinx.serialization.encodeToString
import livekit.org.webrtc.RTCStats
import org.junit.Assert.assertEquals
import org.junit.Test

class VerbaCallQualityTest {

    private fun report(vararg stats: RTCStats) = stats.associateBy { it.id }

    private fun stat(type: String, id: String, vararg members: Pair<String, Any>) = RTCStats(0L, type, id, mapOf(*members))

    private fun publisher(audioBytes: Long, videoBytes: Long) = report(
        stat("outbound-rtp", "OA", "kind" to "audio", "bytesSent" to audioBytes),
        stat("outbound-rtp", "OV", "kind" to "video", "bytesSent" to videoBytes),
        stat("transport", "T01", "selectedCandidatePairId" to "CP1"),
        stat("candidate-pair", "CP1", "localCandidateId" to "L1", "currentRoundTripTime" to 0.04),
        stat("candidate-pair", "CP9", "localCandidateId" to "L1", "currentRoundTripTime" to 9.0, "nominated" to true),
        stat("local-candidate", "L1", "candidateType" to "host", "protocol" to "udp"),
    )

    private fun subscriber(audioBytes: Long, packets: Long, lost: Int) = report(
        stat("inbound-rtp", "IA", "kind" to "audio", "bytesReceived" to audioBytes, "packetsReceived" to packets, "packetsLost" to lost, "jitter" to 0.012),
        stat("transport", "T01", "selectedCandidatePairId" to "CP2"),
        stat("candidate-pair", "CP2", "localCandidateId" to "L2", "currentRoundTripTime" to 0.085),
        stat("local-candidate", "L2", "candidateType" to "relay", "protocol" to "udp"),
    )

    @Test
    fun `loss and bitrates are what changed since the previous ping, delay and path the worst of both connections`() {
        val sampler = VerbaCallQualitySampler()

        val first = sampler.sampleOf(listOf(publisher(1_000, 5_000), subscriber(2_000, 100, 50)), ConnectionQuality.GOOD, atMillis = 1_000)
        val second = sampler.sampleOf(listOf(publisher(81_000, 2_505_000), subscriber(102_000, 1_080, 70)), ConnectionQuality.POOR, atMillis = 21_000)

        assertEquals(VerbaCallQualitySample(path = "relay", connection = "good", rttMs = 85.0, jitterMs = 12.0), first)
        assertEquals("""{"path":"relay","connection":"poor","rtt_ms":85.0,"loss_pct":2.0,"jitter_ms":12.0,"sent_audio_kbps":32,"sent_video_kbps":1000,"received_audio_kbps":40,"received_video_kbps":0}""", VerbaJson.json.encodeToString(second))
    }

    @Test
    fun `someone leaving the call never gives negative figures`() {
        val sampler = VerbaCallQualitySampler()

        sampler.sampleOf(listOf(subscriber(900_000, 5_000, 40)), ConnectionQuality.GOOD, atMillis = 0)
        val sample = sampler.sampleOf(listOf(subscriber(1_000, 10, 0)), ConnectionQuality.GOOD, atMillis = 20_000)

        assertEquals(0, sample?.receivedAudioKbps)
        assertEquals(null, sample?.lossPct)
    }

    @Test
    fun `a connection that does not answer skips the sample and keeps the last totals`() {
        val sampler = VerbaCallQualitySampler()

        sampler.sampleOf(listOf(publisher(1_000, 5_000), subscriber(9_000_000, 5_000, 40)), ConnectionQuality.GOOD, atMillis = 0)
        val missed = sampler.sampleOf(listOf(publisher(41_000, 5_000), null), ConnectionQuality.GOOD, atMillis = 20_000)
        val next = sampler.sampleOf(listOf(publisher(81_000, 5_000), subscriber(9_200_000, 6_000, 40)), ConnectionQuality.GOOD, atMillis = 40_000)

        assertEquals(null, missed)
        assertEquals(40, next?.receivedAudioKbps)
        assertEquals(0.0, next?.lossPct)
    }
}
