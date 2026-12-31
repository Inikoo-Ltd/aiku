package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.isImeVisible
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalSoftwareKeyboardController
import androidx.compose.ui.platform.LocalWindowInfo
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.AnnotatedString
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
import io.aiku.droid.ui.clocking.HrDatePickerDialog
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.Job
import kotlinx.coroutines.async
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

@Serializable
data class VerbaSearchSegment(val text: String = "", val hit: Boolean = false)

@Serializable
data class VerbaSearchChannel(val id: Long, val name: String? = null)

@Serializable
data class VerbaSearchAuthor(@SerialName("user_id") val userId: Long? = null, val name: String? = null, val avatar: VerbaAvatar? = null)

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

data class VerbaSearchUiState(
    val query: String = "",
    val filter: VerbaSearchFilter = VerbaSearchFilter(),
    val verbaHits: List<VerbaMessageHit> = emptyList(),
    val deskHits: List<VerbaSearchHit> = emptyList(),
    val deskCursor: String? = null,
    val isSearching: Boolean = false,
    val isLoadingMore: Boolean = false,
    val isTooShort: Boolean = false,
    val hasFailed: Boolean = false,
) {
    val found: List<VerbaFoundMessage> get() = VerbaSearchRules.merged(verbaHits, deskHits)
}

class VerbaSearchViewModel(private val client: VerbaClient, initialFilter: VerbaSearchFilter) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaSearchUiState(filter = initialFilter))
    val state: StateFlow<VerbaSearchUiState> = mutableState.asStateFlow()

    private var searchJob: Job? = null
    private var slackIdsByUserId: Map<Long, String>? = null
    private var searchedPersonSlackId: String? = null

    fun onQuery(query: String) {
        mutableState.update { it.copy(query = query) }
        search(isTyping = true)
    }

    fun onFilter(filter: VerbaSearchFilter) {
        mutableState.update { it.copy(filter = filter) }
        search(isTyping = false)
    }

    private fun search(isTyping: Boolean) {
        searchJob?.cancel()
        val current = mutableState.value
        val words = current.query.trim()
        val isTooShort = VerbaSearchRules.isTooShort(words)
        if (isTooShort || (words.isEmpty() && !current.filter.hasAnyChoice)) {
            mutableState.update { it.copy(verbaHits = emptyList(), deskHits = emptyList(), deskCursor = null, isSearching = false, isLoadingMore = false, isTooShort = isTooShort, hasFailed = false) }
            return
        }
        searchJob = viewModelScope.launch {
            if (isTyping) {
                delay(DEBOUNCE_MILLIS)
            }
            mutableState.update { it.copy(isSearching = true, isLoadingMore = false, isTooShort = false) }
            val filter = current.filter
            val personSlackId = filter.person?.takeIf { !it.isMe }?.let { slackIdOf(it.userId) }
            searchedPersonSlackId = personSlackId
            val plan = VerbaSearchRules.plan(words, filter, personSlackId)
            val verbaSearch = async {
                when {
                    plan.inChatUlid != null -> client.searchConversation(plan.inChatUlid, words)
                    plan.verbaParameters != null -> client.searchMessages(plan.verbaParameters)
                    else -> null
                }
            }
            val deskSearch = async { plan.slackParameters?.let { client.searchSlack(it) } }
            val verbaResult = verbaSearch.await()
            val deskResult = deskSearch.await()
            val verbaHits = VerbaSearchRules.placed((verbaResult as? GoodsOutResult.Loaded)?.value?.items.orEmpty(), filter.place)
            val deskPage = (deskResult as? GoodsOutResult.Loaded)?.value
            mutableState.update {
                it.copy(
                    verbaHits = verbaHits,
                    deskHits = deskPage?.data.orEmpty(),
                    deskCursor = deskPage?.nextCursor,
                    isTooShort = deskPage?.isTooShort == true && verbaHits.isEmpty(),
                    isSearching = false,
                    hasFailed = (verbaResult != null && verbaResult !is GoodsOutResult.Loaded) || (deskResult != null && deskResult !is GoodsOutResult.Loaded),
                )
            }
        }
    }

    fun showMoreFromDesks() {
        val current = mutableState.value
        val cursor = current.deskCursor ?: return
        if (current.isLoadingMore || current.isSearching) {
            return
        }
        searchJob = viewModelScope.launch {
            mutableState.update { it.copy(isLoadingMore = true) }
            val parameters = VerbaSearchRules.slackParameters(current.query.trim(), current.filter, searchedPersonSlackId, cursor)
            when (val result = client.searchSlack(parameters)) {
                is GoodsOutResult.Loaded -> mutableState.update { state ->
                    state.copy(deskHits = (state.deskHits + result.value.data).distinctBy { it.id }, deskCursor = result.value.nextCursor, isLoadingMore = false)
                }
                else -> mutableState.update { it.copy(isLoadingMore = false, hasFailed = true) }
            }
        }
    }

    private suspend fun slackIdOf(userId: Long): String? {
        val known = slackIdsByUserId ?: when (val result = client.slackPeople()) {
            is GoodsOutResult.Loaded -> VerbaSearchRules.slackIdsByUserId(result.value).also { slackIdsByUserId = it }
            else -> emptyMap()
        }
        return known[userId]
    }

    companion object {
        const val DEBOUNCE_MILLIS = 350L
    }
}

