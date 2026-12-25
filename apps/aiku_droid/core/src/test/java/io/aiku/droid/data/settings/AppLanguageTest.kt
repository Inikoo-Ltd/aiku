package io.aiku.droid.data.settings

import io.aiku.droid.R
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class AppLanguageTest {

    @Test
    fun `the app offers exactly the 37 Aiku locales written left to right with English first`() {
        val aikuLocales = listOf(
            "en", "bg", "bn", "cs", "da", "de", "el", "es", "et", "fi", "fr", "hi", "hr", "hu", "id", "it", "ja", "ko", "lt",
            "lv", "ms", "nb", "ne", "nl", "pl", "pt", "ro", "ru", "sk", "sl", "sv", "th", "tr", "uk", "vi", "zh-Hans", "zh-Hant",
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
        assertEquals(AppLanguage.Thai, AppLanguage.ofTag("th-TH"))
        assertEquals(AppLanguage.Korean, AppLanguage.ofTag("ko-KR"))
        assertEquals(AppLanguage.Bengali, AppLanguage.ofTag("bn-BD"))
    }

    @Test
    fun `Chinese matches the simplified or the traditional script by script, then by region`() {
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh-Hans-CN"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh-CN"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofTag("zh-Hans-TW"))
        assertEquals(AppLanguage.ChineseTraditional, AppLanguage.ofTag("zh-TW"))
        assertEquals(AppLanguage.ChineseTraditional, AppLanguage.ofTag("zh-Hant-HK"))
        assertEquals(AppLanguage.ChineseTraditional, AppLanguage.ofTag("zh-Hant"))
        assertNull(AppLanguage.ofTag("zh-Latn"))
    }

    @Test
    fun `languages Aiku does not offer and blank tags match nothing`() {
        assertNull(AppLanguage.ofTag("ar-AE"))
        assertNull(AppLanguage.ofTag("he-IL"))
        assertNull(AppLanguage.ofTag("ur-PK"))
        assertNull(AppLanguage.ofTag("sw-KE"))
        assertNull(AppLanguage.ofTag(""))
        assertNull(AppLanguage.ofTag(null))
    }

    @Test
    fun `the default is the first phone language Aiku offers, else English`() {
        assertEquals(AppLanguage.Slovak, AppLanguage.defaultFor(listOf("sk-SK", "en-GB")))
        assertEquals(AppLanguage.German, AppLanguage.defaultFor(listOf("ar-AE", "de-AT")))
        assertEquals(AppLanguage.English, AppLanguage.defaultFor(listOf("ar-AE")))
        assertEquals(AppLanguage.English, AppLanguage.defaultFor(emptyList()))
    }

    @Test
    fun `an account language matches only one of the 37 codes exactly`() {
        assertEquals(AppLanguage.German, AppLanguage.ofAccountCode("de"))
        assertEquals(AppLanguage.ChineseSimplified, AppLanguage.ofAccountCode("zh-Hans"))
        assertEquals(AppLanguage.Indonesian, AppLanguage.ofAccountCode("id"))
        assertEquals(AppLanguage.Norwegian, AppLanguage.ofAccountCode("nb"))
        assertNull(AppLanguage.ofAccountCode("no"))
        assertNull(AppLanguage.ofAccountCode("de-AT"))
        assertNull(AppLanguage.ofAccountCode("zh"))
        assertEquals(AppLanguage.ChineseTraditional, AppLanguage.ofAccountCode("zh-Hant"))
        assertNull(AppLanguage.ofAccountCode("ar"))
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
