package io.aiku.droid.data.api

import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.longOrNull

object VerbaJson {
    val json = Json {
        ignoreUnknownKeys = true
        isLenient = true
        coerceInputValues = true
        explicitNulls = false
    }

    fun longListsOf(element: JsonElement?): Map<String, List<Long>> {
        val objectElement = element as? JsonObject ?: return emptyMap()
        return objectElement.mapValues { (_, value) ->
            (value as? JsonArray)?.mapNotNull { (it as? JsonPrimitive)?.longOrNull }.orEmpty()
        }
    }

    fun textOf(element: JsonElement?): String = when (element) {
        is JsonArray -> element.joinToString("") { textOf(it) }
        is JsonObject -> {
            val text = (element["text"] as? JsonPrimitive)?.takeIf { it.isString }?.content
            val label = (element["label"] as? JsonPrimitive)?.takeIf { it.isString }?.content
            val name = (element["name"] as? JsonPrimitive)?.takeIf { it.isString }?.content
            val type = (element["type"] as? JsonPrimitive)?.content
            when {
                text != null -> text
                label != null -> label
                type in MENTION_TYPES && name != null -> "@$name"
                type == "emoji" -> (element["unicode"] as? JsonPrimitive)?.content ?: ":$name:"
                type == "br" || type == "newline" -> "\n"
                else -> element.entries.filter { it.key in CHILD_KEYS }.joinToString("") { textOf(it.value) } + if (type in BLOCK_TYPES) "\n" else ""
            }
        }
        else -> ""
    }

    private val MENTION_TYPES = setOf("user", "mention", "channel", "usergroup")
    private val BLOCK_TYPES = setOf("paragraph", "header", "quote", "list", "item", "context")
    private val CHILD_KEYS = setOf("children", "elements", "nodes", "content", "items")

    fun stringsOf(element: JsonElement?): Map<String, String> {
        val objectElement = element as? JsonObject ?: return emptyMap()
        return objectElement.mapNotNull { (key, value) -> (value as? JsonPrimitive)?.takeIf { it.isString }?.let { key to it.content } }.toMap()
    }
}

object VerbaResponses {

    internal inline fun <reified T> parse(statusCode: Int, body: String): GoodsOutResult<T> = when (statusCode) {
        in 200..299 -> runCatching { VerbaJson.json.decodeFromString<T>(body) }
            .map { GoodsOutResult.Loaded(it) as GoodsOutResult<T> }
            .getOrElse { GoodsOutResult.ServerError(statusCode) }
        else -> GoodsOutResponses.failure(statusCode, body)
    }

    fun done(statusCode: Int, body: String): GoodsOutResult<Unit> = when (statusCode) {
        in 200..299 -> GoodsOutResult.Loaded(Unit)
        else -> GoodsOutResponses.failure(statusCode, body)
    }

    fun failure(statusCode: Int, body: String): GoodsOutResult<Nothing> =
        if (statusCode in REFUSALS && !isAnsweredByAiku(body)) GoodsOutResult.ServerError(statusCode) else GoodsOutResponses.failure(statusCode, body)

    private fun isAnsweredByAiku(body: String): Boolean =
        runCatching { (VerbaJson.json.parseToJsonElement(body) as? JsonObject)?.containsKey("message") }.getOrNull() == true

    private val REFUSALS = setOf(403, 404)

    fun mobilePathOf(webUrl: String): String? {
        val marker = "/vx/"
        val index = webUrl.indexOf(marker)
        return if (index < 0) null else webUrl.substring(index + marker.length)
    }
}
