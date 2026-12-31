package io.aiku.droid.ui.verba

import kotlinx.coroutines.delay
import kotlinx.coroutines.Job
import io.aiku.droid.ui.components.SearchField
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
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
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaCallRoute
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.time.LocalDate

@Serializable data class VerbaCallSummaryUlidRoute(val callUlid: String, val title: String)

data class VerbaCallListUiState(
    val filter: VerbaCallFilter = VerbaCallFilter.All,
    val query: String = "",
    val words: String = "",
    val shownWords: String = "",
    val calls: List<VerbaCallRow> = emptyList(),
    val live: List<VerbaLiveCall> = emptyList(),
    val page: Int = 0,
    val lastPage: Int = 0,
    val isLoading: Boolean = false,
    val problem: GoodsOutProblem? = null,
) {
    val hasLoaded: Boolean get() = page > 0
    val hasMore: Boolean get() = hasLoaded && page < lastPage

    fun isAsking(filter: VerbaCallFilter, words: String): Boolean = this.filter == filter && this.words == words
}

class VerbaCallListViewModel(private val client: VerbaClient, private val onCallsSeen: () -> Unit = {}) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaCallListUiState())
    val state: StateFlow<VerbaCallListUiState> = mutableState.asStateFlow()

    private var typing: Job? = null

    fun onQuery(query: String) {
        typing?.cancel()
        mutableState.update { it.copy(query = query) }
        val words = query.trim()
        if (words == mutableState.value.words) {
            return
        }
        typing = viewModelScope.launch {
            delay(TYPING_PAUSE_MILLIS)
            mutableState.update { it.copy(words = words, isLoading = false) }
            load()
        }
    }

    fun choose(filter: VerbaCallFilter) {
        if (filter == mutableState.value.filter && mutableState.value.hasLoaded) {
            return
        }
        mutableState.update { it.copy(filter = filter, calls = emptyList(), page = 0, isLoading = false) }
        load()
    }

    fun load() {
        if (mutableState.value.isLoading) {
            return
        }
        val filter = mutableState.value.filter
        val words = mutableState.value.words
        viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true) }
            val live = async { client.liveCalls() }
            val result = client.calls(filter, words = words)
            val liveCalls = (live.await() as? GoodsOutResult.Loaded)?.value?.data
            mutableState.update {
                when {
                    !it.isAsking(filter, words) -> it
                    result is GoodsOutResult.Loaded -> it.copy(
                        calls = result.value.data,
                        page = result.value.meta.currentPage,
                        lastPage = result.value.meta.lastPage,
                        shownWords = words,
                        live = liveCalls ?: it.live,
                        isLoading = false,
                        problem = null,
                    )
                    it.shownWords != words -> it.copy(calls = emptyList(), page = 0, live = liveCalls ?: it.live, isLoading = false, problem = result.problem())
                    else -> it.copy(live = liveCalls ?: it.live, isLoading = false, problem = result.problem())
                }
            }
            if (words.isEmpty() && result is GoodsOutResult.Loaded && client.markCallsSeen() is GoodsOutResult.Loaded) {
                onCallsSeen()
            }
        }
    }

    fun loadMore() {
        val current = mutableState.value
        if (!current.hasMore || current.isLoading) {
            return
        }
        viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true) }
            val result = client.calls(current.filter, current.page + 1, current.words)
            mutableState.update {
                when {
                    !it.isAsking(current.filter, current.words) -> it
                    result is GoodsOutResult.Loaded -> it.copy(
                        calls = (it.calls + result.value.data).distinctBy { call -> call.ulid },
                        page = result.value.meta.currentPage,
                        lastPage = result.value.meta.lastPage,
                        isLoading = false,
                    )
                    else -> it.copy(isLoading = false)
                }
            }
        }
    }

    companion object {
        const val TYPING_PAUSE_MILLIS = 350L
    }
}

