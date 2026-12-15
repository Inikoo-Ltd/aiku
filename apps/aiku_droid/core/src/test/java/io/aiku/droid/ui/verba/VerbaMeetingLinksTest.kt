package io.aiku.droid.ui.verba

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class VerbaMeetingLinksTest {

    private val code = "aB3dE5fG7hJ9kL1mN3pQ5rS7"

    @Test
    fun `a meeting link opens the meeting from any aiku site`() {
        assertEquals(VerbaLinkTarget.Meeting(code), VerbaLinks.targetOf("https://app.aiku.io/meet/$code"))
        assertEquals(VerbaLinkTarget.Meeting(code), VerbaLinks.targetOf("https://app.aiku.test/meet/$code?from=chat"))
        assertEquals(VerbaLinkTarget.Meeting(code), VerbaLinks.targetOf("https://app.aiku.io/meet/$code/"))
    }

    @Test
    fun `a link that only looks like a meeting stays a web link`() {
        assertNull(VerbaLinks.targetOf("https://app.aiku.io/meet/short"))
        assertNull(VerbaLinks.targetOf("https://app.aiku.io/meet/${code}extra"))
        assertNull(VerbaLinks.targetOf("https://app.aiku.io/docs/meet/$code"))
    }

    @Test
    fun `links in a message are found without the punctuation around them`() {
        val text = "Join us (https://app.aiku.io/meet/$code). Notes: https://example.com/notes, thanks"

        val links = VerbaLinks.linksIn(text)

        assertEquals(listOf("https://app.aiku.io/meet/$code", "https://example.com/notes"), links.map { it.url })
        links.forEach { link -> assertEquals(link.url, text.substring(link.start, link.end)) }
    }

    @Test
    fun `a message without links has none`() {
        assertEquals(emptyList<VerbaTextLink>(), VerbaLinks.linksIn("See you at the meeting at 3"))
    }
}
