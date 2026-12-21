package io.aiku.droid.ui.verba

import androidx.compose.runtime.staticCompositionLocalOf
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaUnreadCounts
import io.aiku.droid.data.api.markAllSlackRead
import io.aiku.droid.data.api.markRead
import io.aiku.droid.data.api.markSlackChannelRead
import io.aiku.droid.data.api.unreadCounts
import io.aiku.droid.data.api.updateCategories
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.conversations
import io.aiku.droid.data.api.coworkerPage
import io.aiku.droid.data.api.markDelivered
import io.aiku.droid.data.api.settings
import io.aiku.droid.data.api.slackDesks
import io.aiku.droid.data.api.toggleTeam
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import io.aiku.droid.data.api.updateSettings
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import kotlinx.coroutines.Job
import kotlinx.coroutines.async
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject

data class VerbaHubState(
    val settings: VerbaSettings? = null,
    val conversations: List<VerbaConversation> = emptyList(),
    val desks: VerbaSlackDesks = VerbaSlackDesks(),
    val coworkers: List<VerbaCoworker> = emptyList(),
    val listAvatars: Map<String, io.aiku.droid.data.api.VerbaAvatar?> = emptyMap(),
    val isLoading: Boolean = false,
    val hasLoaded: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val isSessionExpired: Boolean = false,
    val myPresence: io.aiku.droid.data.api.VerbaMyPresence? = null,
    val activityUnread: Int = 0,
    val missedCalls: Int = 0,
    val callSummariesUnread: Int = 0,
) {
    val starred: Set<String> get() = settings?.starred?.toSet().orEmpty()

    val categories: List<VerbaChatCategory> get() = settings?.categories.orEmpty()

    fun categoriesIn(section: String): List<VerbaChatCategory> = VerbaChatCategoryRules.inSection(categories, section)

    val unreadActivity: Int get() = activityUnread

    val unreadCalls: Int get() = if (settings?.isCallsEnabled == true) missedCalls + callSummariesUnread else 0

    val opsConversations: List<VerbaConversation> get() = conversations.filter { it.isOps && it.myLeftAt == null }

    val verbConversations: List<VerbaConversation> get() = conversations.filter { !it.isOps && it.myLeftAt == null && (it.isDirect || it.team != null) }

    val deskConversations: List<VerbaConversation> get() = conversations.filter { !it.isOps && !it.isDirect && it.team == null && !it.isAlertsFeed && it.myLeftAt == null }

    val alertsFeed: VerbaConversation? get() = conversations.firstOrNull { it.isAlertsFeed && it.myLeftAt == null }

    val hasUnreadAlerts: Boolean get() = (alertsFeed?.unreadCount ?: 0) > 0

    val deskChannels: List<VerbaSlackChannel>
        get() {
            val categorised = categoriesIn(VerbaSections.DESKS).flatMap { it.items }.toSet()
            return desks.everyChannel.filter { it.isInList || it.starKey in starred || it.unread > 0 || it.starKey in categorised }
        }

    val unreadOps: Int get() = opsConversations.count { it.unreadCount > 0 }

    val unreadVerbs: Int get() = verbConversations.count { it.unreadCount > 0 } + desks.directs.count { it.unread > 0 }

    val unreadDesks: Int get() = deskConversations.count { it.unreadCount > 0 } + deskChannels.count { it.mentions > 0 }

    val unreadChats: Int get() = conversations.count { it.unreadCount > 0 && !it.isMuted } + desks.directs.count { it.unread > 0 } + deskChannels.count { it.mentions > 0 }

    fun nameOf(userId: Long, fallback: String): String = settings?.nicknameOf(userId) ?: fallback

    fun coworker(userId: Long): VerbaCoworker? = coworkers.firstOrNull { it.id == userId }

    val myTeam: List<VerbaCoworker> get() = VerbaPeopleRules.myTeam(coworkers)

    fun avatarOf(userId: Long): String? = coworker(userId)?.avatar?.url ?: listAvatars[userId.toString()]?.url
}

interface VerbaHubController {
    val state: StateFlow<VerbaHubState>
    fun refresh()
    fun toggleStar(key: String, onDone: (isStarred: Boolean) -> Unit = {})
    fun saveSettings(changes: JsonObject, onDone: (Boolean) -> Unit = {})
    fun replaceSettings(settings: VerbaSettings)
    fun replacePresence(presence: io.aiku.droid.data.api.VerbaMyPresence) = Unit
    fun replaceConversation(conversation: VerbaConversation) = Unit
    fun dropConversation(ulid: String) = Unit
    fun updateSlackChannel(channelId: Long, change: (VerbaSlackChannel) -> VerbaSlackChannel) = Unit
    fun saveCategories(next: List<VerbaChatCategory>, onRefused: (reason: String?) -> Unit = {}) = Unit
    fun markAllRead(section: String, onFailed: () -> Unit = {}) = Unit
    fun refreshCounts() = Unit
    fun clearCallCounts() = Unit
    fun clearActivityCount() = Unit
    fun toggleTeam(userId: Long, onDone: (outcome: VerbaChangeOutcome, isInTeam: Boolean) -> Unit = { _, _ -> }) = Unit
}

