package io.aiku.droid.ui.verba

import android.graphics.Bitmap
import android.graphics.SurfaceTexture
import android.media.MediaMetadataRetriever
import android.media.MediaPlayer
import android.util.LruCache
import android.view.Surface
import android.view.TextureView
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Slider
import androidx.compose.material3.SliderDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.components.LocalOfflineIndicator
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
import java.io.IOException
import java.util.Locale

class VerbaVideoPreview(val frame: ImageBitmap?, val durationMillis: Long?)

private object VerbaVideoPreviews {
    val cache = LruCache<String, VerbaVideoPreview>(MAX_PREVIEWS)
    private const val MAX_PREVIEWS = 40
}

internal fun clearVerbaVideoPreviews() = VerbaVideoPreviews.cache.evictAll()

private const val PREVIEW_WIDTH = 480
private const val POSITION_REFRESH_MILLIS = 250L

private enum class VerbaVideoPhase { Loading, Ready, Failed }

@Composable
fun VerbaVideoTile(file: VerbaFile, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val preview = rememberVerbaVideoPreview(file)
    var isPlaying by rememberSaveable(file.id) { mutableStateOf(false) }

    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = modifier
            .width(220.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(colors.surfaceMuted)
            .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_play_video)) { isPlaying = true }
            .padding(12.dp),
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(width = 196.dp, height = 110.dp)
                .clip(RoundedCornerShape(8.dp))
                .background(Color.Black),
        ) {
            preview?.frame?.let { frame ->
                Image(bitmap = frame, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
            }
            Box(contentAlignment = Alignment.Center, modifier = Modifier.size(48.dp).clip(CircleShape).background(colors.soft.copy(alpha = 0.9f))) {
                Icon(painter = painterResource(R.drawable.ic_verba_play), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(28.dp))
            }
            preview?.durationMillis?.let { duration ->
                Text(
                    text = clockOf(duration),
                    fontSize = 11.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Color.White,
                    modifier = Modifier
                        .align(Alignment.BottomEnd)
                        .padding(6.dp)
                        .clip(RoundedCornerShape(4.dp))
                        .background(Color.Black.copy(alpha = 0.6f))
                        .padding(horizontal = 4.dp, vertical = 1.dp),
                )
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(text = stringResource(R.string.verba_video), fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.link)
            Text(text = file.name, fontSize = 13.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
        }
        file.size?.let { Text(text = readableSize(it), fontSize = 11.sp, color = colors.textSecondary) }
    }

    if (isPlaying) {
        VerbaVideoPlayer(file = file, onClose = { isPlaying = false })
    }
}

@Composable
private fun rememberVerbaVideoPreview(file: VerbaFile): VerbaVideoPreview? {
    val client = LocalVerbaClient.current
    val isOnline by LocalOfflineIndicator.current.isOnline.collectAsStateWithLifecycle()
    return produceState(initialValue = VerbaVideoPreviews.cache.get(file.id), file.id, isOnline) {
        if (value == null) {
            value = withContext(Dispatchers.IO) { previewOf(client, file) }?.also { VerbaVideoPreviews.cache.put(file.id, it) }
        }
    }.value
}

private fun previewOf(client: VerbaClient, file: VerbaFile): VerbaVideoPreview? {
    val source = client.videoSource(file.url) ?: return null
    val retriever = MediaMetadataRetriever()
    return try {
        retriever.setDataSource(source)
        val frame = retriever.getFrameAtTime(0, MediaMetadataRetriever.OPTION_CLOSEST_SYNC)?.let { bitmap -> scaledForTile(bitmap).asImageBitmap() }
        VerbaVideoPreview(frame = frame, durationMillis = retriever.extractMetadata(MediaMetadataRetriever.METADATA_KEY_DURATION)?.toLongOrNull())
    } catch (exception: RuntimeException) {
        null
    } catch (exception: IOException) {
        null
    } finally {
        retriever.release()
        source.close()
    }
}

private fun scaledForTile(bitmap: Bitmap): Bitmap {
    if (bitmap.width <= PREVIEW_WIDTH) {
        return bitmap
    }
    val height = (bitmap.height * PREVIEW_WIDTH.toFloat() / bitmap.width).toInt().coerceAtLeast(1)
    return Bitmap.createScaledBitmap(bitmap, PREVIEW_WIDTH, height, true).also { if (it !== bitmap) bitmap.recycle() }
}

@Composable
private fun VerbaVideoPlayer(file: VerbaFile, onClose: () -> Unit) {
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    val opener = rememberFileOpener()
    val player = remember(file.id) { MediaPlayer() }
    var phase by remember(file.id) { mutableStateOf(VerbaVideoPhase.Loading) }
    var isPlaying by remember(file.id) { mutableStateOf(false) }
    var durationMillis by remember(file.id) { mutableIntStateOf(0) }
    var positionMillis by remember(file.id) { mutableIntStateOf(0) }
    var aspectRatio by remember(file.id) { mutableFloatStateOf(16f / 9f) }

    DisposableEffect(player) {
        player.setOnPreparedListener { prepared ->
            durationMillis = prepared.duration
            phase = VerbaVideoPhase.Ready
            prepared.start()
            isPlaying = true
        }
        player.setOnVideoSizeChangedListener { _, width, height -> if (width > 0 && height > 0) aspectRatio = width.toFloat() / height }
        player.setOnCompletionListener { isPlaying = false; positionMillis = durationMillis }
        player.setOnErrorListener { _, _, _ -> phase = VerbaVideoPhase.Failed; isPlaying = false; true }
        onDispose { player.release() }
    }

    LaunchedEffect(player) {
        val source = client.videoSource(file.url)
        val isReady = source != null && withContext(Dispatchers.IO) {
            runCatching { player.setDataSource(source) }.isSuccess
        }
        if (isReady) {
            runCatching { player.prepareAsync() }.onFailure { phase = VerbaVideoPhase.Failed }
        } else {
            phase = VerbaVideoPhase.Failed
        }
    }

    LaunchedEffect(isPlaying) {
        while (isPlaying) {
            positionMillis = runCatching { player.currentPosition }.getOrDefault(positionMillis)
            delay(POSITION_REFRESH_MILLIS)
        }
    }

    Dialog(onDismissRequest = onClose, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Box(modifier = Modifier.fillMaxSize().background(Color.Black).safeDrawingPadding()) {
            AndroidView(
                factory = { context -> TextureView(context).apply { surfaceTextureListener = PlayerSurface(player) } },
                modifier = Modifier.align(Alignment.Center).fillMaxWidth().aspectRatio(aspectRatio),
            )
            when (phase) {
                VerbaVideoPhase.Loading -> CircularProgressIndicator(color = Color.White, strokeWidth = 3.dp, modifier = Modifier.align(Alignment.Center).size(40.dp))
                VerbaVideoPhase.Failed -> Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                    modifier = Modifier.align(Alignment.Center).padding(24.dp),
                ) {
                    Text(text = stringResource(R.string.verba_video_failed), fontSize = 15.sp, color = Color.White)
                    Text(
                        text = stringResource(R.string.verba_video_open_elsewhere),
                        fontSize = 15.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = colors.link,
                        modifier = Modifier
                            .clip(RoundedCornerShape(8.dp))
                            .clickable(role = Role.Button) { opener.open(file.id, "verba", file.name, download = { target -> client.download(file.url, target) }) }
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                    )
                    if (opener.openingKey == file.id) {
                        CircularProgressIndicator(color = Color.White, strokeWidth = 3.dp, modifier = Modifier.size(28.dp))
                    }
                }
                VerbaVideoPhase.Ready -> Unit
            }
            HeaderlessIcon(
                icon = R.drawable.ic_ui_close,
                description = stringResource(R.string.verba_video_close),
                onClick = onClose,
                tint = Color.White,
                modifier = Modifier.align(Alignment.TopStart).padding(8.dp),
            )
            if (phase == VerbaVideoPhase.Ready) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    modifier = Modifier.align(Alignment.BottomCenter).fillMaxWidth().background(Color.Black.copy(alpha = 0.5f)).padding(horizontal = 8.dp, vertical = 4.dp),
                ) {
                    HeaderlessIcon(
                        icon = if (isPlaying) R.drawable.ic_ui_pause else R.drawable.ic_verba_play,
                        description = stringResource(if (isPlaying) R.string.verba_video_pause else R.string.verba_play_video),
                        tint = Color.White,
                        onClick = {
                            if (isPlaying) {
                                player.pause()
                            } else {
                                if (positionMillis >= durationMillis) {
                                    player.seekTo(0)
                                }
                                player.start()
                            }
                            isPlaying = !isPlaying
                        },
                    )
                    Text(text = clockOf(positionMillis.toLong()), fontSize = 12.sp, color = Color.White)
                    Slider(
                        value = if (durationMillis > 0) positionMillis.toFloat() / durationMillis else 0f,
                        onValueChange = { fraction ->
                            positionMillis = (fraction * durationMillis).toInt()
                            player.seekTo(positionMillis)
                        },
                        colors = SliderDefaults.colors(thumbColor = Color.White, activeTrackColor = colors.link, inactiveTrackColor = Color.White.copy(alpha = 0.3f)),
                        modifier = Modifier.weight(1f),
                    )
                    Text(text = clockOf(durationMillis.toLong()), fontSize = 12.sp, color = Color.White)
                }
            }
        }
    }
}

private class PlayerSurface(private val player: MediaPlayer) : TextureView.SurfaceTextureListener {
    private var surface: Surface? = null

    override fun onSurfaceTextureAvailable(texture: SurfaceTexture, width: Int, height: Int) {
        surface = Surface(texture).also { created -> runCatching { player.setSurface(created) } }
    }

    override fun onSurfaceTextureSizeChanged(texture: SurfaceTexture, width: Int, height: Int) = Unit

    override fun onSurfaceTextureDestroyed(texture: SurfaceTexture): Boolean {
        runCatching { player.setSurface(null) }
        surface?.release()
        surface = null
        return true
    }

    override fun onSurfaceTextureUpdated(texture: SurfaceTexture) = Unit
}

private fun clockOf(millis: Long): String {
    val totalSeconds = millis / 1000
    return String.format(Locale.ROOT, "%d:%02d", totalSeconds / 60, totalSeconds % 60)
}
