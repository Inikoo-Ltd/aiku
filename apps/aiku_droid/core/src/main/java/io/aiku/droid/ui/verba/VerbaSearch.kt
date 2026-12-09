package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import java.time.LocalDate

@Serializable
data class VerbaSearchSegment(val text: String = "", val hit: Boolean = false)

@Serializable
data class VerbaSearchChannel(val id: Long, val name: String? = null)

@Serializable
data class VerbaSearchAuthor(val name: String? = null, val avatar: VerbaAvatar? = null)

@Serializable
data class VerbaSearchHit(
    val id: Long,
    val channel: VerbaSearchChannel? = null,
    val author: VerbaSearchAuthor = VerbaSearchAuthor(),
    @SerialName("sent_at") val sentAt: String? = null,
    val segments: List<VerbaSearchSegment> = emptyList(),
    val url: String? = null,
)

@Serializable
data class VerbaSearchPage(
    val data: List<VerbaSearchHit> = emptyList(),
    @SerialName("next_cursor") val nextCursor: String? = null,
    @SerialName("too_short") val isTooShort: Boolean = false,
)

suspend fun VerbaClient.searchSlack(query: String): GoodsOutResult<VerbaSearchPage> = getAs("slack-search", listOf("q" to query))

data class VerbaSearchUiState(
    val query: String = "",
    val hits: List<VerbaSearchHit> = emptyList(),
    val isSearching: Boolean = false,
    val isTooShort: Boolean = false,
    val hasFailed: Boolean = false,
)

class VerbaSearchViewModel(private val client: VerbaClient) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSearchUiState())
    val state: StateFlow<VerbaSearchUiState> = mutableState.asStateFlow()

    private var searchJob: Job? = null

    fun onQuery(query: String) {
        mutableState.update { it.copy(query = query) }
        searchJob?.cancel()
        val trimmed = query.trim()
        if (trimmed.length < MIN_QUERY) {
            mutableState.update { it.copy(hits = emptyList(), isSearching = false, isTooShort = trimmed.isNotEmpty(), hasFailed = false) }
            return
        }
        searchJob = viewModelScope.launch {
            delay(DEBOUNCE_MILLIS)
            mutableState.update { it.copy(isSearching = true, isTooShort = false) }
            when (val result = client.searchSlack(trimmed)) {
                is GoodsOutResult.Loaded -> mutableState.update { it.copy(hits = result.value.data, isTooShort = result.value.isTooShort, isSearching = false, hasFailed = false) }
                else -> mutableState.update { it.copy(isSearching = false, hasFailed = true) }
            }
        }
    }

    companion object {
        const val MIN_QUERY = 3
        const val DEBOUNCE_MILLIS = 350L
    }
}

@Composable
fun VerbaSearchScreen() {
    val client = LocalVerbaClient.current
    val search: VerbaSearchViewModel = viewModel(key = "verba-search", factory = viewModelFactory { initializer { VerbaSearchViewModel(client) } })
    val state by search.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val opener = rememberVerbaLinkOpener()
    val colors = LocalAikuColors.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: LocalStaff.current.userId
    val query = state.query.trim()
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)

    LaunchedEffect(Unit) { search.onQuery(state.query) }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_search_title)) },
        activeTab = MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(top = 12.dp, bottom = 16.dp),
    ) {
        SearchField(value = state.query, onValueChange = search::onQuery, placeholder = stringResource(R.string.verba_search_hint), modifier = Modifier.padding(horizontal = 16.dp))
        if (query.isEmpty()) {
            return@AppScreen
        }
        val chats = hub.conversations
            .map { it to conversationTitle(it, myId, hub) }
            .filter { (_, title) -> title.contains(query, ignoreCase = true) }
            .take(MAX_CHATS)
        val people = hub.coworkers.filter { hub.nameOf(it.id, it.name).contains(query, ignoreCase = true) }.take(MAX_PEOPLE)

        if (chats.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_search_chats), modifier = Modifier.padding(horizontal = 16.dp))
            Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                chats.forEachIndexed { index, (conversation, title) ->
                    if (index > 0) {
                        RowDivider()
                    }
                    VerbaChatRow(
                        title = title,
                        preview = conversationPreview(conversation, myId, hub),
                        time = VerbaTime.listLabel(conversation.lastMessageAt, today, yesterday),
                        unread = conversation.unreadCount,
                        isStarred = conversation.starKey in hub.starred,
                        onClick = { navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = title)) },
                        onToggleStar = null,
                        leading = {
                            when {
                                conversation.isOps -> VerbaContextBadge(contextType = conversation.contextType)
                                conversation.isDirect -> VerbaAvatar(name = title, url = conversation.participants.firstOrNull { it.id != myId }?.avatar?.url)
                                else -> VerbaChannelBadge(isPrivate = !conversation.isOpen)
                            }
                        },
                    )
                }
            }
        }
        if (people.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_search_people), modifier = Modifier.padding(horizontal = 16.dp))
            VerbaPeopleList(people = people, hub = hub)
        }
        GroupLabel(text = stringResource(R.string.verba_search_messages), modifier = Modifier.padding(horizontal = 16.dp))
        when {
            state.isTooShort -> VerbaSearchNote(text = stringResource(R.string.verba_search_too_short))
            state.hasFailed -> VerbaSearchNote(text = stringResource(R.string.verba_search_failed))
            state.isSearching && state.hits.isEmpty() -> Unit
            state.hits.isEmpty() && chats.isEmpty() && people.isEmpty() -> VerbaSearchNote(text = stringResource(R.string.verba_search_nothing))
            else -> Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                state.hits.forEachIndexed { index, hit ->
                    if (index > 0) {
                        RowDivider()
                    }
                    VerbaSearchHitRow(hit = hit, time = VerbaTime.listLabel(hit.sentAt, today, yesterday), onClick = { opener(hit.url, hit.channel?.name?.let { "#$it" }.orEmpty()) })
                }
            }
        }
    }
}

@Composable
private fun VerbaSearchNote(text: String) {
    Text(text = text, fontSize = 14.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.padding(horizontal = 16.dp))
}

@Composable
private fun VerbaSearchHitRow(hit: VerbaSearchHit, time: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val author = hit.author.name.orEmpty()
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onClick).padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        VerbaAvatar(name = author, url = hit.author.avatar?.url, size = 36.dp)
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(text = author, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                hit.channel?.name?.let { Text(text = "#$it", fontSize = 12.sp, color = colors.textSecondary, maxLines = 1) }
                Text(text = time, fontSize = 12.sp, color = colors.textTertiary)
            }
            Text(
                text = buildAnnotatedString {
                    hit.segments.forEach { segment ->
                        if (segment.hit) {
                            withStyle(SpanStyle(background = colors.cautionSoft, fontWeight = FontWeight.SemiBold)) { append(segment.text) }
                        } else {
                            append(segment.text)
                        }
                    }
                },
                fontSize = 14.sp,
                color = colors.text,
                maxLines = 3,
                overflow = TextOverflow.Ellipsis,
            )
        }
    }
}

private const val MAX_CHATS = 10
private const val MAX_PEOPLE = 10