private enum class VerbaSearchPicker { Place, Person, Mentioned, After, Before }

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaSearchScreen(route: VerbaSearchRoute = VerbaSearchRoute()) {
    val client = LocalVerbaClient.current
    val searchKey = "verba-search-${route.conversationUlid ?: route.slackChannelId ?: "everywhere"}"
    val search: VerbaSearchViewModel = viewModel(key = searchKey, factory = viewModelFactory { initializer { VerbaSearchViewModel(client, VerbaSearchRules.filterFor(route)) } })
    val state by search.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val opener = rememberVerbaLinkOpener()
    val colors = LocalAikuColors.current
    val staff = LocalStaff.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    val myName = hub.settings?.chatName?.takeIf { it.isNotBlank() } ?: staff.displayName
    val query = state.query.trim()
    val filter = state.filter
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    var picker by remember { mutableStateOf<VerbaSearchPicker?>(null) }

    val searchFocus = remember { FocusRequester() }
    val windowInfo = LocalWindowInfo.current
    val keyboard = LocalSoftwareKeyboardController.current
    var hasOpenedKeyboard by rememberSaveable { mutableStateOf(false) }

    LaunchedEffect(Unit) { search.onFilter(state.filter) }
    LaunchedEffect(Unit) {
        if (!hasOpenedKeyboard) {
            snapshotFlow { windowInfo.isWindowFocused }.first { it }
            searchFocus.requestFocus()
            keyboard?.show()
            hasOpenedKeyboard = true
        }
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_search_title)) },
        modifier = Modifier.imePadding(),
        activeTab = MainTab.Verba,
        showBar = !WindowInsets.isImeVisible,
        spacing = 12.dp,
        contentPadding = PaddingValues(top = 12.dp, bottom = 16.dp),
    ) {
        SearchField(value = state.query, onValueChange = search::onQuery, placeholder = stringResource(R.string.verba_search_hint), modifier = Modifier.focusRequester(searchFocus).padding(horizontal = 16.dp))
        VerbaSearchFilterChips(
            filter = filter,
            me = VerbaSearchPerson(userId = myId, name = myName, isMe = true),
            onPick = { picker = it },
            onChange = search::onFilter,
        )
        verbaOnlyChoiceOf(filter)?.let { choice ->
            VerbaSearchNote(text = stringResource(R.string.verba_search_verba_only_note, stringResource(choice)))
        }
        if (query.isEmpty() && !filter.hasAnyChoice) {
            return@AppScreen
        }
        val isMatchingNames = query.isNotEmpty() && !filter.hasAnyChoice
        val chats = if (!isMatchingNames) emptyList() else hub.conversations
            .map { it to conversationTitle(it, myId, hub) }
            .filter { (conversation, title) -> title.contains(query, ignoreCase = true) || VerbaListing.matches(conversation, query, hub) }
            .take(MAX_CHATS)
        val people = if (!isMatchingNames) emptyList() else VerbaListing.peopleFound(hub, query, chats.map { it.first }).take(MAX_PEOPLE)
        val found = state.found

        if (chats.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_search_chats), modifier = Modifier.padding(horizontal = 16.dp))
            Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                chats.forEachIndexed { index, (conversation, title) ->
                    if (index > 0) {
                        RowDivider()
                    }
                    VerbaChatRow(
                        title = title,
                        marks = hub.nameMarksOf(VerbaListing.partnerOf(conversation, myId)),
                        preview = conversationPreview(conversation, myId, hub),
                        time = VerbaTime.listLabel(hub.lastActivityOf(conversation), today, yesterday),
                        unread = hub.badgeOf(conversation),
                        isUnread = hub.isUnread(conversation) && !conversation.isMuted,
                        hasMention = hub.hasMention(conversation),
                        isMuted = conversation.isMuted,
                        isStarred = conversation.starKey in hub.starred,
                        onClick = { navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = title)) },
                        onToggleStar = null,
                        leading = {
                            when {
                                conversation.isOps -> VerbaContextBadge(contextType = conversation.contextType)
                                conversation.isDirect -> VerbaConversationAvatar(conversation = conversation, myId = myId, hub = hub)
                                else -> VerbaDeskPhoto(url = conversation.image?.url, whenMissing = { VerbaChannelBadge(isPrivate = !conversation.isOpen) })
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
            state.hasFailed && found.isEmpty() -> VerbaSearchNote(text = stringResource(R.string.verba_search_failed))
            state.isSearching && found.isEmpty() -> Unit
            found.isEmpty() -> VerbaSearchNote(text = stringResource(R.string.verba_search_nothing))
            else -> Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                found.forEachIndexed { index, message ->
                    if (index > 0) {
                        RowDivider()
                    }
                    val time = VerbaTime.listLabel(message.sentAt, today, yesterday)
                    when (message) {
                        is VerbaFoundMessage.InVerba -> VerbaSearchHitRow(
                            author = hub.nameOf(message.hit.userId, message.hit.author.orEmpty()),
                            avatarUrl = message.hit.userId?.let(hub::avatarOf),
                            place = verbaHitPlaceLabel(VerbaSearchRules.placeOf(message.hit.copy(where = VerbaSearchRules.titleOf(message.hit, hub)), myId)),
                            time = time,
                            text = highlightedWords(message.hit.text, query, colors.cautionSoft),
                            onClick = {
                                message.hit.conversationUlid?.let { ulid ->
                                    navigator.open(VerbaChatRoute(ulid = ulid, title = VerbaSearchRules.titleOf(message.hit, hub), messageId = message.hit.messageId))
                                }
                            },
                        )
                        is VerbaFoundMessage.InDesk -> VerbaSearchHitRow(
                            author = hub.nameOf(message.hit.author.userId, message.hit.author.name.orEmpty()),
                            avatarUrl = message.hit.author.avatar?.url,
                            place = message.hit.channel?.name?.let { "#$it" },
                            time = time,
                            text = highlightedSegments(message.hit.segments, colors.cautionSoft),
                            onClick = { opener(message.hit.url, message.hit.channel?.name?.let { "#$it" }.orEmpty()) },
                        )
                    }
                }
            }
        }
        if (state.deskCursor != null && found.isNotEmpty()) {
            AikuButton(
                text = stringResource(R.string.verba_search_more_from_desks),
                onClick = search::showMoreFromDesks,
                style = ButtonStyle.Outline,
                isLoading = state.isLoadingMore,
                height = 44.dp,
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
            )
        }
    }

    when (picker) {
        VerbaSearchPicker.Place -> VerbaSearchPlaceSheet(
            hub = hub,
            myId = myId,
            onPick = { place ->
                picker = null
                search.onFilter(filter.copy(place = place))
            },
            onDismiss = { picker = null },
        )
        VerbaSearchPicker.Mentioned -> VerbaSearchPersonSheet(
            title = stringResource(R.string.verba_activity_mentions),
            hub = hub,
            myId = myId,
            onPick = { person ->
                picker = null
                search.onFilter(filter.copy(mentions = person))
            },
            onDismiss = { picker = null },
        )
        VerbaSearchPicker.Person -> VerbaSearchPersonSheet(
            title = stringResource(R.string.verba_search_from),
            hub = hub,
            myId = myId,
            onPick = { person ->
                picker = null
                search.onFilter(filter.copy(person = person))
            },
            onDismiss = { picker = null },
        )
        VerbaSearchPicker.After -> HrDatePickerDialog(
            initial = filter.after ?: today,
            yearRange = (today.year - YEARS_BACK)..today.year,
            isSelectable = { date -> !date.isAfter(today) && filter.before?.let { date.isBefore(it) } != false },
            onPick = { date -> search.onFilter(filter.copy(after = date)) },
            onDismiss = { picker = null },
        )
        VerbaSearchPicker.Before -> HrDatePickerDialog(
            initial = filter.before ?: today,
            yearRange = (today.year - YEARS_BACK)..(today.year + 1),
            isSelectable = { date -> filter.after?.let { date.isAfter(it) } != false },
            onPick = { date -> search.onFilter(filter.copy(before = date)) },
            onDismiss = { picker = null },
        )
        null -> Unit
    }
}

