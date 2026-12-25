package io.aiku.droid.data.settings

import io.aiku.droid.R
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class AppLanguageTest {

    @Test
    fun `the app offers exactly the 30 Aiku locales with English first`() {
        val aikuLocales = listOf(
            "en", "bg", "cs", "da", "de", "el", "es", "et", "fi", "fr", "hi", "hr", "hu", "id", "it",
            "ja", "lt", "lv", "nb", "ne", "nl", "pl", "pt", "ro", "sk", "sl", "sv", "tr", "uk", "zh-Hans",
        )

        assertEquals(aikuLocales, AppLanguage.entries.map { it.tag })
        AppLanguage.entries.forEach { language -> assertEquals(language, AppLanguage.ofTag(language.tag)) }
    }

    @Test
    fun `phone locales with a region or a legacy code match their Aiku language`() {
        assertEquals(AppLanguage.Slovak, AppLanguage.ofTag("sk-SK"))
        assertEquals(AppLanguage.Slovak, AppLanguage.ofTag("SK"))
        assertEquals(AppLanguage.Portuguese, AppLanguage.ofTag("pt-BR"))
        assertEquals(AppLanguage.Spanish, AppLanguage.ofTag("es_419"))
        assertEquals(AppLanguage.Indonesian, AppLanguage.ofTag("in"))
        assertEquals(AppLanguage.Indonesian, AppLanguage.ofTag("id-ID"))
        assertEquals(AppLanguage.English, AppLanguage.ofTag("en-GB"))
        assertEquals(AppLanguage.Norwegian, AppLanguage.ofTag("nb-NO"))
        assertEquals(AppLanguage.Norwegian, AppLanguage.ofTag("no-NO"))
        assertEquals(AppLanguage.Greek, AppLanguage.ofTag("el-GR"))
    }

    @Test
    fun `only simplified Chinese matches zh-Hans`() {
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh-Hans-CN"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh-CN"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh"))
        assertNull(AppLanguage.ofTag("zh-TW"))
        assertNull(AppLanguage.ofTag("zh-Hant-HK"))
    }

    @Test
    fun `languages Aiku does not offer and blank tags match nothing`() {
        assertNull(AppLanguage.ofTag("th-TH"))
        assertNull(AppLanguage.ofTag("ko-KR"))
        assertNull(AppLanguage.ofTag(""))
        assertNull(AppLanguage.ofTag(null))
    }

    @Test
    fun `the default is the first phone language Aiku offers, else English`() {
        assertEquals(AppLanguage.Slovak, AppLanguage.defaultFor(listOf("sk-SK", "en-GB")))
        assertEquals(AppLanguage.German, AppLanguage.defaultFor(listOf("th-TH", "de-AT")))
        assertEquals(AppLanguage.English, AppLanguage.defaultFor(listOf("th-TH")))
        assertEquals(AppLanguage.English, AppLanguage.defaultFor(emptyList()))
    }

    @Test
    fun `an account language matches only one of the 30 codes exactly`() {
        assertEquals(AppLanguage.German, AppLanguage.ofAccountCode("de"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofAccountCode("zh-Hans"))
        assertEquals(AppLanguage.Indonesian, AppLanguage.ofAccountCode("id"))
        assertEquals(AppLanguage.Norwegian, AppLanguage.ofAccountCode("nb"))
        assertNull(AppLanguage.ofAccountCode("no"))
        assertNull(AppLanguage.ofAccountCode("de-AT"))
        assertNull(AppLanguage.ofAccountCode("zh"))
        assertNull(AppLanguage.ofAccountCode("th"))
        assertNull(AppLanguage.ofAccountCode(""))
        assertNull(AppLanguage.ofAccountCode(null))
    }

    @Test
    fun `each language is listed by its own name`() {
        assertEquals(R.string.app_language_sk_native, AppLanguage.Slovak.nativeName)
        assertEquals(R.string.app_language_es_native, AppLanguage.Spanish.nativeName)
        assertEquals(R.string.app_language_zh_hans_native, AppLanguage.ChineseSimplified.nativeName)
    }
}
