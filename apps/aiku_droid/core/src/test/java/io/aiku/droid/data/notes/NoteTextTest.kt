package io.aiku.droid.data.notes

import org.junit.Assert.assertEquals
import org.junit.Test

class NoteTextTest {
    private fun row(text: String) = NoteText.blocks(text).filterIsInstance<NoteBlock.Check>().last()

    @Test
    fun returnAddsARowAndOnAnEmptyRowEndsTheList() {
        val added = NoteText.label("- [x] buy", row("- [x] buy"), "buy\n")
        assertEquals(NoteTextChange("- [x] buy\n- [ ] ", 1), added)

        val ended = NoteText.label(added.text, row(added.text), "\n")
        assertEquals(NoteTextChange("- [x] buy\n", 1), ended)
    }

    @Test
    fun checklistLinesAreRowsAndTheRestStaysText() {
        assertEquals(
            listOf(NoteBlock.Prose(0, 2, "a\nb"), NoteBlock.Check(2, true, "c")),
            NoteText.blocks("a\nb\n- [x] c"),
        )
    }
}