@Composable
private fun verbaHitPlaceLabel(place: VerbaHitPlace): String? = when (place) {
    is VerbaHitPlace.Named -> place.title.takeIf { it.isNotBlank() }
    is VerbaHitPlace.VerbsWith -> stringResource(R.string.verba_search_verbs_with, place.name)
    VerbaHitPlace.VerbsWithYou -> stringResource(R.string.verba_search_verbs_with_you)
}

private fun highlightedWords(text: String, query: String, background: Color): AnnotatedString = buildAnnotatedString {
    append(text)
    VerbaSearchRules.wordRanges(text, query).forEach { range ->
        addStyle(SpanStyle(background = background, fontWeight = FontWeight.SemiBold), range.first, range.last + 1)
    }
}

private fun highlightedSegments(segments: List<VerbaSearchSegment>, background: Color): AnnotatedString = buildAnnotatedString {
    segments.forEach { segment ->
        if (segment.hit) {
            withStyle(SpanStyle(background = background, fontWeight = FontWeight.SemiBold)) { append(segment.text) }
        } else {
            append(segment.text)
        }
    }
}

@Composable
private fun VerbaSearchFilterChips(filter: VerbaSearchFilter, me: VerbaSearchPerson, onPick: (VerbaSearchPicker) -> Unit, onChange: (VerbaSearchFilter) -> Unit) {
    val anyDate = stringResource(R.string.verba_search_any_date)
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
    ) {
        VerbaSearchChip(
            label = stringResource(R.string.verba_search_in),
            value = filter.place?.title ?: stringResource(R.string.verba_search_everywhere),
            isSet = filter.place != null,
            onClick = { onPick(VerbaSearchPicker.Place) },
            onClear = { onChange(filter.copy(place = null)) },
        )
        VerbaSearchChip(
            label = stringResource(R.string.verba_search_from),
            value = filter.person?.takeIf { !it.isMe }?.name ?: stringResource(R.string.verba_search_anyone),
            isSet = filter.person != null && !filter.isFromMe,
            onClick = { onPick(VerbaSearchPicker.Person) },
            onClear = { onChange(filter.copy(person = null)) },
        )
        VerbaSearchChip(
            label = null,
            value = stringResource(R.string.verba_search_from_me),
            isSet = filter.isFromMe,
            onClick = { onChange(filter.copy(person = if (filter.isFromMe) null else me)) },
        )
        VerbaSearchChip(
            label = stringResource(R.string.verba_activity_mentions),
            value = filter.mentions?.takeIf { !it.isMe }?.name ?: stringResource(R.string.verba_search_anyone),
            isSet = filter.mentions != null && !filter.mentionsMe,
            onClick = { onPick(VerbaSearchPicker.Mentioned) },
            onClear = { onChange(filter.copy(mentions = null)) },
        )
        VerbaSearchChip(
            label = null,
            value = stringResource(R.string.verba_search_mentions_me),
            isSet = filter.mentionsMe,
            onClick = { onChange(filter.copy(mentions = if (filter.mentionsMe) null else me)) },
        )
        VerbaSearchChip(
            label = stringResource(R.string.verba_search_after),
            value = filter.after?.let(::searchDateText) ?: anyDate,
            isSet = filter.after != null,
            onClick = { onPick(VerbaSearchPicker.After) },
            onClear = { onChange(filter.copy(after = null)) },
        )
        VerbaSearchChip(
            label = stringResource(R.string.verba_search_before),
            value = filter.before?.let(::searchDateText) ?: anyDate,
            isSet = filter.before != null,
            onClick = { onPick(VerbaSearchPicker.Before) },
            onClear = { onChange(filter.copy(before = null)) },
        )
        VerbaSearchChip(
            label = null,
            value = stringResource(R.string.verba_search_has_file),
            isSet = filter.hasFile,
            onClick = { onChange(filter.copy(hasFile = !filter.hasFile)) },
        )
        VerbaSearchChip(
            label = null,
            value = stringResource(R.string.verba_search_has_link),
            isSet = filter.hasLink,
            onClick = { onChange(filter.copy(hasLink = !filter.hasLink)) },
        )
    }
}