object NoVerbaHub : VerbaHubController {
    override val state: StateFlow<VerbaHubState> = MutableStateFlow(VerbaHubState())
    override fun refresh() = Unit
    override fun toggleStar(key: String, onDone: (isStarred: Boolean) -> Unit) = Unit
    override fun saveSettings(changes: JsonObject, onDone: (Boolean) -> Unit) = Unit
    override fun replaceSettings(settings: VerbaSettings) = Unit
}

val LocalVerbaHub = staticCompositionLocalOf<VerbaHubController> { NoVerbaHub }

interface VerbaPhonePush {
    val isOn: StateFlow<Boolean>
    fun update(isOn: Boolean)
}

val LocalVerbaPhonePush = staticCompositionLocalOf<VerbaPhonePush> {
    object : VerbaPhonePush {
        override val isOn: StateFlow<Boolean> = MutableStateFlow(true)
        override fun update(isOn: Boolean) = Unit
    }
}

val LocalVerbaClient =staticCompositionLocalOf<VerbaClient> { error("Verba is only available when signed in") }
val LocalVerbaDrafts = staticCompositionLocalOf<VerbaDrafts> { error("Verba is only available when signed in") }

class VerbaHubViewModel(private val client: VerbaClient) : ViewModel(), VerbaHubController {

    private val mutableState = MutableStateFlow(VerbaHubState())
    override val state: StateFlow<VerbaHubState> = mutableState.asStateFlow()

    private var refreshJob: Job? = null
    private var localChanges = 0

