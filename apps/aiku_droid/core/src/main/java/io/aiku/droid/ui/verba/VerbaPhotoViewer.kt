package io.aiku.droid.ui.verba

import android.os.Build
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.gestures.awaitEachGesture
import androidx.compose.foundation.gestures.awaitFirstDown
import androidx.compose.foundation.gestures.calculatePan
import androidx.compose.foundation.gestures.calculateZoom
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.input.pointer.positionChanged
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntSize
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import io.aiku.droid.R
import io.aiku.droid.ui.components.rememberFileOpener
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlin.math.roundToInt

object VerbaPhotoZoomRules {
    const val SMALLEST = 1f
    const val LARGEST = 4f
    const val DOUBLE_TAP = 2f
    const val STEP = 0.5f

    fun scaleOf(scale: Float): Float = scale.coerceIn(SMALLEST, LARGEST)

    fun heldInside(offset: Offset, scale: Float, viewport: IntSize): Offset {
        val mostX = viewport.width * (scale - 1f) / 2f
        val mostY = viewport.height * (scale - 1f) / 2f
        return Offset(offset.x.coerceIn(-mostX, mostX), offset.y.coerceIn(-mostY, mostY))
    }
}

@Stable
private class VerbaPhotoZoom {
    var scale by mutableFloatStateOf(VerbaPhotoZoomRules.SMALLEST)
        private set
    var offset by mutableStateOf(Offset.Zero)
        private set
    var viewport by mutableStateOf(IntSize.Zero)

    val isZoomed: Boolean get() = scale > VerbaPhotoZoomRules.SMALLEST

    fun change(zoom: Float, pan: Offset) {
        scale = VerbaPhotoZoomRules.scaleOf(scale * zoom)
        offset = VerbaPhotoZoomRules.heldInside(offset + pan, scale, viewport)
    }

    fun set(newScale: Float) {
        scale = VerbaPhotoZoomRules.scaleOf(newScale)
        offset = VerbaPhotoZoomRules.heldInside(offset, scale, viewport)
    }
}

@Stable
class VerbaPhotoBoard {
    var pictures by mutableStateOf<List<VerbaPicture>>(emptyList())
        internal set
    var openKey by mutableStateOf<String?>(null)
        private set

    fun open(key: String): Boolean {
        val isHere = pictures.any { it.key == key }
        if (isHere) {
            openKey = key
        }
        return isHere
    }

    fun close() {
        openKey = null
    }
}

val LocalVerbaPhotoBoard = staticCompositionLocalOf<VerbaPhotoBoard?> { null }

val LocalVerbaMessagePress = compositionLocalOf<(() -> Unit)?> { null }

@Composable
fun Modifier.verbaPictureClick(onOpen: () -> Unit): Modifier =
    combinedClickable(
        role = Role.Image,
        onLongClickLabel = stringResource(R.string.verba_message_actions),
        onLongClick = LocalVerbaMessagePress.current,
        onClick = onOpen,
    )

@Composable
fun WithVerbaPhotos(pictures: List<VerbaPicture>, content: @Composable () -> Unit) {
    val board = remember { VerbaPhotoBoard() }
    CompositionLocalProvider(LocalVerbaPhotoBoard provides board) { content() }
    val shown = remember(pictures) { pictures.distinctBy { it.key } }
    LaunchedEffect(board, shown) { board.pictures = shown }
    val first = shown.indexOfFirst { it.key == board.openKey }
    if (first >= 0) {
        VerbaPhotoViewer(pictures = shown, first = first, onDismiss = board::close)
    }
}

private sealed interface VerbaPhotoState {
    data object Loading : VerbaPhotoState
    data object Failed : VerbaPhotoState
    data class Shown(val image: ImageBitmap) : VerbaPhotoState
}