private fun verbaOnlyChoiceOf(filter: VerbaSearchFilter): Int? = when {
    filter.isFromMe -> R.string.verba_search_from_me
    filter.mentionsMe -> R.string.verba_search_mentions_me
    filter.mentions != null -> R.string.verba_activity_mentions
    filter.hasLink -> R.string.verba_search_has_link
    else -> null
}

private fun searchDateText(date: LocalDate): String = date.format(DateTimeFormatter.ofLocalizedDate(FormatStyle.MEDIUM))

@Composable
private fun VerbaSearchChip(label: String?, value: String, isSet: Boolean, onClick: () -> Unit, onClear: (() -> Unit)? = null) {
    val colors = LocalAikuColors.current
    val pill = RoundedCornerShape(999.dp)
    val canClear = isSet && onClear != null
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .heightIn(min = 34.dp)
            .clip(pill)
            .background(if (isSet) colors.soft else colors.surface)
            .border(1.dp, if (isSet) colors.softBorder else colors.borderStrong, pill)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(start = 12.dp, end = if (canClear) 4.dp else 12.dp),
    ) {
        label?.let { Text(text = it, fontSize = 13.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary, maxLines = 1) }
        Text(
            text = value,
            fontSize = 13.sp,
            fontWeight = FontWeight.SemiBold,
            color = when {
                isSet -> colors.softInk
                label == null -> colors.textSecondary
                else -> colors.textTertiary
            },
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.widthIn(max = 180.dp),
        )
        onClear?.takeIf { isSet }?.let { clear ->
            Icon(
                painter = painterResource(R.drawable.ic_ui_close),
                contentDescription = stringResource(R.string.verba_search_clear),
                tint = colors.softInk,
                modifier = Modifier.size(26.dp).clip(pill).clickable(role = Role.Button, onClick = clear).padding(5.dp),
            )
        }
    }
}