    override fun refresh() {
        if (refreshJob?.isActive == true) {
            return
        }
        refreshJob = viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true) }
            val changesAtStart = localChanges
            val settings = async { client.settings() }
            val conversations = async { client.conversations() }
            val desks = async { client.slackDesks() }
            val coworkers = async { client.coworkerPage() }
            val counts = async { client.unreadCounts() }
            val results = listOf(settings.await(), conversations.await(), desks.await(), coworkers.await())
            val failure = results.firstOrNull { it !is GoodsOutResult.Loaded }
            val isOvertaken = localChanges != changesAtStart
            mutableState.update { current ->
                current.copy(
                    settings = (settings.await() as? GoodsOutResult.Loaded)?.value?.let(::keepingWaitingCategories) ?: current.settings,
                    conversations = (conversations.await() as? GoodsOutResult.Loaded)?.value?.data?.takeUnless { isOvertaken } ?: current.conversations,
                    listAvatars = (conversations.await() as? GoodsOutResult.Loaded)?.value?.avatars ?: current.listAvatars,
                    desks = (desks.await() as? GoodsOutResult.Loaded)?.value?.takeUnless { isOvertaken } ?: current.desks,
                    coworkers = (coworkers.await() as? GoodsOutResult.Loaded)?.value?.data ?: current.coworkers,
                    myPresence = (coworkers.await() as? GoodsOutResult.Loaded)?.value?.me?.takeUnless { isOvertaken } ?: current.myPresence,
                    isLoading = false,
                    hasLoaded = true,
                    problem = failure?.problem(),
                    isSessionExpired = failure is GoodsOutResult.SessionExpired,
                ).withCounts((counts.await() as? GoodsOutResult.Loaded)?.value)
            }
            if (conversations.await() is GoodsOutResult.Loaded) {
                client.markDelivered()
            }
            if (isOvertaken) {
                val finished = coroutineContext[Job]
                viewModelScope.launch {
                    finished?.join()
                    refresh()
                }
            }
        }
    }

    override fun toggleStar(key: String, onDone: (isStarred: Boolean) -> Unit) {
        val settings = mutableState.value.settings ?: return
        val willBeStarred = !settings.isStarred(key)
        val wanted = if (willBeStarred) settings.starred + key else settings.starred - key
        mutableState.update { it.copy(settings = settings.copy(starred = wanted)) }
        val version = ++starVersion
        viewModelScope.launch {
            val result = starSaves.withLock {
                if (version != starVersion) {
                    return@withLock null
                }
                val latest = mutableState.value.settings?.starred ?: wanted
                client.updateSettings(buildJsonObject { put("desk_starred", JsonArray(latest.map { JsonPrimitive(it) })) })
            }
            when {
                result == null -> onDone(willBeStarred)
                version != starVersion -> onDone(willBeStarred)
                result is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(settings = keepingWaitingCategories(result.value)) }
                    onDone(willBeStarred)
                }
                else -> mutableState.update { state -> state.copy(settings = state.settings?.copy(starred = settings.starred)) }
            }
        }
    }

    private var starVersion = 0
    private val starSaves = Mutex()

    override fun saveSettings(changes: JsonObject, onDone: (Boolean) -> Unit) {
        viewModelScope.launch {
            when (val result = client.updateSettings(changes)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(settings = keepingWaitingCategories(result.value)) }
                    onDone(true)
                }
                else -> onDone(false)
            }
        }
    }

    override fun replaceSettings(settings: VerbaSettings) {
        mutableState.update { it.copy(settings = keepingWaitingCategories(settings)) }
    }

    override fun replacePresence(presence: io.aiku.droid.data.api.VerbaMyPresence) {
        localChanges++
        mutableState.update { it.copy(myPresence = presence) }
    }

    override fun replaceConversation(conversation: VerbaConversation) {
        localChanges++
        mutableState.update { state ->
            val known = state.conversations.any { it.ulid == conversation.ulid }
            state.copy(conversations = if (known) state.conversations.map { if (it.ulid == conversation.ulid) conversation else it } else listOf(conversation) + state.conversations)
        }
    }

    override fun dropConversation(ulid: String) {
        localChanges++
        mutableState.update { state -> state.copy(conversations = state.conversations.filterNot { it.ulid == ulid }) }
    }

    override fun updateSlackChannel(channelId: Long, change: (VerbaSlackChannel) -> VerbaSlackChannel) {
        localChanges++
        val changed = { channel: VerbaSlackChannel -> if (channel.id == channelId) change(channel) else channel }
        mutableState.update { state ->
            state.copy(
                desks = state.desks.copy(
                    channels = state.desks.channels.map(changed),
                    privateChannels = state.desks.privateChannels.map(changed),
                    directChannels = state.desks.directChannels.map(changed),
                ),
            )
        }
    }

    private var confirmedCategories: List<VerbaChatCategory> = emptyList()
    private var waitingCategorySaves = 0
    private val categorySaves = Mutex()

    private fun keepingWaitingCategories(fresh: VerbaSettings): VerbaSettings {
        if (waitingCategorySaves == 0) {
            confirmedCategories = fresh.categories
            return fresh
        }
        return fresh.copy(categories = mutableState.value.settings?.categories ?: fresh.categories)
    }

    override fun saveCategories(next: List<VerbaChatCategory>, onRefused: (reason: String?) -> Unit) {
        val settings = mutableState.value.settings ?: return
        if (waitingCategorySaves == 0) {
            confirmedCategories = settings.categories
        }
        waitingCategorySaves++
        mutableState.update { it.copy(settings = it.settings?.copy(categories = next)) }
        viewModelScope.launch {
            val result = categorySaves.withLock { client.updateCategories(next) }
            if (result is GoodsOutResult.Loaded) {
                confirmedCategories = result.value.categories
            } else {
                onRefused((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason)
            }
            waitingCategorySaves--
            if (waitingCategorySaves == 0) {
                mutableState.update { it.copy(settings = it.settings?.copy(categories = confirmedCategories)) }
            }
        }
    }

    override fun markAllRead(section: String, onFailed: () -> Unit) {
        val plan = VerbaReadAll.planFor(section, mutableState.value)
        if (plan.isEmpty) {
            return
        }
        localChanges++
        mutableState.update { VerbaReadAll.applied(it, plan) }
        viewModelScope.launch {
            val conversationReads = plan.conversationUlids.map { ulid -> async { client.markRead(ulid) } }
            val slackReads = if (plan.isEverySlackDesk) {
                listOf(async { client.markAllSlackRead() })
            } else {
                plan.slackChannelIds.map { channelId -> async { client.markSlackChannelRead(channelId) } }
            }
            val results = (conversationReads + slackReads).map { it.await() }
            if (results.any { it !is GoodsOutResult.Loaded }) {
                onFailed()
                refresh()
            } else {
                refreshCounts()
            }
        }
    }

    override fun refreshCounts() {
        viewModelScope.launch {
            (client.unreadCounts() as? GoodsOutResult.Loaded)?.value?.let { counts -> mutableState.update { it.withCounts(counts) } }
        }
    }

    override fun clearCallCounts() {
        mutableState.update { it.copy(missedCalls = 0, callSummariesUnread = 0) }
        refreshCounts()
    }

    override fun clearActivityCount() {
        mutableState.update { it.copy(activityUnread = 0) }
    }

    override fun toggleTeam(userId: Long, onDone: (outcome: VerbaChangeOutcome, isInTeam: Boolean) -> Unit) {
        val wasInTeam = mutableState.value.coworker(userId)?.isInTeam ?: return
        localChanges++
        mutableState.update { it.copy(coworkers = VerbaPeopleRules.withTeamMember(it.coworkers, userId, !wasInTeam)) }
        viewModelScope.launch {
            val result = client.toggleTeam(userId)
            val isInTeam = (result as? GoodsOutResult.Loaded)?.value ?: wasInTeam
            mutableState.update { it.copy(coworkers = VerbaPeopleRules.withTeamMember(it.coworkers, userId, isInTeam)) }
            onDone(VerbaChatViewModel.changeOutcomeOf(result), isInTeam)
        }
    }

    private fun VerbaHubState.withCounts(counts: VerbaUnreadCounts?): VerbaHubState =
        counts?.let { copy(activityUnread = it.unread, missedCalls = it.missedCalls, callSummariesUnread = it.callSummaries) } ?: this
}
