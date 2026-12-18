package io.aiku.droid.ui.verba

import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.withLink
import androidx.compose.ui.text.withStyle
import io.aiku.droid.R
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.intOrNull
import kotlinx.serialization.json.longOrNull

class VerbaTextStyles(
    val mention: SpanStyle,
    val link: SpanStyle,
    val code: SpanStyle,
    val quote: SpanStyle,
    val muted: SpanStyle,
)

@Composable
fun verbaTextStyles(isOnColour: Boolean, textColour: Color): VerbaTextStyles {
    val colors = LocalAikuColors.current
    return if (isOnColour) {
        VerbaTextStyles(
            mention = SpanStyle(color = textColour, fontWeight = FontWeight.SemiBold, textDecoration = TextDecoration.Underline),
            link = SpanStyle(color = textColour, textDecoration = TextDecoration.Underline),
            code = SpanStyle(fontFamily = FontFamily.Monospace, background = textColour.copy(alpha = 0.15f)),
            quote = SpanStyle(color = textColour.copy(alpha = 0.85f)),
            muted = SpanStyle(color = textColour.copy(alpha = 0.6f)),
        )
    } else {
        VerbaTextStyles(
            mention = SpanStyle(color = colors.link, fontWeight = FontWeight.SemiBold, background = colors.soft),
            link = SpanStyle(color = colors.link, textDecoration = TextDecoration.Underline),
            code = SpanStyle(fontFamily = FontFamily.Monospace, background = colors.soft),
            quote = SpanStyle(color = colors.textSecondary),
            muted = SpanStyle(color = colors.textTertiary),
        )
    }
}

@Composable
fun verbaRichText(nodes: JsonElement?, hub: VerbaHubState, styles: VerbaTextStyles, onLink: ((String) -> Unit)? = null): AnnotatedString? {
    val blocks = nodes as? JsonArray ?: return null
    if (blocks.isEmpty()) {
        return null
    }
    val unknown = stringResource(R.string.verba_message_unknown_person)
    val writer = VerbaRichTextWriter(hub = hub, styles = styles, unknown = unknown, onLink = onLink)
    return buildAnnotatedString { writer.blocks(this, blocks, depth = 0) }
}

private class VerbaRichTextWriter(private val hub: VerbaHubState, private val styles: VerbaTextStyles, private val unknown: String, private val onLink: ((String) -> Unit)?) {
    fun blocks(builder: AnnotatedString.Builder, nodes: JsonArray, depth: Int) {
        nodes.filterIsInstance<JsonObject>().forEachIndexed { index, node ->
            if (index > 0) {
                builder.append("\n")
            }
            block(builder, node, depth)
        }
    }

    private fun block(builder: AnnotatedString.Builder, node: JsonObject, depth: Int) {
        when (node.type) {
            "paragraph", "header", "context" -> inline(builder, node.array("children"))
            "pre" -> builder.withStyle(styles.code) { append(node.string("text")) }
            "quote" -> quote(builder, node, depth)
            "list" -> list(builder, node, depth)
            else -> inline(builder, JsonArray(listOf(node)))
        }
    }

    private fun quote(builder: AnnotatedString.Builder, node: JsonObject, depth: Int) {
        val quoted = buildAnnotatedString { withStyle(styles.quote) { blocks(this, node.array("children"), depth) } }
        var offset = 0
        quoted.text.split('\n').forEachIndexed { index, line ->
            if (index > 0) {
                builder.append("\n")
            }
            builder.withStyle(styles.muted) { append("▍ ") }
            builder.append(quoted.subSequence(offset, offset + line.length))
            offset += line.length + 1
        }
    }

    private fun list(builder: AnnotatedString.Builder, node: JsonObject, depth: Int) {
        val ordered = node.boolean("ordered")
        val first = node.int("start") ?: 1
        node.array("items").filterIsInstance<JsonArray>().forEachIndexed { index, item ->
            if (index > 0) {
                builder.append("\n")
            }
            builder.append("    ".repeat(depth))
            builder.withStyle(styles.muted) { append(if (ordered) "${first + index}. " else "• ") }
            val inlineNodes = item.filterIsInstance<JsonObject>().filter { it.type != "list" }
            inline(builder, JsonArray(inlineNodes))
            item.filterIsInstance<JsonObject>().filter { it.type == "list" }.forEach { nested ->
                builder.append("\n")
                list(builder, nested, depth + 1)
            }
        }
    }

    private fun inline(builder: AnnotatedString.Builder, nodes: JsonArray) {
        nodes.filterIsInstance<JsonObject>().forEach { node ->
            when (node.type) {
                "text" -> builder.append(node.string("text"))
                "br" -> builder.append("\n")
                "bold" -> builder.withStyle(SpanStyle(fontWeight = FontWeight.SemiBold)) { inline(this, node.array("children")) }
                "italic" -> builder.withStyle(SpanStyle(fontStyle = FontStyle.Italic)) { inline(this, node.array("children")) }
                "strike" -> builder.withStyle(SpanStyle(textDecoration = TextDecoration.LineThrough)) { inline(this, node.array("children")) }
                "code" -> builder.withStyle(styles.code) { append(node.string("text")) }
                "link" -> link(builder, node)
                "user" -> {
                    val userId = node.long("user_id")
                    val name = node.stringOrNull("user_name") ?: node.stringOrNull("name") ?: unknown
                    builder.withStyle(styles.mention) { append("@" + if (userId != null) hub.nameOf(userId, name) else name) }
                }
                "channel" -> builder.withStyle(styles.mention) { append("#" + (node.stringOrNull("name") ?: unknown)) }
                "broadcast" -> builder.withStyle(styles.mention) { append("@" + node.string("range")) }
                "group" -> builder.withStyle(styles.mention) { append(node.stringOrNull("label") ?: "@$unknown") }
                "emoji" -> builder.append(node.stringOrNull("unicode") ?: ":${node.string("name")}:")
                else -> inline(builder, node.array("children"))
            }
        }
    }

    private fun link(builder: AnnotatedString.Builder, node: JsonObject) {
        val url = node.string("url")
        val text = node.stringOrNull("text") ?: url
        if (!url.startsWith("https://", ignoreCase = true) && !url.startsWith("http://", ignoreCase = true) && !url.startsWith("mailto:", ignoreCase = true)) {
            builder.append(text)
            return
        }
        val linkStyles = TextLinkStyles(style = styles.link)
        val opener = onLink
        val annotation = if (opener != null) LinkAnnotation.Clickable(tag = url, styles = linkStyles) { opener(url) } else LinkAnnotation.Url(url, linkStyles)
        builder.withLink(annotation) { append(text) }
    }

    private val JsonObject.type: String? get() = (this["type"] as? JsonPrimitive)?.content
    private fun JsonObject.array(key: String): JsonArray = this[key] as? JsonArray ?: JsonArray(emptyList())
    private fun JsonObject.stringOrNull(key: String): String? = (this[key] as? JsonPrimitive)?.takeIf { it.isString }?.content
    private fun JsonObject.string(key: String): String = stringOrNull(key).orEmpty()
    private fun JsonObject.long(key: String): Long? = (this[key] as? JsonPrimitive)?.longOrNull
    private fun JsonObject.int(key: String): Int? = (this[key] as? JsonPrimitive)?.intOrNull
    private fun JsonObject.boolean(key: String): Boolean = (this[key] as? JsonPrimitive)?.booleanOrNull ?: false
}
