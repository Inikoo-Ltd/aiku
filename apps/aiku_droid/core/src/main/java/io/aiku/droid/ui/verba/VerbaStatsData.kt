package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import java.time.LocalDate

@Serializable
data class VerbaStatsDay(val day: String? = null, val messages: Int = 0)

@Serializable
data class VerbaStatsBurst(val messages: Int = 0, val minutes: Int = 0)

@Serializable
data class VerbaStatsPerson(val name: String = "", val messages: Int = 0, val words: Int = 0)

@Serializable
data class VerbaChatStats(
    val messages: Int = 0,
    val words: Int = 0,
    val people: Int = 0,
    @SerialName("active_days") val activeDays: Int = 0,
    @SerialName("busiest_day") val busiestDay: VerbaStatsDay? = null,
    val streak: Int = 0,
    @SerialName("best_streak") val bestStreak: Int = 0,
    @SerialName("longest_burst") val longestBurst: VerbaStatsBurst? = null,
    @SerialName("top_people") val topPeople: List<VerbaStatsPerson> = emptyList(),
    val from: String? = null,
    val to: String? = null,
    val days: List<VerbaStatsDay> = emptyList(),
    val hours: List<List<Int>> = emptyList(),
)

enum class VerbaStatsRange(val key: String) {
    Week("7d"),
    Month("30d"),
    All("all"),
}

object VerbaStatsRules {
    fun isEmpty(stats: VerbaChatStats): Boolean = stats.messages == 0

    fun busiestDayOf(stats: VerbaChatStats): LocalDate? =
        dateOf(stats.busiestDay?.day)

    fun dateOf(day: String?): LocalDate? = day?.let { runCatching { LocalDate.parse(it.take(ISO_DAY_LENGTH)) }.getOrNull() }

    fun shownBurstOf(stats: VerbaChatStats): VerbaStatsBurst? = stats.longestBurst?.takeIf { it.messages > 0 }

    fun isUnderAMinute(burst: VerbaStatsBurst): Boolean = burst.minutes < 1

    fun shareOf(person: VerbaStatsPerson, people: List<VerbaStatsPerson>): Float {
        val most = people.maxOfOrNull { it.messages }?.coerceAtLeast(1) ?: 1
        return (person.messages.toFloat() / most).coerceIn(0f, 1f)
    }

    private const val ISO_DAY_LENGTH = 10
}

suspend fun VerbaClient.chatStats(conversationUlid: String?, slackChannelId: Long?, range: VerbaStatsRange): GoodsOutResult<VerbaChatStats> {
    val path = if (slackChannelId != null) "slack/$slackChannelId/stats" else "conversations/$conversationUlid/stats"
    return getAs(path, listOf("range" to range.key))
}
