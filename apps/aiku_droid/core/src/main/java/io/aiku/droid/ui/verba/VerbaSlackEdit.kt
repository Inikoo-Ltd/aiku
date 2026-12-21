package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive

data class VerbaSlackEditBox(val text: String, val codes: List<Pair<String, String>>)

object VerbaSlackEdits {
    private val markup = Regex("<[^<>]*>")
    private val person = Regex("""<@([UW][A-Z0-9]+)(?:\|([^>]*))?>""")
    private val channel = Regex("""<#(C[A-Z0-9]+)(?:\|([^>]*))?>""")
    private val everyone = Regex("""<!(here|channel|everyone)(?:\|[^>]*)?>""")
    private val group = Regex("""<!subteam\^[A-Z0-9]+\|@?([^>]+)>""")

    fun boxOf(stored: String, names: Map<String, String>): VerbaSlackEditBox {
        val written = markup.split(stored).map(::readable)
        val codes = mutableListOf<Pair<String, String>>()
        val text = StringBuilder(written.first())
        markup.findAll(stored).forEachIndexed { index, found ->
            val shown = nameOf(found.value, names)?.takeIf { name ->
                written.none { name in it } && codes.none { (known, code) -> known == name && code != found.value }
            }
            if (shown != null) {
                codes += shown to found.value
            }
            text.append(shown ?: found.value).append(written[index + 1])
        }
        return VerbaSlackEditBox(text.toString(), codes.distinct())
    }

    fun slackTextOf(edited: String, codes: List<Pair<String, String>>, chosen: List<VerbaSlackMentionable>): String =
        VerbaSlackMentions.replaceNames(edited, codes + chosen.map { "@" + VerbaSlackMentions.labelOf(it) to VerbaSlackMentions.tokenOf(it) })

    fun namesOf(message: VerbaSlackMessage, people: List<VerbaSlackMentionable>): Map<String, String> =
        namesIn(message.nodes) + people.filter { it.label.isNotBlank() }.associate { it.id to it.label }

    private fun nameOf(code: String, names: Map<String, String>): String? {
        person.matchEntire(code)?.let { found -> return (names[found.groupValues[1]] ?: found.groupValues[2].ifBlank { null })?.let { "@$it" } }
        channel.matchEntire(code)?.let { found -> return (names[found.groupValues[1]] ?: found.groupValues[2].ifBlank { null })?.let { "#$it" } }
        everyone.matchEntire(code)?.let { found -> return "@" + found.groupValues[1] }
        return group.matchEntire(code)?.let { "@" + it.groupValues[1] }
    }

    private fun readable(part: String): String = part.replace("&lt;", "<").replace("&gt;", ">").replace("&amp;", "&")

    private fun namesIn(element: JsonElement?): Map<String, String> = when (element) {
        is JsonArray -> element.fold(emptyMap()) { names, node -> names + namesIn(node) }
        is JsonObject -> {
            val id = (element["id"] as? JsonPrimitive)?.takeIf { it.isString }?.content
            val name = (element["name"] as? JsonPrimitive)?.takeIf { it.isString }?.content
            val type = (element["type"] as? JsonPrimitive)?.content
            val own = if (id != null && !name.isNullOrBlank() && type in NAMED) mapOf(id to name) else emptyMap()
            element.values.filterNot { it is JsonPrimitive }.fold(own) { names, child -> names + namesIn(child) }
        }
        else -> emptyMap()
    }

    private val NAMED = setOf("user", "channel")
}

object VerbaSlackGif {
    private val address = Regex("""^https://static\.klipy\.com/\S+\.(gif|webp)$""", RegexOption.IGNORE_CASE)

    fun urlOf(nodes: JsonElement?): String? {
        val inline = (nodes as? JsonArray).orEmpty().filterIsInstance<JsonObject>().flatMap { node ->
            if (typeOf(node) == "paragraph") (node["children"] as? JsonArray).orEmpty().filterIsInstance<JsonObject>() else listOf(node)
        }
        val link = inline.singleOrNull()?.takeIf { typeOf(it) == "link" } ?: return null
        return (link["url"] as? JsonPrimitive)?.takeIf { it.isString }?.content?.takeIf { address.matches(it) }
    }

