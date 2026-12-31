package io.aiku.droid.ui.verba

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.media.MediaPlayer
import android.media.MediaRecorder
import android.os.Build
import android.os.SystemClock
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.VerbaVoice
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.io.File
import java.io.IOException

object VerbaVoiceFormat {
    const val MAX_SECONDS = 180
    const val MIME_TYPE = "audio/mp4"
    const val EXTENSION = "m4a"

    fun clock(totalSeconds: Long): String {
        val seconds = totalSeconds.coerceAtLeast(0)
        return String.format(java.util.Locale.ROOT, "%d:%02d", seconds / SECONDS_IN_MINUTE, seconds % SECONDS_IN_MINUTE)
    }

    val SPEEDS = listOf(1f, 1.5f, 2f)

    fun nextSpeed(current: Float): Float = SPEEDS[(SPEEDS.indexOf(current) + 1).mod(SPEEDS.size)]

    fun speedLabel(speed: Float): String = (if (speed % 1f == 0f) speed.toInt().toString() else speed.toString()) + "×"

    fun progress(positionMillis: Int, durationMillis: Int): Float =
        if (durationMillis <= 0) 0f else (positionMillis.toFloat() / durationMillis).coerceIn(0f, 1f)

    private const val SECONDS_IN_MINUTE = 60
}

@Composable
fun VerbaVoicePlayer(message: VerbaMessage, voice: VerbaVoice, textColour: Color) {
    val client = LocalVerbaClient.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val scope = rememberCoroutineScope()
    var hasMarkedListened by remember { mutableStateOf(myId in voice.listenedBy) }
    VerbaAudioPlayer(
        id = message.id.toString(),
        url = voice.url,
        totalSeconds = voice.duration?.toLong() ?: 0L,
        textColour = textColour,
        modifier = Modifier.width(VOICE_WIDTH),
        onPlayed = {
            if (message.userId != myId && !hasMarkedListened) {
                hasMarkedListened = true
                scope.launch {
                    when (val slackId = VerbaDirectSlackRules.slackIdOf(message.id)) {
                        null -> client.markVoiceListened(message.id)
                        else -> client.markSlackVoiceListened(slackId)
                    }
                }
            }
        },
    )
}

class VerbaAudioJump(val seconds: Long)