@Composable
fun VerbaCallListContent() {
    val client = LocalVerbaClient.current
    val hubController = LocalVerbaHub.current
    val calls: VerbaCallListViewModel = viewModel(key = "verba-calls", factory = viewModelFactory { initializer { VerbaCallListViewModel(client, hubController::clearCallCounts) } })
    val state by calls.state.collectAsStateWithLifecycle()
    val hub by hubController.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    var isPickerOpen by remember { mutableStateOf(false) }
    var isMeetingOpen by remember { mutableStateOf(false) }
    var isJoinOpen by remember { mutableStateOf(false) }
    val joinMeeting = rememberMeetingJoiner()
    val startCall = rememberCallStarter()
    val ongoing by VerbaOngoingCall.active.collectAsStateWithLifecycle()

    LaunchedEffect(Unit) { calls.load() }
    LaunchedEffect(hub.isLoading) {
        if (hub.isLoading) {
            calls.load()
        }
    }

    Row(horizontalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
        AikuButton(
            text = stringResource(R.string.verba_calls_new_call),
            onClick = { isPickerOpen = true },
            icon = R.drawable.ic_ui_phone,
            modifier = Modifier.weight(1f),
        )
        AikuButton(
            text = stringResource(R.string.verba_call_new_meeting),
            onClick = { isMeetingOpen = true },
            icon = R.drawable.ic_verba_video,
            style = ButtonStyle.Soft,
            modifier = Modifier.weight(1f),
        )
    }
    AikuButton(
        text = stringResource(R.string.verba_join_meeting_title),
        onClick = { isJoinOpen = true },
        icon = R.drawable.ic_verba_link,
        style = ButtonStyle.Outline,
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
    )
    SearchField(value = state.query, onValueChange = calls::onQuery, placeholder = stringResource(R.string.verba_calls_filter), modifier = Modifier.padding(horizontal = 16.dp))
    FilterChips(
        options = listOf(FilterOption(stringResource(R.string.verba_calls_all)), FilterOption(stringResource(R.string.verba_calls_missed))),
        selectedIndex = state.filter.ordinal,
        onSelect = { calls.choose(VerbaCallFilter.entries[it]) },
        modifier = Modifier.padding(horizontal = 16.dp),
    )
    state.live.forEach { live -> VerbaLiveCallCard(live = live, hub = hub) }
    when {
        !state.hasLoaded && state.problem != null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) {
            GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_calls_failed), onRetry = calls::load)
        }
        !state.hasLoaded -> Column(modifier = Modifier.padding(horizontal = 16.dp)) { SkeletonListCard() }
        state.calls.filterNot { it.isLive }.isEmpty() -> EmptyState(
            icon = R.drawable.ic_ui_phone,
            title = if (state.shownWords.isEmpty()) stringResource(R.string.verba_calls_empty_title) else stringResource(R.string.verba_filter_no_match, state.shownWords),
            body = stringResource(R.string.verba_calls_empty_body),
            modifier = Modifier.padding(horizontal = 16.dp),
        )
        else -> {
            val groups = state.calls.filterNot { it.isLive }.groupBy { VerbaTime.dayOf(it.startedAt) }
            groups.forEach { (day, rows) ->
                day?.let { GroupLabel(text = VerbaTime.dayLabel(it, today, stringResource(R.string.verba_today), yesterday), modifier = Modifier.padding(horizontal = 16.dp)) }
                Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
                    rows.forEachIndexed { index, call ->
                        if (index > 0) {
                            RowDivider()
                        }
                        VerbaCallRowItem(
                            call = call,
                            hub = hub,
                            onCallBack = VerbaCallBack.of(call, isInCall = ongoing != null)?.let { back -> { who -> startCall(who, back.isVideo) { back.conversationUlid } } },
                        )
                    }
                }
            }
            if (state.hasMore) {
                Text(
                    text = stringResource(R.string.verba_load_more),
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                    modifier = Modifier.padding(horizontal = 16.dp).clickable(role = Role.Button, onClick = calls::loadMore).padding(vertical = 8.dp),
                )
            }
        }
    }
    if (isPickerOpen) {
        VerbaPeoplePickerSheet(title = stringResource(R.string.verba_home_pick_call_title), hub = hub, onDismiss = { isPickerOpen = false })
    }
    if (isMeetingOpen) {
        NewMeetingSheet(onDismiss = { isMeetingOpen = false })
    }
    if (isJoinOpen) {
        JoinMeetingSheet(onJoin = joinMeeting, onDismiss = { isJoinOpen = false })
    }
}

