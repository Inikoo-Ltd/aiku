package io.aiku.droid.ui.verba

import io.livekit.android.room.Room
import livekit.org.webrtc.RTCStats
import java.net.URI
import kotlin.math.max
import kotlin.math.roundToInt

data class VerbaPing(val ms: Int, val atMillis: Long)

data class VerbaConnectionReading(
    val roundTripSeconds: Double? = null,
    val packetsSent: Long = 0,
    val packetsLost: Long = 0,
    val jitterSeconds: Double? = null,
)

data class VerbaCallConnection(
    val server: String,
    val pings: List<VerbaPing> = emptyList(),
    val packetLoss: Double? = null,
    val jitterMs: Int? = null,
    private val packetsSent: Long = 0,
    private val packetsLost: Long = 0,
) {
    val lastPing: Int? get() = pings.lastOrNull()?.ms
    val averagePing: Int? get() = pings.takeIf { it.isNotEmpty() }?.map { it.ms }?.average()?.roundToInt()
    val chartPings: List<VerbaPing> get() = pings.takeLast(CHART_PINGS)
    val chartTop: Int get() = max(LOWEST_CHART_TOP, chartPings.maxOfOrNull { it.ms } ?: 0)

    fun with(reading: VerbaConnectionReading, atMillis: Long): VerbaCallConnection {
        val sentNow = max(0, reading.packetsSent - packetsSent)
        val lostNow = max(0, reading.packetsLost - packetsLost)
        val ping = reading.roundTripSeconds?.let { VerbaPing(ms = (it * MILLIS_IN_SECOND).roundToInt(), atMillis = atMillis) }
        return copy(
            pings = (pings + listOfNotNull(ping)).takeLast(KEPT_PINGS),
            packetLoss = if (sentNow > 0) (lostNow.toDouble() / (sentNow + lostNow) * PER_MILLE).roundToInt() / PER_CENT_STEP else packetLoss,
            jitterMs = reading.jitterSeconds?.let { (it * MILLIS_IN_SECOND).roundToInt() } ?: jitterMs,
            packetsSent = reading.packetsSent,
            packetsLost = reading.packetsLost,
        )
    }

    companion object {
        const val EVERY_MILLIS = 2_000L
        private const val KEPT_PINGS = 150
        private const val CHART_PINGS = 60
        private const val LOWEST_CHART_TOP = 100
        private const val MILLIS_IN_SECOND = 1_000
        private const val PER_MILLE = 1_000
        private const val PER_CENT_STEP = 10.0

        fun to(url: String): VerbaCallConnection =
            VerbaCallConnection(server = runCatching { URI(url).host }.getOrNull().orEmpty().ifBlank { url })

        suspend fun measure(room: Room): VerbaConnectionReading? =
            if (room.state == Room.State.CONNECTED) reportFrom(room::getPublisherRTCStats)?.let { readingOf(it.statsMap) } else null

        fun readingOf(report: Map<String, RTCStats>): VerbaConnectionReading? {
            val sent = report.values.filter { it.type == "outbound-rtp" && it.members["kind"] == "audio" }
            val heard = report.values.filter { it.type == "remote-inbound-rtp" && it.members["kind"] == "audio" }
            val roundTrip = heard.mapNotNull { it.number("roundTripTime") }.maxOrNull()
                ?: selectedPairs(report).mapNotNull { it.number("currentRoundTripTime") }.maxOrNull()
            if (roundTrip == null && sent.isEmpty()) {
                return null
            }
            return VerbaConnectionReading(
                roundTripSeconds = roundTrip,
                packetsSent = sent.sumOf { it.number("packetsSent")?.toLong() ?: 0L },
                packetsLost = heard.sumOf { it.number("packetsLost")?.toLong() ?: 0L },
                jitterSeconds = heard.mapNotNull { it.number("jitter") }.maxOrNull(),
            )
        }
    }
}