@Composable
private fun VerbaPhotoViewer(pictures: List<VerbaPicture>, first: Int, onDismiss: () -> Unit) {
    val openedKey = remember { pictures[first].key }
    val kept = remember { pictures }
    val pager = rememberPagerState(initialPage = kept.indexOfFirst { it.key == openedKey }.coerceAtLeast(0)) { kept.size }
    val picture = kept[pager.currentPage]
    val zoom = remember(pager.settledPage) { VerbaPhotoZoom() }
    val files = rememberVerbaPictureFiles()
    val opener = rememberFileOpener()
    val client = LocalVerbaClient.current
    val scope = rememberCoroutineScope()
    var notice by remember { mutableStateOf<String?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    val copied = stringResource(R.string.verba_image_copied)
    val copyFailed = stringResource(R.string.verba_image_copy_failed)
    val saved = stringResource(R.string.verba_photo_saved)
    val saveFailed = stringResource(R.string.verba_photo_failed)
    val run = { done: String, failed: String, action: suspend () -> Boolean ->
        if (!isBusy) {
            isBusy = true
            scope.launch {
                notice = if (action()) done else failed
                isBusy = false
            }
        }
    }
    LaunchedEffect(notice) {
        if (notice != null) {
            delay(NOTICE_MILLIS)
            notice = null
        }
    }

    Dialog(onDismissRequest = onDismiss, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Column(modifier = Modifier.fillMaxSize().background(Color.Black).safeDrawingPadding()) {
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp)) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(text = picture.name.ifBlank { stringResource(R.string.verba_photo) }, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = Color.White, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    val place = if (kept.size > 1) stringResource(R.string.verba_photo_place, pager.currentPage + 1, kept.size) else null
                    listOfNotNull(picture.size?.let(::readableSize), place).joinToString(" · ").takeIf { it.isNotEmpty() }?.let { line ->
                        Text(text = line, fontSize = 12.sp, color = Color.White.copy(alpha = 0.7f))
                    }
                }
                HeaderlessIcon(
                    icon = R.drawable.ic_verba_copy,
                    description = stringResource(R.string.verba_copy_image),
                    tint = Color.White,
                    onClick = { run(copied, copyFailed) { files.copy(picture) } },
                )
                HeaderlessIcon(
                    icon = R.drawable.ic_verba_download,
                    description = stringResource(R.string.verba_photo_download),
                    tint = Color.White,
                    onClick = {
                        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                            run(saved, saveFailed) { files.save(picture) }
                        } else {
                            opener.open(picture.key, "verba", picture.name, download = { target -> client.download(picture.url, target) })
                        }
                    },
                )
                HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_photo_close), tint = Color.White, onClick = onDismiss)
            }
            HorizontalPager(state = pager, userScrollEnabled = !zoom.isZoomed, key = { kept[it].key }, modifier = Modifier.weight(1f).fillMaxWidth()) { page ->
                VerbaPhotoPage(picture = kept[page], files = files, zoom = if (page == pager.settledPage) zoom else null)
            }
            notice?.let { text ->
                Text(
                    text = text,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Color.White,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth().padding(vertical = 6.dp).semantics { liveRegion = LiveRegionMode.Polite },
                )
            }
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.Center, modifier = Modifier.fillMaxWidth().padding(horizontal = 8.dp)) {
                if (kept.size > 1) {
                    PagerButton(icon = R.drawable.ic_ui_back, label = stringResource(R.string.verba_photo_previous), isEnabled = pager.currentPage > 0) {
                        scope.launch { pager.animateScrollToPage(pager.currentPage - 1) }
                    }
                }
                Spacer(modifier = Modifier.weight(1f))
                ZoomButton(glyph = "−", label = stringResource(R.string.verba_photo_zoom_out)) { zoom.set(zoom.scale - VerbaPhotoZoomRules.STEP) }
                Text(text = "${(zoom.scale * PERCENT).roundToInt()}%", fontSize = 13.sp, color = Color.White, textAlign = TextAlign.Center, modifier = Modifier.size(width = 56.dp, height = 20.dp))
                ZoomButton(glyph = "+", label = stringResource(R.string.verba_photo_zoom_in)) { zoom.set(zoom.scale + VerbaPhotoZoomRules.STEP) }
                Spacer(modifier = Modifier.weight(1f))
                if (kept.size > 1) {
                    PagerButton(icon = R.drawable.ic_ui_next, label = stringResource(R.string.verba_photo_next), isEnabled = pager.currentPage < kept.lastIndex) {
                        scope.launch { pager.animateScrollToPage(pager.currentPage + 1) }
                    }
                }
            }
            Text(
                text = stringResource(R.string.verba_photo_hint),
                fontSize = 12.sp,
                color = Color.White.copy(alpha = 0.6f),
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = 8.dp),
            )
        }
    }
}

