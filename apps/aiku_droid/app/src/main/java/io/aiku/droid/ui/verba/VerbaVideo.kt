package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaVideoTile(file: VerbaFile, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val client = LocalVerbaClient.current
    val opener = rememberFileOpener()
    val isOpening = opener.openingKey == file.id

    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = modifier
            .width(220.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(colors.surfaceMuted)
            .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_play_video)) {
                opener.open(file.id, "verba", file.name, download = { target -> client.download(file.url, target) })
            }
            .padding(12.dp),
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(width = 196.dp, height = 110.dp)
                .clip(RoundedCornerShape(8.dp))
                .background(colors.background),
        ) {
            if (isOpening) {
                CircularProgressIndicator(color = colors.link, strokeWidth = 3.dp, modifier = Modifier.size(32.dp))
            } else {
                Box(contentAlignment = Alignment.Center, modifier = Modifier.size(48.dp).clip(CircleShape).background(colors.soft)) {
                    Icon(painter = painterResource(R.drawable.ic_verba_play), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(28.dp))
                }
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(text = stringResource(R.string.verba_video), fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.link)
            Text(text = file.name, fontSize = 13.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
        }
        file.size?.let { Text(text = readableSize(it), fontSize = 11.sp, color = colors.textSecondary) }
    }
}