@Composable
private fun VerbaSearchPlaceSheet(hub: VerbaHubState, myId: Long, onPick: (VerbaSearchPlace?) -> Unit, onDismiss: () -> Unit) {
    var query by remember { mutableStateOf("") }
    val chats = hub.conversations.filter { !it.isAlertsFeed }.map { VerbaSearchPlace.Chat(ulid = it.ulid, title = conversationTitle(it, myId, hub)) to it }
    val desks = hub.deskChannels.map { VerbaSearchPlace.Desk(channelId = it.id, title = "#${it.name.orEmpty()}") }
    val isShown = { place: VerbaSearchPlace -> query.isBlank() || place.title.contains(query, ignoreCase = true) }
    AikuBottomSheet(title = stringResource(R.string.verba_search_in), onDismiss = onDismiss) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_forward_search))
        Spacer(modifier = Modifier.padding(top = 8.dp))
        VerbaSheetAction(icon = R.drawable.ic_ui_search, label = stringResource(R.string.verba_search_everywhere), onClick = { onPick(null) })
        chats
            .filter { (place, conversation) -> isShown(place) || VerbaListing.matches(conversation, query, hub) }
            .take(MAX_PLACES)
            .forEach { (place, conversation) ->
                VerbaSheetAction(
                    icon = if (conversation.isDirect) R.drawable.ic_ui_person else if (conversation.isOps) R.drawable.ic_ui_chat else R.drawable.ic_verba_hashtag,
                    label = place.title,
                    onClick = { onPick(place) },
                )
            }
        desks
            .filter(isShown)
            .take(MAX_PLACES)
            .forEach { place -> VerbaSheetAction(icon = R.drawable.ic_verba_hashtag, label = place.title, onClick = { onPick(place) }) }
    }
}