@Composable
fun VerbaAudioPlayer(id: String, url: String, totalSeconds: Long, textColour: Color, modifier: Modifier = Modifier, isKept: Boolean = true, jump: VerbaAudioJump? = null, onPlayed: () -> Unit = {}) {
    val colors = LocalAikuColors.current
    val context = LocalContext.current
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val target = remember(id) { File(File(context.cacheDir, VOICE_CACHE), "$id.${VerbaVoiceFormat.EXTENSION}") }
    var player by remember { mutableStateOf<MediaPlayer?>(null) }
    var isPlaying by remember { mutableStateOf(false) }
    var isPreparing by remember { mutableStateOf(false) }
    var startAtSeconds by remember { mutableStateOf<Long?>(null) }
    var progress by remember { mutableFloatStateOf(0f) }
    var speed by remember { mutableFloatStateOf(VerbaVoiceFormat.SPEEDS.first()) }
    val applySpeed = { playing: MediaPlayer -> runCatching { playing.playbackParams = playing.playbackParams.setSpeed(speed) } }

    DisposableEffect(id) {
        onDispose {
            player?.release()
            player = null
            if (!isKept) {
                target.delete()
            }
        }
    }
    LaunchedEffect(isPlaying) {
        while (isPlaying) {
            player?.let { progress = VerbaVoiceFormat.progress(it.currentPosition, it.duration) }
            delay(PROGRESS_TICK_MILLIS)
        }
    }

    val failed = { toasts.show(resources.getString(R.string.verba_voice_failed), ToastKind.Error) }
    val start: (MediaPlayer) -> Unit = { ready ->
        startAtSeconds?.let { ready.seekTo(it * MILLIS_IN_SECOND, MediaPlayer.SEEK_CLOSEST) }
        startAtSeconds = null
        ready.start()
        applySpeed(ready)
        isPlaying = true
        onPlayed()
    }
    val play = {
        val current = player
        when {
            current != null -> start(current)
            !isPreparing -> {
                isPreparing = true
                scope.launch {
                    val download = if (target.exists() && target.length() > 0) AttachmentDownload.Saved(target, null) else client.download(url, target)
                    if (download is AttachmentDownload.Saved) {
                        try {
                            val created = MediaPlayer().apply {
                                setDataSource(download.file.absolutePath)
                                setOnCompletionListener {
                                    isPlaying = false
                                    progress = 0f
                                    it.seekTo(0)
                                }
                                prepare()
                            }
                            player = created
                            start(created)
                        } catch (exception: IOException) {
                            failed()
                        }
                    } else {
                        failed()
                    }
                    isPreparing = false
                }
            }
        }
    }
    val toggle = {
        val current = player
        if (current != null && isPlaying) {
            current.pause()
            isPlaying = false
        } else {
            play()
        }
    }
    LaunchedEffect(jump) {
        if (jump != null) {
            startAtSeconds = jump.seconds
            play()
        }
    }

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = modifier,
    ) {
        HeaderlessIcon(
            icon = if (isPlaying) R.drawable.ic_ui_pause else R.drawable.ic_verba_play,
            description = stringResource(if (isPlaying) R.string.verba_voice_pause else R.string.verba_voice_play),
            onClick = toggle,
            tint = if (isPreparing) textColour.copy(alpha = 0.5f) else textColour,
        )
        Box(
            modifier = Modifier
                .weight(1f)
                .height(4.dp)
                .clip(RoundedCornerShape(2.dp))
                .background(textColour.copy(alpha = 0.2f)),
        ) {
            Box(modifier = Modifier.fillMaxHeight().fillMaxWidth(progress).background(colors.link))
        }
        Text(text = VerbaVoiceFormat.clock(if (isPlaying) (totalSeconds * progress).toLong() else totalSeconds), fontSize = 12.sp, color = textColour.copy(alpha = 0.7f))
        Text(
            text = VerbaVoiceFormat.speedLabel(speed),
            fontSize = 12.sp,
            fontWeight = FontWeight.Bold,
            color = textColour,
            modifier = Modifier
                .clip(RoundedCornerShape(999.dp))
                .background(textColour.copy(alpha = 0.12f))
                .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_voice_speed)) {
                    speed = VerbaVoiceFormat.nextSpeed(speed)
                    player?.takeIf { isPlaying }?.let { applySpeed(it) }
                }
                .padding(horizontal = 8.dp, vertical = 3.dp),
        )
    }
}