    private fun typeOf(node: JsonObject): String? = (node["type"] as? JsonPrimitive)?.content
}

@Composable
fun VerbaSlackEditSheet(message: VerbaSlackMessage, write: VerbaSlackWrite?, writer: VerbaSlackWriter, onDismiss: () -> Unit) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val people = write?.people.orEmpty()
    var loaded by remember(message.id) { mutableStateOf<VerbaSlackEditBox?>(null) }
    var draft by remember(message.id) { mutableStateOf(VerbaDraft()) }
    var attempt by remember(message.id) { mutableIntStateOf(0) }
    var isLoading by remember(message.id) { mutableStateOf(true) }
    var isSaving by remember { mutableStateOf(false) }
    var isAskingEveryone by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(message.id, attempt) {
        isLoading = true
        problem = null
        when (val result = writer.ownText(message)) {
            is GoodsOutResult.Loaded -> {
                val box = VerbaSlackEdits.boxOf(result.value, VerbaSlackEdits.namesOf(message, people))
                loaded = box
                draft = VerbaDraft(text = box.text)
            }
            else -> problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed)
        }
        isLoading = false
    }

    val save = { isNotifyingEveryone: Boolean ->
        val text = VerbaSlackEdits.slackTextOf(draft.text, loaded?.codes.orEmpty(), draft.mentioned)
        isAskingEveryone = false
        if (!isNotifyingEveryone && VerbaSlackMentions.needsEveryoneConfirm(text, write?.memberCount)) {
            isAskingEveryone = true
        } else {
            isSaving = true
            problem = null
            writer.edit(message, text, isNotifyingEveryone) { delivery ->
                isSaving = false
                when (delivery) {
                    VerbaDelivery.Sent -> {
                        toasts.show(resources.getString(R.string.verba_edit_saved), ToastKind.Success)
                        onDismiss()
                    }
                    VerbaDelivery.AsksEveryone -> isAskingEveryone = true
                    is VerbaDelivery.Refused -> problem = delivery.reason ?: resources.getString(R.string.verba_edit_failed)
                    is VerbaDelivery.DoesNotFit -> Unit
                }
            }
        }
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_action_edit),
        onDismiss = onDismiss,
        footer = {
            val original = loaded
            if (original == null) {
                AikuButton(text = stringResource(R.string.states_try_again), isLoading = isLoading, enabled = !isLoading, modifier = Modifier.fillMaxWidth(), onClick = { attempt += 1 })
            } else {
                AikuButton(
                    text = stringResource(R.string.verba_edit_save),
                    enabled = draft.text.isNotBlank() && !VerbaTextLimit.Slack.isTooLong(draft.text) && draft.text.trim() != original.text.trim(),
                    isLoading = isSaving,
                    modifier = Modifier.fillMaxWidth(),
                    onClick = { save(false) },
                )
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (loaded != null) {
                PlainTextField(
                    value = draft.text,
                    onValueChange = {
                        draft = draft.typed(it)
                        problem = null
                    },
                    isMultiLine = true,
                    minHeight = 120.dp,
                )
                val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
                val matches = VerbaSlackMentions.queryOf(draft.text)?.let { query -> VerbaSlackMentions.matches(people, query) { hub.nameOf(null, it) } }.orEmpty()
                if (matches.isNotEmpty() && draft.text != loaded?.text) {
                    VerbaSlackMentionSuggestions(matches = matches, hub = hub, onPick = { draft = draft.mentioning(it) })
                }
                VerbaTextLimitLine(text = draft.text, limit = VerbaTextLimit.Slack)
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = LocalAikuColors.current.danger) }
        }
    }
    if (isAskingEveryone) {
        VerbaNotifyEveryoneDialog(onConfirm = { save(true) }, onDismiss = { isAskingEveryone = false })
    }
}
