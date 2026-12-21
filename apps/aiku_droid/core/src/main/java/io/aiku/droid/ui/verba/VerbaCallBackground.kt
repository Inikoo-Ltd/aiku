package io.aiku.droid.ui.verba

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.LinearGradient
import android.graphics.Paint
import android.graphics.Shader
import android.net.Uri
import androidx.annotation.StringRes
import androidx.core.content.edit
import androidx.core.graphics.scale
import io.aiku.droid.R
import java.io.File
import kotlin.math.max
import kotlin.math.min
import kotlin.math.roundToInt

sealed interface VerbaCallBackground {
    data object None : VerbaCallBackground
    data object Blur : VerbaCallBackground
    data class Preset(val id: String) : VerbaCallBackground
    data object Picture : VerbaCallBackground
}

data class VerbaBackgroundPreset(val id: String, @param:StringRes val label: Int, val stops: List<Long>)

object VerbaCallBackgrounds {
    const val PICTURE_MAX_WIDTH = 1920
    const val PICTURE_MAX_HEIGHT = 1080
    const val PRESET_WIDTH = 1280
    const val PRESET_HEIGHT = 720
    const val PICTURE_QUALITY = 85

    private const val NONE = "none"
    private const val BLUR = "blur"
    private const val PICTURE = "picture"
    private const val PRESET_PREFIX = "preset:"

    val presets = listOf(
        VerbaBackgroundPreset("studio", R.string.verba_call_background_studio, listOf(0xFFF3F4F6, 0xFF9CA3AF, 0xFF374151)),
        VerbaBackgroundPreset("ocean", R.string.verba_call_background_ocean, listOf(0xFFCFFAFE, 0xFF0E7490, 0xFF164E63)),
        VerbaBackgroundPreset("forest", R.string.verba_call_background_forest, listOf(0xFFDCFCE7, 0xFF15803D, 0xFF14532D)),
        VerbaBackgroundPreset("sunset", R.string.verba_call_background_sunset, listOf(0xFFFDE68A, 0xFFF97316, 0xFF9D174D)),
        VerbaBackgroundPreset("night", R.string.verba_call_background_night, listOf(0xFF6366F1, 0xFF312E81, 0xFF0F172A)),
    )

    fun presetOf(id: String): VerbaBackgroundPreset? = presets.firstOrNull { it.id == id }

    fun encode(choice: VerbaCallBackground): String = when (choice) {
        VerbaCallBackground.None -> NONE
        VerbaCallBackground.Blur -> BLUR
        VerbaCallBackground.Picture -> PICTURE
        is VerbaCallBackground.Preset -> PRESET_PREFIX + choice.id
    }

    fun decode(saved: String?, hasPicture: Boolean): VerbaCallBackground = when {
        saved == BLUR -> VerbaCallBackground.Blur
        saved == PICTURE && hasPicture -> VerbaCallBackground.Picture
        saved != null && saved.startsWith(PRESET_PREFIX) && presetOf(saved.removePrefix(PRESET_PREFIX)) != null -> VerbaCallBackground.Preset(saved.removePrefix(PRESET_PREFIX))
        else -> VerbaCallBackground.None
    }

    fun shrinkScale(width: Int, height: Int): Float =
        if (width <= 0 || height <= 0) 1f else min(1f, min(PICTURE_MAX_WIDTH.toFloat() / width, PICTURE_MAX_HEIGHT.toFloat() / height))

    fun sampleSizeFor(width: Int, height: Int): Int {
        var sample = 1
        while (width / (sample * 2) >= PICTURE_MAX_WIDTH && height / (sample * 2) >= PICTURE_MAX_HEIGHT) {
            sample *= 2
        }
        return sample
    }
}