@Composable
private fun VerbaPhotoPage(picture: VerbaPicture, files: VerbaPictureFiles, zoom: VerbaPhotoZoom?) {
    val state by produceState<VerbaPhotoState>(initialValue = VerbaPhotoState.Loading, picture.key) {
        val image = files.fileOf(picture)?.let { decodeVerbaPicture(it, VIEWER_EDGE_PIXELS) }
        value = image?.let { VerbaPhotoState.Shown(it.asImageBitmap()) } ?: VerbaPhotoState.Failed
    }
    val gestures = if (zoom == null) {
        Modifier
    } else {
        Modifier
            .onSizeChanged { zoom.viewport = it }
            .pointerInput(zoom) { detectTapGestures(onDoubleTap = { zoom.set(if (zoom.isZoomed) VerbaPhotoZoomRules.SMALLEST else VerbaPhotoZoomRules.DOUBLE_TAP) }) }
            .pointerInput(zoom) {
                awaitEachGesture {
                    awaitFirstDown(requireUnconsumed = false)
                    do {
                        val event = awaitPointerEvent()
                        if (event.changes.count { it.pressed } > 1 || zoom.isZoomed) {
                            zoom.change(event.calculateZoom(), event.calculatePan())
                            event.changes.forEach { change -> if (change.positionChanged()) change.consume() }
                        }
                    } while (event.changes.any { it.pressed })
                }
            }
    }
    Box(contentAlignment = Alignment.Center, modifier = Modifier.fillMaxSize().clipToBounds().then(gestures)) {
        when (val shown = state) {
            VerbaPhotoState.Loading -> CircularProgressIndicator(color = Color.White, strokeWidth = 3.dp, modifier = Modifier.size(40.dp))
            VerbaPhotoState.Failed -> Text(text = stringResource(R.string.verba_photo_failed), fontSize = 15.sp, color = Color.White, textAlign = TextAlign.Center, modifier = Modifier.padding(24.dp))
            is VerbaPhotoState.Shown -> Image(
                bitmap = shown.image,
                contentDescription = picture.name.ifBlank { stringResource(R.string.verba_photo) },
                contentScale = ContentScale.Fit,
                modifier = Modifier.fillMaxSize().graphicsLayer {
                    scaleX = zoom?.scale ?: 1f
                    scaleY = zoom?.scale ?: 1f
                    translationX = zoom?.offset?.x ?: 0f
                    translationY = zoom?.offset?.y ?: 0f
                },
            )
        }
    }
}

@Composable
private fun PagerButton(icon: Int, label: String, isEnabled: Boolean, onClick: () -> Unit) {
    HeaderlessIcon(icon = icon, description = label, tint = Color.White.copy(alpha = if (isEnabled) 1f else 0.3f), onClick = { if (isEnabled) onClick() })
}

@Composable
private fun ZoomButton(glyph: String, label: String, onClick: () -> Unit) {
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(44.dp)
            .clip(CircleShape)
            .clickable(role = Role.Button, onClickLabel = label, onClick = onClick)
            .semantics { contentDescription = label },
    ) {
        Text(text = glyph, fontSize = 22.sp, color = Color.White, modifier = Modifier.heightIn(min = 24.dp))
    }
}

private const val NOTICE_MILLIS = 2_500L
private const val PERCENT = 100
private const val VIEWER_EDGE_PIXELS = 1440