@Composable
private fun VerbaLiveCallCard(live: VerbaLiveCall, hub: VerbaHubState) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val shape = RoundedCornerShape(12.dp)
    val title = hub.nameOf(null, live.conversationName?.takeIf { it.isNotBlank() } ?: live.startedByName.orEmpty())
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .padding(horizontal = 16.dp)
            .fillMaxWidth()
            .clip(shape)
            .background(colors.successSoft)
            .border(1.dp, colors.border, shape)
            .padding(14.dp),
    ) {
        Icon(painter = painterResource(if (live.isVideo) R.drawable.ic_verba_video else R.drawable.ic_ui_phone), contentDescription = null, tint = colors.success, modifier = Modifier.size(24.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(text = stringResource(R.string.verba_calls_on_now, formatClockSeconds(live.elapsedSeconds)), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.success)
            Text(text = title, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(
                text = listOfNotNull(
                    live.presentUserIds.mapNotNull { id -> hub.coworker(id)?.let { hub.nameOf(id, it.name).substringBefore(' ') } }.take(MAX_NAMES).joinToString().ifBlank { null },
                    stringResource(R.string.verba_calls_in_call, live.presentUserIds.size),
                ).joinToString(" · "),
                fontSize = 12.sp,
                color = colors.textSecondary,
            )
        }
        live.conversationUlid.orEmpty().let { ulid ->
            AikuButton(
                text = stringResource(R.string.verba_calls_rejoin),
                onClick = { navigator.open(VerbaCallRoute(callId = 0, conversationUlid = ulid, title = title, isVideo = live.isVideo, callUlid = live.ulid, isMeeting = ulid.isEmpty())) },
                style = ButtonStyle.Finish,
                height = 40.dp,
            )
        }
    }
}

@Composable
private fun VerbaCallRowItem(call: VerbaCallRow, hub: VerbaHubState, onCallBack: ((who: String) -> Unit)?) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val who = call.otherUserId?.let { hub.nameOf(it, call.who) } ?: call.who
    val kind = stringResource(if (call.isVideo) R.string.verba_calls_video else R.string.verba_calls_voice)
    val duration = call.durationSeconds?.let { seconds ->
        if (seconds >= SECONDS_IN_MINUTE) stringResource(R.string.verba_calls_minutes, (seconds / SECONDS_IN_MINUTE).toInt()) else stringResource(R.string.verba_calls_seconds, seconds.toInt())
    }.orEmpty()
    val line = when (call.status) {
        "missed" -> stringResource(R.string.verba_calls_missed_kind, kind)
        "no_answer" -> stringResource(R.string.verba_calls_no_answer)
        "declined" -> stringResource(R.string.verba_calls_declined)
        "cancelled" -> stringResource(R.string.verba_calls_cancelled)
        else -> if (call.isOutgoing) stringResource(R.string.verba_calls_you_called, duration) else stringResource(R.string.verba_calls_called_you, duration)
    }
    val opensChat = call.conversationUlid?.let { ulid -> { navigator.open(VerbaChatRoute(ulid = ulid, title = who)) } }
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clickable(role = Role.Button, enabled = opensChat != null) { opensChat?.invoke() }
            .padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        VerbaAvatar(name = who, url = call.avatar?.url, size = 40.dp)
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(text = who, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = if (call.isMissed) colors.danger else colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                VerbaStatusMarks(marks = hub.nameMarksOf(call.otherUserId))
            }
            Text(text = line, fontSize = 13.sp, color = if (call.isMissed) colors.danger else colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            when (call.summary) {
                "unread", "read" -> Text(
                    text = stringResource(R.string.verba_calls_summary),
                    fontSize = 13.sp,
                    fontWeight = if (call.summary == "unread") FontWeight.Bold else FontWeight.SemiBold,
                    color = colors.link,
                    modifier = Modifier.clickable(role = Role.Button) { navigator.open(VerbaCallSummaryUlidRoute(callUlid = call.ulid, title = who)) },
                )
                "pending" -> Text(text = stringResource(R.string.verba_calls_summary_pending), fontSize = 12.sp, color = colors.textTertiary)
            }
        }
        Column(horizontalAlignment = Alignment.End) {
            Text(text = VerbaTime.clockOf(call.startedAt), fontSize = 12.sp, color = colors.textTertiary)
            if (onCallBack != null) {
                HeaderlessIcon(
                    icon = if (call.kind == VerbaCallBack.KIND_VIDEO) R.drawable.ic_verba_video else R.drawable.ic_ui_phone,
                    description = stringResource(if (call.isMissed) R.string.verba_calls_call_back else R.string.verba_calls_call_again),
                    onClick = { onCallBack(who) },
                    tint = if (call.isMissed) colors.danger else colors.link,
                )
            }
        }
    }
}

