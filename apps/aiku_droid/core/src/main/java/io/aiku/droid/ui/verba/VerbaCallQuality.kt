package io.aiku.droid.ui.verba

import android.os.SystemClock
import io.livekit.android.room.Room
import io.livekit.android.room.participant.ConnectionQuality
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import livekit.org.webrtc.RTCStats
import livekit.org.webrtc.RTCStatsCollectorCallback
import livekit.org.webrtc.RTCStatsReport
import kotlin.coroutines.resume
import kotlin.math.max
import kotlin.math.roundToInt

@Serializable
data class VerbaCallQualitySample(
    val path: String? = null,
    val connection: String? = null,
    @SerialName("rtt_ms") val rttMs: Double? = null,
    @SerialName("loss_pct") val lossPct: Double? = null,
    @SerialName("jitter_ms") val jitterMs: Double? = null,
    @SerialName("sent_audio_kbps") val sentAudioKbps: Int? = null,
    @SerialName("sent_video_kbps") val sentVideoKbps: Int? = null,
    @SerialName("received_audio_kbps") val receivedAudioKbps: Int? = null,
    @SerialName("received_video_kbps") val receivedVideoKbps: Int? = null,
)

class VerbaCallQualitySampler {
    private class Reading(val atMillis: Long, val totals: Map<String, Double>)

    private var previous: Reading? = null

    suspend fun measure(room: Room): VerbaCallQualitySample? {
        if (room.state != Room.State.CONNECTED) {
            return null
        }
        val reports = coroutineScope {
            listOf(
                async { reportFrom(room::getPublisherRTCStats) },
                async { reportFrom(room::getSubscriberRTCStats) },
            ).awaitAll()
        }.map { it?.statsMap }
        return sampleOf(reports, room.localParticipant.connectionQuality, SystemClock.elapsedRealtime())
    }

    fun sampleOf(answers: List<Map<String, RTCStats>?>, connection: ConnectionQuality, atMillis: Long): VerbaCallQualitySample? {
        val reports = answers.filterNotNull()
        if (reports.size < answers.size || reports.all { it.isEmpty() }) {
            return null
        }
        val totals = mutableMapOf<String, Double>()
        fun add(key: String, value: Double?) {
            totals[key] = (totals[key] ?: 0.0) + (value ?: 0.0)
        }
        var jitterMs: Double? = null
        reports.fold(emptyMap<String, RTCStats>()) { merged, report -> merged + report }.values.forEach { stat ->
            val kind = stat.members["kind"]
            when (stat.type) {
                "outbound-rtp" -> add("sent_$kind", stat.number("bytesSent"))
                "inbound-rtp" -> {
                    add("received_$kind", stat.number("bytesReceived"))
                    add("lost", stat.number("packetsLost"))
                    add("packets", stat.number("packetsReceived"))
                    if (kind == "audio") {
                        stat.number("jitter")?.let { jitterMs = max(jitterMs ?: 0.0, it * 1000) }
                    }
                }
            }
        }

        val routes = reports.flatMap { report -> selectedPairs(report).map { pair -> pair to report[pair.members["localCandidateId"]] } }
        val earlier = previous?.takeIf { atMillis > it.atMillis }
        previous = Reading(atMillis, totals)

        fun delta(key: String): Double = max(0.0, (totals[key] ?: 0.0) - (earlier?.totals?.get(key) ?: 0.0))
        fun kbps(key: String): Int? = earlier?.let { (delta(key) * 8 / (atMillis - it.atMillis)).roundToInt() }
        val lost = delta("lost")
        val packets = lost + delta("packets")

        return VerbaCallQualitySample(
            path = routes.mapNotNull { (_, local) -> local?.let(::pathOf) }.maxByOrNull(PATHS::indexOf),
            connection = connection.name.lowercase(),
            rttMs = routes.mapNotNull { (pair, _) -> pair.number("currentRoundTripTime") }.maxOrNull()?.let { it * 1000 },
            lossPct = if (earlier != null && packets > 0) (lost / packets * 1000).roundToInt() / 10.0 else null,
            jitterMs = jitterMs,
            sentAudioKbps = kbps("sent_audio"),
            sentVideoKbps = kbps("sent_video"),
            receivedAudioKbps = kbps("received_audio"),
            receivedVideoKbps = kbps("received_video"),
        )
    }

    private fun selectedPairs(report: Map<String, RTCStats>): List<RTCStats> =
        report.values.filter { it.type == "transport" }.mapNotNull { report[it.members["selectedCandidatePairId"]] }

    private fun pathOf(candidate: RTCStats): String = when {
        candidate.members["candidateType"] == "relay" -> "relay"
        candidate.members["protocol"] == "tcp" -> "tcp"
        else -> "udp"
    }

    private fun RTCStats.number(name: String): Double? = (members[name] as? Number)?.toDouble()

    private suspend fun reportFrom(request: (RTCStatsCollectorCallback) -> Unit): RTCStatsReport? =
        withTimeoutOrNull(WAIT_MILLIS) {
            suspendCancellableCoroutine { continuation ->
                CoroutineScope(Dispatchers.IO).launch {
                    runCatching { request(RTCStatsCollectorCallback { continuation.resume(it) }) }.onFailure { continuation.resume(null) }
                }
            }
        }

    private companion object {
        const val WAIT_MILLIS = 2_000L
        val PATHS = listOf("udp", "tcp", "relay")
    }
}
