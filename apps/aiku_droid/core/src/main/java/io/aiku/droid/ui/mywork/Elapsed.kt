package io.aiku.droid.ui.mywork

import androidx.compose.runtime.Composable
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import io.aiku.droid.R
import java.time.Duration
import java.time.Instant
import java.time.OffsetDateTime

private const val MINUTES_PER_HOUR = 60L
private const val MINUTES_PER_DAY = 24L * MINUTES_PER_HOUR

enum class ElapsedUnit { JustNow, Minutes, Hours, Days }

data class Elapsed(val unit: ElapsedUnit, val amount: Int)

fun elapsedSince(since: String?, now: Instant): Elapsed? {
    val text = since?.takeIf { it.isNotBlank() } ?: return null
    val start = runCatching { OffsetDateTime.parse(text).toInstant() }.getOrNull()
        ?: runCatching { Instant.parse(text) }.getOrNull()
        ?: return null
    val minutes = Duration.between(start, now).toMinutes()
    return when {
        minutes < 1 -> Elapsed(ElapsedUnit.JustNow, 0)
        minutes < MINUTES_PER_HOUR -> Elapsed(ElapsedUnit.Minutes, minutes.toInt())
        minutes < MINUTES_PER_DAY -> Elapsed(ElapsedUnit.Hours, (minutes / MINUTES_PER_HOUR).toInt())
        else -> Elapsed(ElapsedUnit.Days, (minutes / MINUTES_PER_DAY).toInt())
    }
}

@Composable
fun elapsedText(elapsed: Elapsed): String = when (elapsed.unit) {
    ElapsedUnit.JustNow -> stringResource(R.string.mywork_since_just_now)
    ElapsedUnit.Minutes -> pluralStringResource(R.plurals.mywork_since_minutes, elapsed.amount, elapsed.amount)
    ElapsedUnit.Hours -> pluralStringResource(R.plurals.mywork_since_hours, elapsed.amount, elapsed.amount)
    ElapsedUnit.Days -> pluralStringResource(R.plurals.mywork_since_days, elapsed.amount, elapsed.amount)
}