@Composable
fun VerbaCallSummaryScreen(callUlid: String, fallbackTitle: String) {
    val client = LocalVerbaClient.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    var summary by remember { mutableStateOf<VerbaCallSummary?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    var attempt by remember { mutableStateOf(0) }
    val language = VerbaRecordingTranslations.languageFor(LocalConfiguration.current.locales[0].toLanguageTag())
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var translations by remember { mutableStateOf(emptyMap<String, VerbaRecordingTranslation>()) }
    var showsOriginal by remember { mutableStateOf(emptySet<String>()) }
    var translatingUlid by remember { mutableStateOf<String?>(null) }
    var translateProblems by remember { mutableStateOf(emptyMap<String, String>()) }
    val translate = { recording: VerbaRecording ->
        val target = language
        if (target != null && translatingUlid == null) {
            translatingUlid = recording.ulid
            translateProblems = translateProblems - recording.ulid
            scope.launch {
                val answers = coroutineScope {
                    listOf(
                        VerbaRecordingTranslations.SUMMARY,
                        VerbaRecordingTranslations.DECISIONS,
                        VerbaRecordingTranslations.ACTION_ITEMS,
                        VerbaRecordingTranslations.TRANSCRIPT,
                    ).map { part -> async { client.translateRecording(recording.ulid, part, target.tag) } }.awaitAll()
                }
                val loaded = answers.mapNotNull { (it as? GoodsOutResult.Loaded)?.value }
                if (loaded.size == answers.size) {
                    translations = translations + (recording.ulid to VerbaRecordingTranslations.of(loaded[0], loaded[1], loaded[2], loaded[3]))
                    showsOriginal = showsOriginal - recording.ulid
                } else {
                    val reason = answers.firstNotNullOfOrNull { (VerbaChatViewModel.changeOutcomeOf(it) as? VerbaChangeOutcome.Refused)?.reason }
                    translateProblems = translateProblems + (recording.ulid to (reason ?: resources.getString(R.string.verba_summary_translate_failed)))
                }
                translatingUlid = null
            }
        }
    }

    LaunchedEffect(callUlid, attempt) {
        isLoading = true
        when (val result = client.callSummary(callUlid)) {
            is GoodsOutResult.Loaded -> {
                summary = result.value
                problem = null
            }
            else -> problem = result.problem()
        }
        isLoading = false
    }

    AppScreen(
        header = { AppHeader(title = summary?.call?.title?.ifBlank { null }?.let { hub.nameOf(null, it) } ?: fallbackTitle, kicker = stringResource(R.string.verba_summary_title)) },
        activeTab = MainTab.Verba,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && summary != null, onRefresh = { attempt += 1 }),
    ) {
        val loaded = summary
        when {
            loaded == null && problem != null -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_summary_failed), onRetry = { attempt += 1 })
            loaded == null -> SkeletonListCard()
            else -> loaded.recordings.forEach { recording ->
                val translation = translations[recording.ulid]
                VerbaRecordingSummary(
                    recording = recording,
                    translation = translation?.takeIf { recording.ulid !in showsOriginal },
                    translate = if (language != null && VerbaRecordingTranslations.canTranslate(recording, language)) {
                        VerbaTranslateAction(
                            languageName = stringResource(language.label),
                            isTranslated = translation != null,
                            isTranslating = translatingUlid == recording.ulid,
                            problem = translateProblems[recording.ulid],
                            onClick = {
                                when {
                                    translation == null -> translate(recording)
                                    recording.ulid in showsOriginal -> showsOriginal = showsOriginal - recording.ulid
                                    else -> showsOriginal = showsOriginal + recording.ulid
                                }
                            },
                        )
                    } else {
                        null
                    },
                )
            }
        }
    }
}

private data class VerbaTranslateAction(
    val languageName: String,
    val isTranslated: Boolean,
    val isTranslating: Boolean,
    val problem: String?,
    val onClick: () -> Unit,
)

