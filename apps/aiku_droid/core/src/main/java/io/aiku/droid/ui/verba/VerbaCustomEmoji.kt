package io.aiku.droid.ui.verba

import android.animation.ValueAnimator
import android.graphics.BitmapFactory
import android.graphics.ImageDecoder
import android.graphics.drawable.AnimatedImageDrawable
import android.graphics.drawable.BitmapDrawable
import android.graphics.drawable.Drawable
import android.content.res.Resources
import android.os.Build
import android.widget.ImageView
import androidx.annotation.RawRes
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.text.InlineTextContent
import androidx.compose.foundation.text.appendInlineContent
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.Placeholder
import androidx.compose.ui.text.PlaceholderVerticalAlign
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.em
import androidx.compose.ui.viewinterop.AndroidView
import io.aiku.droid.R
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.nio.ByteBuffer

data class VerbaEmojiCode(val start: Int, val end: Int, val name: String)

object VerbaCustomEmoji {
    private const val INLINE_PREFIX = "verba-emoji-"
    private val pictures: Map<String, Int> = linkedMapOf("catjam" to R.raw.verba_emoji_catjam, "cat-roomba" to R.raw.verba_emoji_cat_roomba)
    private val code = Regex(":([a-z0-9_+-]+):")

    val names: List<String> get() = pictures.keys.toList()

    fun codeOf(name: String): String = ":$name:"

    fun nameOf(emoji: String): String? = names.firstOrNull { codeOf(it) == emoji }

    fun spaced(emoji: String, before: String): String = if (nameOf(emoji) != null && before.lastOrNull()?.isWhitespace() == false) " $emoji" else emoji

    @RawRes
    fun pictureOf(name: String): Int? = pictures[name]

    fun codesIn(text: String): List<VerbaEmojiCode> =
        code.findAll(text)
            .map { VerbaEmojiCode(it.range.first, it.range.last + 1, it.groupValues[1]) }
            .filter { it.name in pictures && !isInsideWord(text, it.start) }
            .toList()

    fun withPictures(text: AnnotatedString): AnnotatedString {
        val codes = codesIn(text.text)
        if (codes.isEmpty()) {
            return text
        }
        return buildAnnotatedString {
            var from = 0
            codes.forEach { found ->
                append(text.subSequence(from, found.start))
                appendInlineContent(INLINE_PREFIX + found.name, codeOf(found.name))
                from = found.end
            }
            append(text.subSequence(from, text.length))
        }
    }

    val inlinePictures: Map<String, InlineTextContent> = pictures.keys.associate { name ->
        INLINE_PREFIX + name to InlineTextContent(Placeholder(width = INLINE_SIZE.em, height = INLINE_SIZE.em, placeholderVerticalAlign = PlaceholderVerticalAlign.TextCenter)) {
            VerbaCustomEmojiPicture(name = name, modifier = Modifier.fillMaxSize())
        }
    }

    private fun isInsideWord(text: String, start: Int): Boolean = text.getOrNull(start - 1)?.let { it.isLetterOrDigit() || it == '/' } == true
}

@Composable
fun VerbaEmojiGlyph(emoji: String, fontSize: TextUnit, modifier: Modifier = Modifier) {
    val name = VerbaCustomEmoji.nameOf(emoji)
    if (name == null) {
        Text(text = emoji, fontSize = fontSize, modifier = modifier)
    } else {
        VerbaCustomEmojiPicture(name = name, modifier = modifier.size(with(LocalDensity.current) { (fontSize * GLYPH_SIZE).toDp() }))
    }
}

@Composable
private fun VerbaCustomEmojiPicture(name: String, modifier: Modifier) {
    val resources = LocalResources.current
    val picture by produceState<Drawable?>(initialValue = null, name) {
        value = VerbaCustomEmoji.pictureOf(name)?.let { withContext(Dispatchers.IO) { drawableOf(resources, it) } }
    }
    val label = VerbaCustomEmoji.codeOf(name)
    AndroidView(
        factory = { context -> ImageView(context).apply { importantForAccessibility = ImageView.IMPORTANT_FOR_ACCESSIBILITY_NO } },
        update = { view ->
            val shown = picture
            if (view.drawable !== shown) {
                view.setImageDrawable(shown)
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P && shown is AnimatedImageDrawable && ValueAnimator.areAnimatorsEnabled()) {
                    shown.start()
                }
            }
        },
        modifier = modifier.semantics { contentDescription = label },
    )
}

private fun drawableOf(resources: Resources, @RawRes picture: Int): Drawable? = runCatching {
    val bytes = resources.openRawResource(picture).use { it.readBytes() }
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
        ImageDecoder.decodeDrawable(ImageDecoder.createSource(ByteBuffer.wrap(bytes)))
    } else {
        BitmapDrawable(resources, BitmapFactory.decodeByteArray(bytes, 0, bytes.size))
    }
}.getOrNull()

private const val INLINE_SIZE = 1.4
private const val GLYPH_SIZE = 1.25f
