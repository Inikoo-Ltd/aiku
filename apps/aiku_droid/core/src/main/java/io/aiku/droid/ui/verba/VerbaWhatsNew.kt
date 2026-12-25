package io.aiku.droid.ui.verba

import androidx.annotation.StringRes
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

data class VerbaReleaseItem(@StringRes val title: Int, @StringRes val text: Int)

data class VerbaReleaseNote(
    val date: LocalDate,
    @StringRes val headline: Int,
    val highlights: List<Int>,
    val added: List<VerbaReleaseItem> = emptyList(),
) {
    val id: String get() = date.toString()
}

object VerbaReleases {
    val notes = listOf(
        VerbaReleaseNote(
            date = LocalDate.of(2026, 12, 25),
            headline = R.string.verba_release_follow,
            highlights = listOf(R.string.verba_release_follow_star, R.string.verba_release_follow_dot),
            added = listOf(
                VerbaReleaseItem(R.string.verba_release_follow_how, R.string.verba_release_follow_how_body),
                VerbaReleaseItem(R.string.verba_release_quiet_desks, R.string.verba_release_quiet_desks_body),
                VerbaReleaseItem(R.string.notes_title, R.string.verba_release_notes_body),
            ),
        ),
        VerbaReleaseNote(
            date = LocalDate.of(2026, 12, 7),
            headline = R.string.verba_release_languages,
            highlights = listOf(R.string.verba_release_languages_pick, R.string.verba_release_languages_dates),
            added = listOf(
                VerbaReleaseItem(R.string.verba_release_your_language, R.string.verba_release_your_language_body),
                VerbaReleaseItem(R.string.verba_release_dates, R.string.verba_release_dates_body),
            ),
        ),
        VerbaReleaseNote(
            date = LocalDate.of(2026, 12, 4),
            headline = R.string.verba_release_calls,
            highlights = listOf(R.string.verba_release_calls_meetings, R.string.verba_release_calls_summaries),
        ),
        VerbaReleaseNote(
            date = LocalDate.of(2026, 12, 1),
            headline = R.string.verba_release_first,
            highlights = listOf(R.string.verba_release_first_sections),
        ),
    )

    val latest: VerbaReleaseNote get() = notes.maxBy { it.date }

    val earlier: List<VerbaReleaseNote> get() = notes.filter { it != latest }.sortedByDescending { it.date }

    fun isUnseen(seenRelease: String?): Boolean = seenRelease != latest.id
}

@Composable
fun VerbaWhatsNewSheet(onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val memory = rememberVerbaPhoneMemory()
    var showsEarlier by remember { mutableStateOf(false) }
    val latest = VerbaReleases.latest
    LaunchedEffect(Unit) { memory.seenRelease = latest.id }

    AikuBottomSheet(title = stringResource(R.string.verba_whats_new), onDismiss = onDismiss) {
        Column(verticalArrangement = Arrangement.spacedBy(14.dp), modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp)) {
            VerbaReleaseBanner(note = latest)
            if (latest.added.isNotEmpty()) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(text = stringResource(R.string.verba_whats_new_added), fontSize = 13.sp, fontWeight = FontWeight.Black, color = colors.link)
                    Box(modifier = Modifier.weight(1f).height(1.dp).background(colors.border))
                }
                latest.added.forEach { item ->
                    val title = stringResource(item.title)
                    val text = stringResource(item.text)
                    Text(
                        text = buildAnnotatedString {
                            withStyle(SpanStyle(fontWeight = FontWeight.ExtraBold)) { append(title) }
                            append(" ")
                            append(text)
                        },
                        fontSize = 14.sp,
                        lineHeight = 20.sp,
                        color = colors.textSecondary,
                    )
                }
            }
            if (showsEarlier) {
                VerbaReleases.earlier.forEach { note ->
                    VerbaReleaseBanner(note = note)
                    note.highlights.forEach { line -> Text(text = "• ${stringResource(line)}", fontSize = 14.sp, color = colors.textSecondary) }
                }
            } else {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                    modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(8.dp)).background(colors.surfaceMuted).padding(12.dp),
                ) {
                    Text(text = stringResource(R.string.verba_whats_new_missed), fontSize = 13.sp, color = colors.textTertiary)
                    Text(
                        text = stringResource(R.string.verba_whats_new_earlier),
                        fontSize = 13.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = colors.link,
                        modifier = Modifier.clip(RoundedCornerShape(4.dp)).clickable(role = Role.Button) { showsEarlier = true }.padding(4.dp),
                    )
                }
            }
        }
    }
}

@Composable
private fun VerbaReleaseBanner(note: VerbaReleaseNote) {
    val theme = rememberVerbaSidebarTheme()
    val locale = LocalConfiguration.current.locales[0]
    val day = remember(note.date, locale) { note.date.format(DateTimeFormatter.ofLocalizedDate(FormatStyle.MEDIUM).withLocale(locale)) }
    Column(
        verticalArrangement = Arrangement.spacedBy(4.dp),
        modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(8.dp)).background(Color(theme.sidebar)).padding(16.dp),
    ) {
        Text(text = stringResource(note.headline), fontSize = 18.sp, fontWeight = FontWeight.Black, color = theme.ink)
        Text(text = day, fontSize = 12.sp, color = theme.softInk)
    }
}
