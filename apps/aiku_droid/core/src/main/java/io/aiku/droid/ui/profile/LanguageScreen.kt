package io.aiku.droid.ui.profile

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.settings.AppLanguage
import io.aiku.droid.data.settings.AppLanguageSettings
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.theme.AikuDroidTheme
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun LanguageScreen(settings: AppLanguageSettings, onChoose: (AppLanguage) -> Unit) {
    val current by settings.current.collectAsStateWithLifecycle()

    LanguageList(current = current, onChoose = onChoose)
}

@Composable
private fun LanguageList(current: AppLanguage, onChoose: (AppLanguage) -> Unit) {
    val colors = LocalAikuColors.current

    Column(modifier = Modifier.fillMaxSize().background(colors.background)) {
        AppHeader(
            title = stringResource(R.string.profile_language),
            kicker = stringResource(R.string.profile_title),
        )
        Column(
            verticalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
                .verticalScroll(rememberScrollState())
                .navigationBarsPadding()
                .padding(16.dp),
        ) {
            Text(
                text = stringResource(R.string.profile_language_intro),
                fontSize = 13.sp,
                lineHeight = 19.sp,
                color = colors.textTertiary,
                modifier = Modifier.padding(horizontal = 4.dp),
            )
            LanguageOptions(current = current, onChoose = onChoose)
        }
    }
}

@Preview(heightDp = 1500)
@Composable
private fun LanguageScreenPreview() {
    AikuDroidTheme {
        LanguageList(current = AppLanguage.Slovak, onChoose = {})
    }
}
