package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRecordAsk
import io.aiku.droid.data.api.VerbaRecordCard
import io.aiku.droid.data.api.openContext
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.data.api.VerbaRecordChip
import io.aiku.droid.data.api.recordCards
import io.aiku.droid.data.api.recordLinks
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.util.Currency
import java.util.Locale

data class VerbaRecordState(
    val webBase: String? = null,
    val cards: Map<String, VerbaRecordCard> = emptyMap(),
    val chips: Map<Long, List<VerbaRecordChip>> = emptyMap(),
) {
    fun cardsFor(text: String?): List<VerbaRecordCard> =
        VerbaRecordLinks.urlsIn(text, webBase).mapNotNull { cards[it] }.take(VerbaRecordLinks.CARDS_PER_MESSAGE)

    fun chipsFor(messageId: Long): List<VerbaRecordChip> = chips[messageId].orEmpty()
}

class VerbaRecordLoader(private val client: VerbaClient, private val source: String, private val scope: CoroutineScope) {

    private val mutableState = MutableStateFlow(VerbaRecordState(webBase = VerbaRecordLinks.webBaseOf(client.api.urlOf(""))))
    private val askedIds = mutableSetOf<Long>()
    private val askedUrls = mutableSetOf<String>()
    val state: StateFlow<VerbaRecordState> = mutableState.asStateFlow()

    fun load(messages: List<Pair<Long, String?>>) {
        val webBase = mutableState.value.webBase
        val ids = messages.map { it.first }.filter { it > 0 && askedIds.add(it) }
        val urls = messages.flatMap { VerbaRecordLinks.urlsIn(it.second, webBase).take(VerbaRecordLinks.CARDS_PER_MESSAGE) }.filter { askedUrls.add(it) }
        ids.chunked(VerbaRecordLinks.IDS_PER_REQUEST).forEach { chunk ->
            scope.launch {
                when (val result = client.recordLinks(source, chunk)) {
                    is GoodsOutResult.Loaded -> mutableState.update { it.copy(chips = it.chips + result.value) }
                    else -> askedIds.removeAll(chunk.toSet())
                }
            }
        }
        urls.chunked(VerbaRecordLinks.URLS_PER_REQUEST).forEach { chunk ->
            scope.launch {
                when (val result = client.recordCards(chunk)) {
                    is GoodsOutResult.Loaded -> mutableState.update { it.copy(cards = it.cards + result.value) }
                    else -> askedUrls.removeAll(chunk.toSet())
                }
            }
        }
    }
}

@Composable
@OptIn(ExperimentalLayoutApi::class)
fun VerbaRecordChips(chips: List<VerbaRecordChip>) {
    if (chips.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    val opener = rememberWebOpener()
    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        chips.forEach { chip ->
            val shape = RoundedCornerShape(999.dp)
            val url = chip.url
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier
                    .clip(shape)
                    .background(colors.surface)
                    .border(1.dp, colors.border, shape)
                    .then(if (url != null) Modifier.clickable(role = Role.Button) { opener(url) } else Modifier)
                    .padding(horizontal = 8.dp, vertical = 3.dp),
            ) {
                Icon(painter = painterResource(if (chip.isTicket) R.drawable.ic_verba_ticket else R.drawable.ic_fa_tasks_alt), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(12.dp))
                Text(text = chip.reference, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = if (url != null) colors.link else colors.text)
                chip.statusLabel?.let { Text(text = it, fontSize = 12.sp, color = colors.textSecondary) }
            }
        }
    }
}

