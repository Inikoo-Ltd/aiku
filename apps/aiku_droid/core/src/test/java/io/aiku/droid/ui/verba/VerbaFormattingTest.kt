package io.aiku.droid.ui.verba

import org.junit.Assert.assertEquals
import org.junit.Test

class VerbaFormattingTest {

    private fun format(format: VerbaFormat, text: String, start: Int, end: Int, flavour: VerbaFormatFlavour = VerbaFormatFlavour.Verba) =
        VerbaFormatting.apply(format, flavour, text, start, end)

    @Test
    fun `bold wraps the selection and keeps it selected`() {
        assertEquals(VerbaFormatted("ship **today** please", 7, 12), format(VerbaFormat.Bold, "ship today please", 5, 10))
    }

    @Test
    fun `bold again takes the markers away`() {
        assertEquals(VerbaFormatted("ship today please", 5, 10), format(VerbaFormat.Bold, "ship **today** please", 7, 12))
    }

    @Test
    fun `without a selection the cursor sits between the markers`() {
        assertEquals(VerbaFormatted("hi __", 4, 4), format(VerbaFormat.Italic, "hi ", 3, 3))
        assertEquals(VerbaFormatted("``", 1, 1), format(VerbaFormat.Code, "", 0, 0))
    }

    @Test
    fun `a V Desk uses the Slack markers`() {
        assertEquals(VerbaFormatted("*now*", 1, 4), format(VerbaFormat.Bold, "now", 0, 3, VerbaFormatFlavour.Slack))
        assertEquals(VerbaFormatted("~now~", 1, 4), format(VerbaFormat.Strike, "now", 0, 3, VerbaFormatFlavour.Slack))
        assertEquals(VerbaFormatted("~~now~~", 2, 5), format(VerbaFormat.Strike, "now", 0, 3))
    }

    @Test
    fun `a list marks every selected line and a second tap clears it`() {
        val listed = format(VerbaFormat.BulletedList, "one\ntwo\nthree", 1, 6)
        assertEquals(VerbaFormatted("- one\n- two\nthree", 0, 11), listed)
        assertEquals(VerbaFormatted("one\ntwo\nthree", 0, 7), format(VerbaFormat.BulletedList, listed.text, listed.start, listed.end))
    }

    @Test
    fun `a numbered list counts its lines`() {
        assertEquals(VerbaFormatted("1. one\n2. two", 0, 13), format(VerbaFormat.NumberedList, "one\ntwo", 0, 7))
    }

    @Test
    fun `quote marks the line of the cursor and leaves the cursor at its end`() {
        assertEquals(VerbaFormatted("one\n> two", 9, 9), format(VerbaFormat.Quote, "one\ntwo", 5, 5))
    }

    @Test
    fun `a code block goes on its own lines`() {
        assertEquals(VerbaFormatted("run\n```\nls\n```\nnow", 8, 10), format(VerbaFormat.CodeBlock, "runlsnow", 3, 5))
        assertEquals(VerbaFormatted("```\n\n```", 4, 4), format(VerbaFormat.CodeBlock, "", 0, 0))
    }

    @Test
    fun `a mention starts with a space after a word`() {
        assertEquals(VerbaFormatted("Yes, @", 6, 6), VerbaFormatting.mentionStart("Yes,", 4, 4))
        assertEquals(VerbaFormatted("@", 1, 1), VerbaFormatting.mentionStart("", 0, 0))
    }

    @Test
    fun `an emoji replaces the selection`() {
        assertEquals(VerbaFormatted("ok 👍 then", 5, 5), VerbaFormatting.insert("ok no then", 3, 5, "👍"))
    }
}
