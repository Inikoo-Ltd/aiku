package io.aiku.droid.ui.verba

import io.aiku.droid.R

enum class VerbaFormat(val icon: Int, val label: Int) {
    Bold(R.drawable.ic_verba_format_bold, R.string.verba_format_bold),
    Italic(R.drawable.ic_verba_format_italic, R.string.verba_format_italic),
    Strike(R.drawable.ic_verba_format_strike, R.string.verba_format_strike),
    NumberedList(R.drawable.ic_verba_format_numbered, R.string.verba_format_numbered),
    BulletedList(R.drawable.ic_verba_format_bulleted, R.string.verba_format_bulleted),
    Quote(R.drawable.ic_verba_format_quote, R.string.verba_format_quote),
    Code(R.drawable.ic_verba_format_code, R.string.verba_format_code),
    CodeBlock(R.drawable.ic_verba_format_code_block, R.string.verba_format_code_block),
}

enum class VerbaFormatFlavour(val bold: String, val strike: String) {
    Verba(bold = "**", strike = "~~"),
    Slack(bold = "*", strike = "~"),
}

data class VerbaFormatted(val text: String, val start: Int, val end: Int)

object VerbaFormatting {
    private const val ITALIC = "_"
    private const val CODE = "`"
    private const val FENCE = "```"
    private const val BULLET = "- "
    private const val QUOTE = "> "
    private val numbered = Regex("^\\d+\\. ")

    val groups: List<List<VerbaFormat>> = listOf(
        listOf(VerbaFormat.Bold, VerbaFormat.Italic, VerbaFormat.Strike),
        listOf(VerbaFormat.NumberedList, VerbaFormat.BulletedList),
        listOf(VerbaFormat.Quote, VerbaFormat.Code, VerbaFormat.CodeBlock),
    )

    fun apply(format: VerbaFormat, flavour: VerbaFormatFlavour, text: String, selectionStart: Int, selectionEnd: Int): VerbaFormatted {
        val start = minOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val end = maxOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        return when (format) {
            VerbaFormat.Bold -> wrap(text, start, end, flavour.bold)
            VerbaFormat.Italic -> wrap(text, start, end, ITALIC)
            VerbaFormat.Strike -> wrap(text, start, end, flavour.strike)
            VerbaFormat.Code -> wrap(text, start, end, CODE)
            VerbaFormat.CodeBlock -> fence(text, start, end)
            VerbaFormat.BulletedList -> prefixLines(text, start, end, isPrefixed = { it.startsWith(BULLET) }, strip = { it.removePrefix(BULLET) }, add = { _, line -> BULLET + line })
            VerbaFormat.Quote -> prefixLines(text, start, end, isPrefixed = { it.startsWith(QUOTE) }, strip = { it.removePrefix(QUOTE) }, add = { _, line -> QUOTE + line })
            VerbaFormat.NumberedList -> prefixLines(
                text,
                start,
                end,
                isPrefixed = { numbered.containsMatchIn(it) },
                strip = { numbered.replaceFirst(it, "") },
                add = { index, line -> "${index + 1}. $line" },
            )
        }
    }

    fun insert(text: String, selectionStart: Int, selectionEnd: Int, inserted: String): VerbaFormatted {
        val start = minOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val end = maxOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val cursor = start + inserted.length
        return VerbaFormatted(text.substring(0, start) + inserted + text.substring(end), cursor, cursor)
    }

    fun mentionStart(text: String, selectionStart: Int, selectionEnd: Int): VerbaFormatted {
        val start = minOf(selectionStart, selectionEnd).coerceIn(0, text.length)
        val needsSpace = start > 0 && !text[start - 1].isWhitespace()
        return insert(text, selectionStart, selectionEnd, if (needsSpace) " @" else "@")
    }

    private fun wrap(text: String, start: Int, end: Int, marker: String): VerbaFormatted {
        val size = marker.length
        val isWrapped = start >= size && text.startsWith(marker, start - size) && text.startsWith(marker, end)
        if (isWrapped) {
            val unwrapped = text.removeRange(end, end + size).removeRange(start - size, start)
            return VerbaFormatted(unwrapped, start - size, end - size)
        }
        val wrapped = text.substring(0, start) + marker + text.substring(start, end) + marker + text.substring(end)
        return VerbaFormatted(wrapped, start + size, end + size)
    }

    private fun fence(text: String, start: Int, end: Int): VerbaFormatted {
        val before = text.substring(0, start)
        val after = text.substring(end)
        val opening = (if (before.isEmpty() || before.endsWith("\n")) "" else "\n") + FENCE + "\n"
        val closing = "\n" + FENCE + (if (after.isEmpty() || after.startsWith("\n")) "" else "\n")
        val bodyStart = start + opening.length
        return VerbaFormatted(before + opening + text.substring(start, end) + closing + after, bodyStart, bodyStart + (end - start))
    }

    private fun prefixLines(
        text: String,
        start: Int,
        end: Int,
        isPrefixed: (String) -> Boolean,
        strip: (String) -> String,
        add: (Int, String) -> String,
    ): VerbaFormatted {
        val blockStart = text.lastIndexOf('\n', start - 1) + 1
        val blockEnd = text.indexOf('\n', end).let { if (it < 0) text.length else it }
        val lines = text.substring(blockStart, blockEnd).split('\n')
        val changed = if (lines.all(isPrefixed)) lines.map(strip) else lines.mapIndexed { index, line -> add(index, strip(line)) }
        val block = changed.joinToString("\n")
        val formatted = text.substring(0, blockStart) + block + text.substring(blockEnd)
        val blockFinish = blockStart + block.length
        return VerbaFormatted(formatted, if (start == end) blockFinish else blockStart, blockFinish)
    }
}