@Composable
private fun VerbaSearchPersonSheet(title: String, hub: VerbaHubState, myId: Long, onPick: (VerbaSearchPerson?) -> Unit, onDismiss: () -> Unit) {
    var query by remember { mutableStateOf("") }
    val people = hub.coworkers
        .filter { it.id != myId }
        .map { VerbaSearchPerson(userId = it.id, name = hub.nameOf(it.id, it.name)) }
        .sortedBy { it.name.lowercase() }
    AikuBottomSheet(title = title, onDismiss = onDismiss) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_find_coworker))
        Spacer(modifier = Modifier.padding(top = 8.dp))
        VerbaSheetAction(icon = R.drawable.ic_ui_person, label = stringResource(R.string.verba_search_anyone), onClick = { onPick(null) })
        people
            .filter { person -> hub.isCalled(person.userId, hub.coworker(person.userId)?.name.orEmpty(), query) }
            .take(MAX_PLACES)
            .forEach { person -> VerbaSheetAction(icon = R.drawable.ic_ui_person, label = person.name, onClick = { onPick(person) }) }
    }
}

@Composable
private fun VerbaSearchNote(text: String) {
    Text(text = text, fontSize = 14.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.padding(horizontal = 16.dp))
}

@Composable
private fun VerbaSearchHitRow(author: String, avatarUrl: String?, place: String?, time: String, text: AnnotatedString, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onClick).padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        VerbaAvatar(name = author, url = avatarUrl, size = 36.dp)
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(text = author, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                place?.let { Text(text = it, fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false)) }
                Text(text = time, fontSize = 12.sp, color = colors.textTertiary)
            }
            Text(text = text, fontSize = 14.sp, color = colors.text, maxLines = 3, overflow = TextOverflow.Ellipsis)
        }
    }
}

private const val MAX_CHATS = 10
private const val MAX_PEOPLE = 10
private const val MAX_PLACES = 40
private const val YEARS_BACK = 10
