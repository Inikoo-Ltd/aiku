package io.aiku.droid.data.notes

sealed interface NoteBlock {
    data class Check(val line: Int, val isDone: Boolean, val label: String) : NoteBlock
    data class Prose(val line: Int, val lines: Int, val text: String) : NoteBlock
}

data class NoteTextChange(val text: String, val focusLine: Int? = null)

object NoteText {
    private const val OPEN = "- [ ] "
    private const val DONE = "- [x] "

    const val NEW_CHECKLIST = OPEN

    private fun isCheck(line: String) = line.startsWith(OPEN) || line.startsWith(DONE)

    fun isBlank(text: String): Boolean = text.split('\n').all { (if (isCheck(it)) it.drop(OPEN.length) else it).isBlank() }

    fun preview(text: String): String = text.split('\n').map { if (isCheck(it)) it.drop(OPEN.length) else it }.firstOrNull { it.isNotBlank() }.orEmpty()

    fun blocks(text: String): List<NoteBlock> {
        val lines = text.split('\n')
        val blocks = mutableListOf<NoteBlock>()
        var index = 0
        while (index < lines.size) {
            val line = lines[index]
            if (isCheck(line)) {
                blocks += NoteBlock.Check(index, line.startsWith(DONE), line.drop(OPEN.length))
                index++
            } else {
                var end = index
                while (end < lines.size && !isCheck(lines[end])) end++
                blocks += NoteBlock.Prose(index, end - index, lines.subList(index, end).joinToString("\n"))
                index = end
            }
        }
        return blocks
    }

    private fun replace(text: String, from: Int, count: Int, with: List<String>): String {
        val lines = text.split('\n').toMutableList()
        repeat(count) { lines.removeAt(from) }
        lines.addAll(from, with)
        return lines.joinToString("\n")
    }

    private fun line(isDone: Boolean, label: String) = (if (isDone) DONE else OPEN) + label

    fun tick(text: String, block: NoteBlock.Check, isDone: Boolean): String = replace(text, block.line, 1, listOf(line(isDone, block.label)))

    fun removeRow(text: String, block: NoteBlock.Check): String = replace(text, block.line, 1, emptyList())

    fun prose(text: String, block: NoteBlock.Prose, value: String): String = replace(text, block.line, block.lines, value.split('\n'))

    fun label(text: String, block: NoteBlock.Check, value: String): NoteTextChange {
        if ('\n' !in value) {
            return NoteTextChange(replace(text, block.line, 1, listOf(line(block.isDone, value))))
        }
        if (value.isBlank()) {
            return NoteTextChange(replace(text, block.line, 1, listOf("")), block.line)
        }
        val parts = value.split('\n')
        val rows = listOf(line(block.isDone, parts.first())) + parts.drop(1).map { line(false, it) }
        return NoteTextChange(replace(text, block.line, 1, rows), block.line + rows.lastIndex)
    }
}