@Composable
private fun VerbaRecordingSummary(recording: VerbaRecording, translation: VerbaRecordingTranslation?, translate: VerbaTranslateAction?) {
    val colors = LocalAikuColors.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val summaryText = translation?.summary ?: recording.summaryText
    val decisions = translation?.decisions ?: recording.decisions
    val actionItems = translation?.actionItems ?: recording.actionItems
    val transcript = translation?.transcript ?: recording.transcript
    val audioUrl = recording.keptAudioUrl
    var jump by remember(recording.ulid) { mutableStateOf<VerbaAudioJump?>(null) }
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(14.dp),
    ) {
        Text(
            text = listOfNotNull(VerbaTime.clockOf(recording.startedAt).ifBlank { null }, recording.startedBy?.let { hub.nameOf(null, it) }).joinToString(" · "),
            fontSize = 12.sp,
            color = colors.textSecondary,
        )
        when {
            recording.status == "failed" -> Text(text = stringResource(R.string.verba_summary_none), color = colors.textSecondary)
            summaryText.isNullOrBlank() -> Text(text = stringResource(R.string.verba_summary_pending), color = colors.textSecondary)
            else -> Text(text = summaryText.orEmpty(), fontSize = 15.sp, color = colors.text)
        }
        if (audioUrl != null) {
            VerbaAudioPlayer(id = "recording-${recording.ulid}", url = audioUrl, totalSeconds = recording.durationSeconds ?: 0L, textColour = colors.text, modifier = Modifier.fillMaxWidth(), isKept = false, jump = jump)
            VerbaTime.momentLabel(recording.deleteAudioAt)?.let { until ->
                Text(text = stringResource(R.string.verba_summary_audio_until, until), fontSize = 12.sp, color = colors.textTertiary)
            }
        }
        if (recording.isDone && recording.missingSpeakers.isNotEmpty()) {
            val noticeShape = RoundedCornerShape(8.dp)
            Text(
                text = stringResource(R.string.verba_summary_missing, recording.missingSpeakers.joinToString { hub.nameOf(null, it) }),
                fontSize = 13.sp,
                color = colors.warnInk,
                modifier = Modifier.fillMaxWidth().clip(noticeShape).background(colors.warnSoft).border(1.dp, colors.warnBorder, noticeShape).padding(10.dp),
            )
        }
        if (decisions.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_summary_decisions))
            decisions.forEach { Text(text = "• $it", fontSize = 14.sp, color = colors.text) }
        }
        if (actionItems.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_summary_actions))
            actionItems.forEach { Text(text = "• $it", fontSize = 14.sp, color = colors.text) }
        }
        if (translate != null) {
            val isShowingTranslation = translate.isTranslated && translation != null
            AikuButton(
                text = if (isShowingTranslation) stringResource(R.string.verba_action_show_original) else stringResource(R.string.verba_summary_translate_into, translate.languageName),
                onClick = { if (!translate.isTranslating) translate.onClick() },
                style = ButtonStyle.Soft,
                icon = R.drawable.ic_verba_translate,
                isLoading = translate.isTranslating,
                height = 40.dp,
            )
            translate.problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
        if (recording.people.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_summary_people))
            Text(text = recording.people.joinToString { if (it.isGuest) it.name else hub.nameOf(it.id, it.name) }, fontSize = 14.sp, color = colors.textSecondary)
        }
        if (transcript.isNotEmpty()) {
            GroupLabel(text = stringResource(R.string.verba_summary_transcript))
            transcript.forEach { line ->
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (audioUrl != null) {
                        Text(
                            text = formatClockSeconds(line.at),
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = colors.link,
                            modifier = Modifier
                                .clip(RoundedCornerShape(4.dp))
                                .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_summary_play_from)) { jump = VerbaAudioJump(line.at) }
                                .padding(horizontal = 4.dp, vertical = 6.dp),
                        )
                    } else {
                        Text(text = formatClockSeconds(line.at), fontSize = 12.sp, color = colors.textTertiary)
                    }
                    Text(text = "${hub.nameOf(null, line.speaker)}: ${line.text}", fontSize = 14.sp, color = colors.text, modifier = Modifier.weight(1f).padding(vertical = if (audioUrl != null) 4.dp else 0.dp))
                }
            }
        }
        if (recording.isDone && recording.isAudioDeleted) {
            Text(text = stringResource(R.string.verba_summary_audio_deleted), fontSize = 12.sp, color = colors.textTertiary)
        }
    }
}

private const val SECONDS_IN_MINUTE = 60L
private const val MAX_NAMES = 3