class VerbaCallBackgroundStore(context: Context) {
    private val appContext = context.applicationContext
    private val preferences = appContext.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE)
    private val pictureFile = File(appContext.filesDir, PICTURE_FILE)

    val hasPicture: Boolean get() = pictureFile.isFile

    var choice: VerbaCallBackground
        get() = VerbaCallBackgrounds.decode(preferences.getString(CHOICE_KEY, null), hasPicture)
        set(value) = preferences.edit { putString(CHOICE_KEY, VerbaCallBackgrounds.encode(value)) }

    var dataMode: VerbaDataMode
        get() = VerbaDataMode.of(preferences.getString(DATA_MODE_KEY, null))
        set(value) = preferences.edit { putString(DATA_MODE_KEY, value.key) }

    var layout: VerbaCallLayout
        get() = VerbaCallLayout.of(preferences.getString(LAYOUT_KEY, null))
        set(value) = preferences.edit { putString(LAYOUT_KEY, value.key) }

    var microphoneCleaning: VerbaMicrophoneCleaning
        get() = VerbaMicrophoneCleaning(
            isNoiseRemoved = preferences.getBoolean(NOISE_KEY, true),
            isEchoRemoved = preferences.getBoolean(ECHO_KEY, true),
            isVolumeAutomatic = preferences.getBoolean(VOLUME_KEY, true),
        )
        set(value) = preferences.edit {
            putBoolean(NOISE_KEY, value.isNoiseRemoved)
            putBoolean(ECHO_KEY, value.isEchoRemoved)
            putBoolean(VOLUME_KEY, value.isVolumeAutomatic)
        }

    fun keepPicture(uri: Uri): Boolean = runCatching {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        appContext.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        val sampled = BitmapFactory.Options().apply { inSampleSize = VerbaCallBackgrounds.sampleSizeFor(bounds.outWidth, bounds.outHeight) }
        val decoded = appContext.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, sampled) } ?: return false
        val scale = VerbaCallBackgrounds.shrinkScale(decoded.width, decoded.height)
        val shrunk = if (scale < 1f) decoded.scale(max(1, (decoded.width * scale).roundToInt()), max(1, (decoded.height * scale).roundToInt())) else decoded
        val written = File(appContext.filesDir, "$PICTURE_FILE.new")
        written.outputStream().use { shrunk.compress(Bitmap.CompressFormat.JPEG, VerbaCallBackgrounds.PICTURE_QUALITY, it) }
        written.renameTo(pictureFile)
    }.getOrDefault(false)

    fun forgetPicture() {
        pictureFile.delete()
        if (preferences.getString(CHOICE_KEY, null) == VerbaCallBackgrounds.encode(VerbaCallBackground.Picture)) {
            choice = VerbaCallBackground.None
        }
    }

    fun bitmapFor(choice: VerbaCallBackground): Bitmap? = when (choice) {
        is VerbaCallBackground.Preset -> VerbaCallBackgrounds.presetOf(choice.id)?.let(::gradientOf)
        VerbaCallBackground.Picture -> if (hasPicture) BitmapFactory.decodeFile(pictureFile.path) else null
        else -> null
    }

    private fun gradientOf(preset: VerbaBackgroundPreset): Bitmap {
        val width = VerbaCallBackgrounds.PRESET_WIDTH
        val height = VerbaCallBackgrounds.PRESET_HEIGHT
        val bitmap = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888)
        val colours = preset.stops.map { it.toInt() }.toIntArray()
        val positions = FloatArray(colours.size) { index -> index / (colours.size - 1f) }
        val paint = Paint().apply { shader = LinearGradient(0f, 0f, width.toFloat(), height.toFloat(), colours, positions, Shader.TileMode.CLAMP) }
        Canvas(bitmap).drawRect(0f, 0f, width.toFloat(), height.toFloat(), paint)
        return bitmap
    }

    private companion object {
        const val PREFERENCES = "aiku_verba_call"
        const val CHOICE_KEY = "background"
        const val DATA_MODE_KEY = "data_mode"
        const val LAYOUT_KEY = "layout"
        const val NOISE_KEY = "noise_removal"
        const val ECHO_KEY = "echo_removal"
        const val VOLUME_KEY = "automatic_volume"
        const val PICTURE_FILE = "verba_call_background.jpg"
    }
}