@Composable
@OptIn(ExperimentalLayoutApi::class)
fun VerbaRecordCards(cards: List<VerbaRecordCard>, onAsk: ((VerbaRecordAsk) -> Unit)? = null) {
    if (cards.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    val opener = rememberWebOpener()
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        cards.forEach { card ->
            val shape = RoundedCornerShape(10.dp)
            val asks = card.asks
            Row(
                horizontalArrangement = Arrangement.spacedBy(10.dp),
                modifier = Modifier
                    .widthIn(max = 300.dp)
                    .clip(shape)
                    .background(colors.surface)
                    .border(1.dp, colors.border, shape)
                    .clickable(role = Role.Button) { opener(card.url) }
                    .padding(10.dp),
            ) {
                Icon(painter = painterResource(iconOf(card.kind)), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(20.dp))
                Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text(text = card.title.orEmpty(), fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                        card.status?.let { status ->
                            Text(
                                text = status,
                                fontSize = 11.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = colors.softInk,
                                modifier = Modifier.clip(RoundedCornerShape(999.dp)).background(colors.soft).padding(horizontal = 6.dp, vertical = 1.dp),
                            )
                        }
                    }
                    card.subtitle?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 13.sp, color = colors.text, maxLines = 2, overflow = TextOverflow.Ellipsis) }
                    val details = listOfNotNull(
                        card.context?.takeIf { it.isNotBlank() },
                        card.amount?.let { amountText(it.value, it.currency) },
                        VerbaTime.dayOf(card.date)?.toString(),
                    ) + card.figures.mapNotNull { figure -> figure.value?.let { "${figure.label} ${numberText(it)}" } }
                    if (details.isNotEmpty()) {
                        Text(text = details.joinToString(" · "), fontSize = 12.sp, color = colors.textSecondary, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                }
            }
            if (onAsk != null && asks.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    asks.forEach { ask ->
                        val askShape = RoundedCornerShape(6.dp)
                        Text(
                            text = stringResource(if (ask.isWarehouse) R.string.verba_record_ask_warehouse else R.string.verba_record_ask_crm),
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = colors.link,
                            modifier = Modifier
                                .heightIn(min = 32.dp)
                                .clip(askShape)
                                .background(colors.surface)
                                .border(1.dp, colors.border, askShape)
                                .clickable(role = Role.Button) { onAsk(ask) }
                                .padding(horizontal = 10.dp, vertical = 7.dp),
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun rememberVerbaRecordAsk(currentUlid: String?): (VerbaRecordAsk) -> Unit {
    val client = LocalVerbaClient.current
    val hub = LocalVerbaHub.current
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val asking = remember { mutableSetOf<VerbaRecordAsk>() }
    return remember(client, hub, navigator, currentUlid) {
        { ask ->
            if (asking.add(ask)) {
                scope.launch {
                    when (val result = client.openContext(ask.contextType, ask.contextId, ask.audience)) {
                        is GoodsOutResult.Loaded -> {
                            val conversation = result.value
                            hub.replaceConversation(conversation)
                            if (conversation.ulid != currentUlid) {
                                navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = conversation.contextLabel ?: conversation.name.orEmpty()))
                            }
                        }
                        else -> toasts.show((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_chat_failed), ToastKind.Error)
                    }
                    asking.remove(ask)
                }
            }
        }
    }
}

private fun iconOf(kind: String): Int = when (kind) {
    "order" -> R.drawable.ic_ui_order
    "customer" -> R.drawable.ic_ui_person
    "product" -> R.drawable.ic_ui_box
    "org_stock" -> R.drawable.ic_ui_sko
    "purchase_order" -> R.drawable.ic_ui_document
    "ticket" -> R.drawable.ic_verba_ticket
    "task" -> R.drawable.ic_fa_tasks_alt
    else -> R.drawable.ic_verba_link
}

private fun amountText(value: Double, currency: String?): String {
    val format = NumberFormat.getCurrencyInstance(Locale.getDefault())
    return runCatching {
        format.currency = Currency.getInstance(currency)
        format.format(value)
    }.getOrElse { listOfNotNull(numberText(value), currency).joinToString(" ") }
}

private fun numberText(value: Double): String = NumberFormat.getNumberInstance(Locale.getDefault()).format(value)
