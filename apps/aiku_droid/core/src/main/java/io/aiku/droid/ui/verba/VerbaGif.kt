package io.aiku.droid.ui.verba

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay
import kotlinx.serialization.Serializable

@Serializable
data class VerbaGif(val id: String = "", val preview: String? = null, val url: String = "", val width: Int = 0, val height: Int = 0)

@Serializable
data class VerbaGifPage(val data: List<VerbaGif> = emptyList())

suspend fun VerbaClient.searchGifs(query: String): GoodsOutResult<List<VerbaGif>> =
    getAs<VerbaGifPage>("gifs", listOfNotNull(query.trim().takeIf { it.isNotEmpty() }?.let { "q" to it })).map { page -> page.data.filter { it.url.isNotBlank() } }

@Composable
fun VerbaGifPicker(onPick: (String) -> Unit) {
    val colors = LocalAikuColors.current
    var isOpen by remember { mutableStateOf(false) }
    Box(
        modifier = Modifier
            .size(40.dp)
            .clip(RoundedCornerShape(20.dp))
            .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_gif_title)) { isOpen = true },
        contentAlignment = androidx.compose.ui.Alignment.Center,
    ) {
        Text(text = stringResource(R.string.verba_gif), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary)
    }
    if (isOpen) {
        VerbaGifSheet(
            onPick = { url ->
                isOpen = false
                onPick(url)
            },
            onDismiss = { isOpen = false },
        )
    }
}

@Composable
private fun VerbaGifSheet(onPick: (String) -> Unit, onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    var query by remember { mutableStateOf("") }
    var gifs by remember { mutableStateOf<List<VerbaGif>?>(null) }
    var hasFailed by remember { mutableStateOf(false) }

    LaunchedEffect(query) {
        delay(SEARCH_DEBOUNCE_MILLIS)
        when (val result = client.searchGifs(query)) {
            is GoodsOutResult.Loaded -> {
                gifs = result.value
                hasFailed = false
            }
            else -> hasFailed = true
        }
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_gif_title),
        onDismiss = onDismiss,
        pinnedTop = { SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_gif_search)) },
    ) {
        val shown = gifs
        when {
            hasFailed && shown.isNullOrEmpty() -> Text(text = stringResource(R.string.verba_gif_failed), color = colors.textSecondary, modifier = Modifier.padding(vertical = 16.dp))
            shown == null -> Unit
            shown.isEmpty() -> Text(text = stringResource(R.string.verba_gif_empty), color = colors.textSecondary, modifier = Modifier.padding(vertical = 16.dp))
            else -> Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                shown.chunked(GIF_COLUMNS).forEach { row ->
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth()) {
                        row.forEach { gif -> GifTile(gif = gif, onPick = onPick, modifier = Modifier.weight(1f)) }
                        repeat(GIF_COLUMNS - row.size) { Box(modifier = Modifier.weight(1f)) }
                    }
                }
            }
        }
    }
}

@Composable
private fun GifTile(gif: VerbaGif, onPick: (String) -> Unit, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val image = rememberRemoteImage(gif.preview ?: gif.url)
    Box(
        modifier = modifier
            .aspectRatio(1f)
            .clip(RoundedCornerShape(8.dp))
            .background(colors.surfaceMuted)
            .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_gif)) { onPick(gif.url) },
    ) {
        if (image != null) {
            Image(bitmap = image, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxWidth().aspectRatio(1f))
        }
    }
}

private const val GIF_COLUMNS = 3
private const val SEARCH_DEBOUNCE_MILLIS = 350L