@Composable
fun VerbaVoiceRecorder(onRecorded: (VerbaUpload, Double) -> Unit) {
    val colors = LocalAikuColors.current
    val context = LocalContext.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    var recording by remember { mutableStateOf<VerbaVoiceRecording?>(null) }
    var elapsedMillis by remember { mutableLongStateOf(0L) }

    val finish = { send: Boolean ->
        val current = recording
        recording = null
        if (current != null) {
            val seconds = current.stop()
            if (send && seconds != null && current.file.length() > 0) {
                val file = current.file
                onRecorded(VerbaUpload(name = file.name, mimeType = VerbaVoiceFormat.MIME_TYPE, sizeBytes = file.length()) { file.inputStream() }, seconds)
            } else if (send) {
                toasts.show(resources.getString(R.string.verba_voice_record_failed), ToastKind.Error)
            }
        }
    }
    val begin = {
        val started = VerbaVoiceRecording.start(context)
        if (started == null) {
            toasts.show(resources.getString(R.string.verba_voice_record_failed), ToastKind.Error)
        } else {
            elapsedMillis = 0L
            recording = started
        }
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { isGranted ->
        if (isGranted) begin() else toasts.show(resources.getString(R.string.verba_voice_no_permission), ToastKind.Warning)
    }

    DisposableEffect(Unit) {
        onDispose { recording?.stop() }
    }
    LaunchedEffect(recording) {
        val current = recording ?: return@LaunchedEffect
        while (recording === current) {
            elapsedMillis = SystemClock.elapsedRealtime() - current.startedAt
            if (elapsedMillis >= VerbaVoiceFormat.MAX_SECONDS * MILLIS_IN_SECOND) {
                finish(true)
            }
            delay(PROGRESS_TICK_MILLIS)
        }
    }

    if (recording == null) {
        HeaderlessIcon(
            icon = R.drawable.ic_verba_mic,
            description = stringResource(R.string.verba_voice_record),
            onClick = {
                if (ContextCompat.checkSelfPermission(context, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) begin() else permission.launch(Manifest.permission.RECORD_AUDIO)
            },
        )
        return
    }
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(2.dp)) {
        HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_voice_cancel), onClick = { finish(false) })
        Box(modifier = Modifier.size(8.dp).clip(CircleShape).background(colors.danger))
        Text(
            text = stringResource(R.string.verba_voice_recording, VerbaVoiceFormat.clock(elapsedMillis / MILLIS_IN_SECOND)),
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.danger,
            modifier = Modifier.padding(horizontal = 4.dp),
        )
        HeaderlessIcon(icon = R.drawable.ic_ui_next, description = stringResource(R.string.verba_voice_send), onClick = { finish(true) }, tint = colors.link)
    }
}

class VerbaVoiceRecording private constructor(private val recorder: MediaRecorder, val file: File, val startedAt: Long) {

    private var isStopped = false

    fun stop(): Double? {
        if (isStopped) {
            return null
        }
        isStopped = true
        val seconds = (SystemClock.elapsedRealtime() - startedAt) / MILLIS_IN_SECOND.toDouble()
        val isSaved = runCatching { recorder.stop() }.isSuccess
        recorder.release()
        return if (isSaved && seconds >= MIN_SECONDS) seconds.coerceAtMost(VerbaVoiceFormat.MAX_SECONDS.toDouble()) else null
    }

    companion object {
        fun start(context: Context): VerbaVoiceRecording? {
            val folder = File(context.cacheDir, RECORDINGS_CACHE).apply { mkdirs() }
            val file = File(folder, "voice-${System.currentTimeMillis()}.${VerbaVoiceFormat.EXTENSION}")
            val recorder = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) MediaRecorder(context) else legacyRecorder()
            return try {
                recorder.setAudioSource(MediaRecorder.AudioSource.MIC)
                recorder.setOutputFormat(MediaRecorder.OutputFormat.MPEG_4)
                recorder.setAudioEncoder(MediaRecorder.AudioEncoder.AAC)
                recorder.setAudioEncodingBitRate(AUDIO_BIT_RATE)
                recorder.setAudioSamplingRate(AUDIO_SAMPLE_RATE)
                recorder.setMaxDuration(VerbaVoiceFormat.MAX_SECONDS * MILLIS_IN_SECOND.toInt())
                recorder.setOutputFile(file.absolutePath)
                recorder.prepare()
                recorder.start()
                VerbaVoiceRecording(recorder, file, SystemClock.elapsedRealtime())
            } catch (exception: IOException) {
                recorder.release()
                null
            } catch (exception: IllegalStateException) {
                recorder.release()
                null
            } catch (exception: RuntimeException) {
                recorder.release()
                null
            }
        }

        @Suppress("DEPRECATION")
        private fun legacyRecorder(): MediaRecorder = MediaRecorder()
    }
}

internal const val VOICE_CACHE = "verba-voice"
internal const val RECORDINGS_CACHE = "verba-recordings"
private const val PROGRESS_TICK_MILLIS = 200L
private const val MILLIS_IN_SECOND = 1000L
private const val MIN_SECONDS = 0.5
private const val AUDIO_BIT_RATE = 64_000
private const val AUDIO_SAMPLE_RATE = 44_100
private val VOICE_WIDTH = 220.dp
