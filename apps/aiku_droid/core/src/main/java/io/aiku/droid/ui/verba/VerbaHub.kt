package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.presencePage
import io.aiku.droid.data.live.LiveEvent
import io.aiku.droid.data.cache.VerbaSavedPlaces
import io.aiku.droid.data.cache.VerbaSavedLists
import io.aiku.droid.data.cache.VerbaSavedChats
import io.aiku.droid.data.cache.NoVerbaSavedChats
import kotlinx.coroutines.delay
import io.aiku.droid.data.live.LiveEventNames
import kotlin.random.Random
import java.time.Instant
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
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
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject

data class VerbaHubState(
    val signedInUserId: Long = 0,
    val settings: VerbaSettings? = null,
    val conversations: List<VerbaConversation> = emptyList(),
    val desks: VerbaSlackDesks = VerbaSlackDesks(),
    val coworkers: List<VerbaCoworker> = emptyList(),
    val listAvatars: Map<String, io.aiku.droid.data.api.VerbaAvatar?> = emptyMap(),
    val minute: Long = 0,
    val isLoading: Boolean = false,
    val isRefreshingByHand: Boolean = false,
    val hasLoaded: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val isSessionExpired: Boolean = false,
    val myPresence: io.aiku.droid.data.api.VerbaMyPresence? = null,
    val activityUnread: Int = 0,
    val missedCalls: Int = 0,
    val callSummariesUnread: Int = 0,
) {
    val myId: Long get() = settings?.userId?.takeIf { it > 0 } ?: signedInUserId

    val starred: Set<String> get() = settings?.starred?.toSet().orEmpty()

    val categories: List<VerbaChatCategory> get() = settings?.categories.orEmpty()

    val mutedDeskIds: Set<Long> by lazy {
        val pairs = conversations.filter { it.myLeftAt == null }.mapNotNull { conversation -> slackDirectOf(conversation)?.let { it.id to conversation.isMuted } }.toMap()
        VerbaDeskMutes.idsOf(settings?.mutedDesks.orEmpty(), desks, pairs)
    }

    fun isDeskMuted(channelId: Long): Boolean = channelId in mutedDeskIds

    fun isDeskMuted(channel: VerbaSlackChannel): Boolean = VerbaDeskMutes.isMuted(channel, mutedDeskIds)

    fun isQuiet(channel: VerbaSlackChannel): Boolean = channel.isQuiet(starred)

    fun deskBadgeOf(channel: VerbaSlackChannel): Int = if (isQuiet(channel)) 0 else VerbaDeskMutes.badgeOf(channel, mutedDeskIds)

    fun categoriesIn(section: String): List<VerbaChatCategory> = VerbaChatCategoryRules.inSection(categories, section)

    val unreadActivity: Int get() = activityUnread

    val unreadCalls: Int get() = if (settings?.isCallsEnabled == true) missedCalls + callSummariesUnread else 0

    val opsConversations: List<VerbaConversation> get() = conversations.filter { it.isOps && it.myLeftAt == null }

    val verbConversations: List<VerbaConversation> get() = conversations.filter { it.myLeftAt == null && VerbaListing.isInVerbs(it) }

    val deskConversations: List<VerbaConversation> get() = conversations.filter { it.myLeftAt == null && VerbaListing.isInDesks(it) }

    val alertsFeed: VerbaConversation? get() = conversations.firstOrNull { it.isAlertsFeed && it.myLeftAt == null && it.participants.any { person -> person.id == myId } }

    val hasUnreadAlerts: Boolean get() = alertsFeed?.let { it.unreadCount > 0 && !it.isMuted } == true

    private val slackDirectByPerson: Map<Long, VerbaSlackChannel> by lazy {
        desks.directsWithoutNotes.mapNotNull { channel -> channel.otherUserId?.let { it to channel } }.toMap()
    }

    fun slackDirectOf(conversation: VerbaConversation): VerbaSlackChannel? = VerbaListing.partnerOf(conversation, myId)?.let(slackDirectByPerson::get)

    val separateDirects: List<VerbaSlackChannel>
        get() {
            val peopleWithChat = verbConversations.mapNotNull { VerbaListing.partnerOf(it, myId) }.toSet()
            val starredKeys = starred
            return desks.directs.filter { VerbaListing.isSeparateDirect(it, peopleWithChat, starredKeys) }
        }

    val deskChannels: List<VerbaSlackChannel>
        get() {
            val starredKeys = starred
            val categorised = VerbaListing.categorisedDesks(categories)
            return desks.everyChannel.filter { VerbaListing.isListedDesk(it, starredKeys, categorised) }
        }

    fun lastActivityOf(conversation: VerbaConversation): String? =
        VerbaReading.newestHalfOf(conversation, slackDirectOf(conversation))?.lastMessageAt ?: conversation.lastMessageAt

    fun presenceOf(userId: Long, nowEpochSeconds: Long): VerbaPresence = coworker(userId)?.presence(nowEpochSeconds) ?: VerbaPresence.Offline

    fun badgeOf(conversation: VerbaConversation): Int =
        if (conversation.isMuted) 0 else conversation.badge + (slackDirectOf(conversation)?.let(::deskBadgeOf) ?: 0)

    fun badgeOf(group: VerbaChatGroup): Int = group.conversations.sumOf(::badgeOf) + group.channels.sumOf(::deskBadgeOf)

    fun isUnread(conversation: VerbaConversation): Boolean = conversation.isUnread || slackDirectOf(conversation)?.isUnread == true

    fun hasMention(conversation: VerbaConversation): Boolean = conversation.hasMention || (slackDirectOf(conversation)?.mentions ?: 0) > 0

    val unreadOps: Int get() = opsConversations.sumOf { badgeOf(it) }

    val unreadVerbs: Int get() = verbConversations.sumOf { badgeOf(it) } + separateDirects.sumOf(::deskBadgeOf)

    val unreadDesks: Int get() = deskConversations.sumOf { badgeOf(it) } + deskChannels.sumOf(::deskBadgeOf)

    fun isFollowed(channel: VerbaSlackChannel): Boolean = channel.isPrivate || channel.starKey in starred

    fun hasFaintNew(channel: VerbaSlackChannel): Boolean =
        channel.directType == null && !isFollowed(channel) && !isQuiet(channel) && !isDeskMuted(channel) && channel.unread > 0 && channel.mentions == 0

    val desksWithNew: Int
        get() = deskConversations.count { !it.isMuted && it.unreadCount > 0 } +
            deskChannels.count { !it.isArchived && !isDeskMuted(it) && it.unread > 0 && isFollowed(it) }

    fun nameOf(userId: Long?, name: String): String {
        val known = userId ?: coworkers.filter { it.name == name }.singleOrNull()?.id
        return known?.let { settings?.nicknameOf(it) } ?: name
    }

    fun callName(identity: String, name: String): String = identity.toLongOrNull()?.let { nameOf(it, name) } ?: name

    fun nameOf(channel: VerbaSlackChannel): String = channel.otherUserId?.let { nameOf(it, channel.name.orEmpty()) } ?: channel.displayName()

    fun isCalled(userId: Long?, name: String, query: String): Boolean {
        val wanted = query.trim()
        return wanted.isEmpty() || name.contains(wanted, ignoreCase = true) || nameOf(userId, name).contains(wanted, ignoreCase = true)
    }

    fun coworker(userId: Long): VerbaCoworker? = coworkers.firstOrNull { it.id == userId }

    val myTeam: List<VerbaCoworker> get() = VerbaPeopleRules.myTeam(coworkers)

    fun avatarOf(userId: Long): String? = coworker(userId)?.avatar?.url ?: listAvatars[userId.toString()]?.url
}

interface VerbaHubController {
    val state: StateFlow<VerbaHubState>
    fun refresh()
    fun refreshByHand() = refresh()
    fun refreshPresence() = Unit
    fun toggleStar(key: String, onDone: (isStarred: Boolean) -> Unit = {})
    fun saveSettings(changes: JsonObject, onDone: (Boolean) -> Unit = {})
    fun replaceSettings(settings: VerbaSettings)
    fun replacePresence(presence: io.aiku.droid.data.api.VerbaMyPresence) = Unit
    fun replaceConversation(conversation: VerbaConversation) = Unit
    fun dropConversation(ulid: String) = Unit
    fun updateSlackChannel(channelId: Long, change: (VerbaSlackChannel) -> VerbaSlackChannel) = Unit
    fun saveCategories(next: List<VerbaChatCategory>, onRefused: (reason: String?) -> Unit = {}) = Unit
    fun setDeskMuted(channelId: Long, isMuted: Boolean, onDone: (VerbaChangeOutcome) -> Unit = {}) = Unit
    fun markAllRead(section: String, onFailed: () -> Unit = {}) = Unit
    fun refreshDesks() = Unit
    fun onSlackMessage(data: String) = Unit
    fun onChatEvent(event: LiveEvent) = Unit
    fun onSlackChange(data: String) = Unit
    fun onReconnected() = refresh()

    fun onSlackRead(data: String) = Unit
    fun onSlackDeskCounts(data: String) = Unit
    fun onSlackShown(channelId: Long) = Unit
    fun onMyChatLists(data: String) = Unit
    fun openThread(channelId: Long, threadTs: String) = Unit
    fun closeThread(channelId: Long, threadTs: String) = Unit
    fun openChat(key: String, isReading: Boolean) = Unit
    fun closeChat(key: String) = Unit
    fun keepUnread(key: String) = Unit
    fun releaseUnread(key: String) = Unit
    fun onConversationRead(conversationUlid: String, userId: Long, lastReadAt: String?) = Unit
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

private const val COUNTED_KEPT = 200
private const val KEEP_LISTS_AFTER_MILLIS = 1_000L

class VerbaHubViewModel(
    private val client: VerbaClient,
    signedInUserId: Long,
    private val front: VerbaFront,
    private val saved: VerbaSavedChats = NoVerbaSavedChats,
    private val clock: () -> Long = System::currentTimeMillis,
) : ViewModel(), VerbaHubController {

    private val mutableState = MutableStateFlow(VerbaHubState(signedInUserId = signedInUserId))
    override val state: StateFlow<VerbaHubState> = mutableState.asStateFlow()

    private var refreshJob: Job? = null
    private var isRefreshWanted = false
    private var desksJob: Job? = null
    private var areDesksWanted = false
    private var localChanges = 0
    private var readingKey: String? = null
    private var keptUnread: Set<String> = emptySet()
    private val countedSlackMessages = ArrayDeque<String>()

    init {
        viewModelScope.launch {
            mutableState
                .filter { it.settings != null && it.hasLoaded }
                .map { it.mutedDeskIds }
                .distinctUntilChanged()
                .collect(front::muteDesks)
        }
        viewModelScope.launch {
            showSavedLists()
            keepLists()
        }
    }

    private val recentChats = VerbaRecentChats(client, saved) { key -> VerbaRecentChats.isListed(mutableState.value, key) }
    private val chatsToFetchAgain = mutableMapOf<String, Job>()
    private val fetchedChats = mutableMapOf<String, VerbaFetchedChat>()
    private var recentChatsJob: Job? = null
    private var presenceJob: Job? = null
    private var unchangedChatsJob: Job? = null
    private var hasFetchedRecentChats = false
    private var hasReconnected = false

    private suspend fun showSavedLists() {
        val lists = saved.readLists() ?: return
        mutableState.update { VerbaSavedRules.restored(it, lists) }
    }

    private suspend fun keepLists() {
        mutableState
            .filter { it.hasLoaded && it.problem == null }
            .map { VerbaSavedLists(it.settings, it.conversations, it.listAvatars, it.desks, it.coworkers) }
            .distinctUntilChanged()
            .collectLatest { lists ->
                delay(KEEP_LISTS_AFTER_MILLIS)
                saved.keepLists(lists)
            }
    }

    private fun fetchRecentChatsOnce() {
        if (hasFetchedRecentChats || saved === NoVerbaSavedChats) {
            return
        }
        hasFetchedRecentChats = true
        val spread = if (hasReconnected) Random.nextLong(VerbaRecentChats.SPREAD_RECONNECTS_MILLIS) else 0L
        fetchRecentChatsAfter(VerbaRecentChats.FETCH_AFTER_MILLIS + spread)
        if (hasReconnected) {
            fetchUnchangedChatsAfter(VerbaRecentChats.FETCH_AFTER_MILLIS + spread + VerbaRecentChats.UNCHANGED_AGAIN_AFTER_MILLIS)
        }
    }

    private fun fetchUnchangedChatsAfter(delayMillis: Long) {
        unchangedChatsJob?.cancel()
        unchangedChatsJob = viewModelScope.launch {
            delay(delayMillis)
            fetchRecentChatsAfter(0L)
        }
    }

    private fun fetchRecentChatsAfter(delayMillis: Long, attempt: Int = 0) {
        recentChatsJob?.cancel()
        recentChatsJob = viewModelScope.launch {
            delay(delayMillis)
            val startedAt = clock()
            val wanted = VerbaRecentChats.newestOf(mutableState.value)
                .filter { (key, newest) -> !saved.isFollowing(key) && VerbaRecentChats.isDue(fetchedChats[key], newest, startedAt) }
                .toMap()
            val outcomes = recentChats.fetchAll(wanted.keys.toList())
            outcomes.filterValues { it == VerbaChatFetch.DONE }.keys.forEach { fetchedChats[it] = VerbaFetchedChat(wanted.getValue(it), startedAt) }
            outcomes.filterValues { it == VerbaChatFetch.OVERTAKEN }.keys.forEach(::fetchAgainSoon)
            val retryAfter = VerbaRecentChats.RETRY_AFTER_MILLIS.getOrNull(attempt)
            if (retryAfter != null && outcomes.values.any { it == VerbaChatFetch.FAILED || it == VerbaChatFetch.UNREACHABLE }) {
                recentChatsJob = null
                fetchRecentChatsAfter(retryAfter, attempt + 1)
            }
        }
    }

    private fun fetchAgainSoon(key: String) {
        chatsToFetchAgain.remove(key)?.cancel()
        chatsToFetchAgain[key] = viewModelScope.launch {
            delay(VerbaRecentChats.FETCH_AGAIN_AFTER_MILLIS)
            when (recentChats.fetch(key)) {
                VerbaChatFetch.DONE -> Unit
                VerbaChatFetch.OVERTAKEN -> fetchAgainSoon(key)
                VerbaChatFetch.FAILED, VerbaChatFetch.UNREACHABLE -> {
                    saved.stopFollowing(key)
                    fetchedChats.remove(key)
                    if (recentChatsJob?.isActive != true) {
                        fetchRecentChatsAfter(VerbaRecentChats.RETRY_AFTER_MILLIS.first(), attempt = 1)
                    }
                }
            }
        }
    }

    override fun onReconnected() {
        recentChatsJob?.cancel()
        unchangedChatsJob?.cancel()
        chatsToFetchAgain.values.forEach(Job::cancel)
        chatsToFetchAgain.clear()
        saved.stopFollowingAll()
        hasReconnected = true
        hasFetchedRecentChats = false
        refresh()
    }

    override fun onChatEvent(event: LiveEvent) {
        val payload = VerbaLive.payloadOf(event.data) ?: return
        val ulid = VerbaLive.textOf(payload, "conversation_ulid") ?: return
        if (event.event == LIVE_STAFF_DELETED) {
            VerbaLive.numberOf(payload, "id")?.let { saved.removeMessage(ulid, it) }
            return
        }
        val message = VerbaLive.messageOf(payload)
        if (message == null) {
            fetchAgainIfFollowed(ulid)
        } else {
            saved.arrived(VerbaSavedPlaces.conversation(ulid), message)
            if (event.event == LiveEventNames.STAFF_MESSAGE) {
                fetchAgainUnlessFollowed(ulid)
            }
        }
    }

    override fun onSlackChange(data: String) {
        val payload = VerbaLive.payloadOf(data) ?: return
        val channelId = VerbaLive.numberOf(payload, "channel_id") ?: return
        if (VerbaLive.isDeletion(payload)) {
            VerbaLive.textOf(payload, "ts")?.let { saved.removeSlackMessage(channelId, it) }
            return
        }
        val place = VerbaSavedPlaces.desk(channelId)
        if (VerbaLive.isNewInStream(payload) && VerbaRecentChats.isKeptReady(mutableState.value, channelId)) {
            fetchAgainUnlessFollowed(place.key)
        }
        if (!VerbaLive.carriesSlackMessage(payload)) {
            fetchAgainIfFollowed(place.key)
            return
        }
        VerbaLive.slackMessagesOf(payload, mutableState.value.myId).forEach { saved.arrived(place, it) }
    }

    private fun fetchAgainUnlessFollowed(key: String) {
        if (saved !== NoVerbaSavedChats && !saved.isFollowing(key)) {
            fetchAgainSoon(key)
        }
    }

    private fun fetchAgainIfFollowed(key: String) {
        if (saved.isFollowing(key)) {
            fetchAgainSoon(key)
        }
    }

    override fun openChat(key: String, isReading: Boolean) {
        val keys = VerbaReading.keysReadWith(mutableState.value, key)
        front.open(key, VerbaPushTags.of(keys))
        if (!isReading) {
            return
        }
        readingKey = key
        keptUnread = keptUnread - keys
        mutableState.update { VerbaReading.read(it, keys) }
    }

    override fun closeChat(key: String) {
        front.close(key)
        if (readingKey == key) {
            readingKey = null
            localChanges++
        }
    }

    override fun keepUnread(key: String) {
        if (readingKey == key) {
            readingKey = null
        }
        keptUnread = keptUnread + key
    }

    override fun releaseUnread(key: String) {
        keptUnread = keptUnread - key
    }

    override fun onConversationRead(conversationUlid: String, userId: Long, lastReadAt: String?) {
        if (userId != mutableState.value.myId) {
            return
        }
        when (val outcome = VerbaReading.onOwnReadElsewhere(mutableState.value, conversationUlid, lastReadAt, keptUnread)) {
            is VerbaOwnRead.Cleared -> {
                localChanges++
                mutableState.value = outcome.hub
                front.dismiss(VerbaPushTags.of(setOf(VerbaChatKeys.conversation(conversationUlid))))
                refreshCounts()
            }
            VerbaOwnRead.KeptUnread -> Unit
            VerbaOwnRead.Unknown -> refresh()
        }
    }

    override fun onSlackRead(data: String) =
        front.dismiss(VerbaPushTags.of(VerbaLive.slackChannelsRead(data, mutableState.value.desks).map(VerbaChatKeys::slack)))

    override fun onSlackDeskCounts(data: String) {
        val channelId = VerbaLive.channelIdOf(data)
        viewModelScope.launch {
            if (channelId != null && readingKey == VerbaChatKeys.slack(channelId)) {
                client.markSlackChannelRead(channelId)
            }
            refreshDesks()
            refreshCounts()
        }
    }

    override fun onSlackShown(channelId: Long) = front.dismiss(VerbaPushTags.of(listOf(VerbaChatKeys.slack(channelId))))

    override fun openThread(channelId: Long, threadTs: String) = front.openThread(channelId, threadTs)

    override fun closeThread(channelId: Long, threadTs: String) = front.closeThread(channelId, threadTs)

    override fun onMyChatLists(data: String) {
        val lists = VerbaLive.chatLists(data)
        if (lists == null) {
            refresh()
            return
        }
        mutableState.update { state ->
            state.copy(settings = state.settings?.let { keepingWaitingSaves(it.copy(starred = lists.starred, categories = lists.categories, mutedDesks = lists.muted ?: it.mutedDesks)) })
        }
        if (lists.muted != null) {
            refreshDesks()
        }
    }

    override fun onSlackMessage(data: String) {
        val hub = mutableState.value
        val key = listOfNotNull(VerbaLive.payloadOf(data)?.get("channel_id"), VerbaLive.payloadOf(data)?.get("ts")).joinToString(":")
        if (key in countedSlackMessages) {
            return
        }
        val desks = VerbaLive.counted(hub.desks, data, hub.myId, readingKey, hub.mutedDeskIds)
        if (desks == null) {
            refreshDesks()
            return
        }
        countedSlackMessages.addLast(key)
        if (countedSlackMessages.size > COUNTED_KEPT) {
            countedSlackMessages.removeFirst()
        }
        localChanges++
        mutableState.update { it.copy(desks = desks) }
    }

    override fun refreshDesks() {
        if (refreshJob?.isActive == true) {
            isRefreshWanted = true
            return
        }
        if (desksJob?.isActive == true) {
            areDesksWanted = true
            return
        }
        desksJob = viewModelScope.launch {
            do {
                areDesksWanted = false
                val changesAtStart = localChanges
                val desks = (client.slackDesks() as? GoodsOutResult.Loaded)?.value
                desks?.let(saved::forgetUnlisted)
                if (desks != null && localChanges == changesAtStart) {
                    mutableState.update { VerbaReading.readWhole(it.copy(desks = desks), readingKey) }
                } else if (desks != null) {
                    areDesksWanted = true
                }
            } while (areDesksWanted)
        }
    }

    override fun refreshByHand() {
        mutableState.update { it.copy(isRefreshingByHand = true) }
        refresh()
    }

    override fun refresh() {
        if (refreshJob?.isActive == true) {
            isRefreshWanted = true
            return
        }
        isRefreshWanted = false
        refreshJob = viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true, minute = it.minute + 1) }
            val changesAtStart = localChanges
            val startedAt = System.currentTimeMillis()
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
                    settings = (settings.await() as? GoodsOutResult.Loaded)?.value?.let(::keepingWaitingSaves) ?: current.settings,
                    conversations = (conversations.await() as? GoodsOutResult.Loaded)?.value?.data?.takeUnless { isOvertaken } ?: current.conversations,
                    listAvatars = (conversations.await() as? GoodsOutResult.Loaded)?.value?.avatars ?: current.listAvatars,
                    desks = (desks.await() as? GoodsOutResult.Loaded)?.value?.takeUnless { isOvertaken } ?: current.desks,
                    coworkers = (coworkers.await() as? GoodsOutResult.Loaded)?.value?.data ?: current.coworkers,
                    myPresence = (coworkers.await() as? GoodsOutResult.Loaded)?.value?.me?.takeUnless { isOvertaken } ?: current.myPresence,
                    isLoading = false,
                    isRefreshingByHand = current.isRefreshingByHand && (isOvertaken || isRefreshWanted),
                    hasLoaded = true,
                    problem = failure?.problem(),
                    isSessionExpired = failure is GoodsOutResult.SessionExpired,
                ).let { VerbaReading.readWhole(it, readingKey) }.withCounts((counts.await() as? GoodsOutResult.Loaded)?.value)
            }
            if (failure == null && !isOvertaken) {
                front.dismissRead(mutableState.value, startedAt)
            }
            (conversations.await() as? GoodsOutResult.Loaded)?.let { saved.forgetUnlisted(it.value.data) }
            (desks.await() as? GoodsOutResult.Loaded)?.let { saved.forgetUnlisted(it.value) }
            if (failure == null) {
                fetchRecentChatsOnce()
            }
            if (conversations.await() is GoodsOutResult.Loaded) {
                client.markDelivered()
            }
            if (isOvertaken || isRefreshWanted) {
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
        waitingStarSaves++
        viewModelScope.launch {
            val result = starSaves.withLock {
                if (version != starVersion) {
                    return@withLock null
                }
                val latest = mutableState.value.settings?.starred ?: wanted
                client.updateSettings(buildJsonObject { put("desk_starred", JsonArray(latest.map { JsonPrimitive(it) })) })
            }
            waitingStarSaves--
            when {
                result == null -> onDone(willBeStarred)
                version != starVersion -> onDone(willBeStarred)
                result is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(settings = keepingWaitingSaves(result.value)) }
                    onDone(willBeStarred)
                }
                else -> mutableState.update { state -> state.copy(settings = state.settings?.copy(starred = settings.starred)) }
            }
        }
    }

    private var starVersion = 0
    private var waitingStarSaves = 0
    private val starSaves = Mutex()

    private var waitingMuteSaves = 0
    private val muteSaves = Mutex()

    override fun setDeskMuted(channelId: Long, isMuted: Boolean, onDone: (VerbaChangeOutcome) -> Unit) {
        if (mutableState.value.settings == null) {
            onDone(VerbaChangeOutcome.Refused(null))
            return
        }
        localChanges++
        waitingMuteSaves++
        mutableState.update { VerbaDeskMutes.applied(it, channelId, isMuted) }
        viewModelScope.launch {
            val result = muteSaves.withLock {
                val latest = mutableState.value.settings?.mutedDesks.orEmpty()
                client.updateSettings(buildJsonObject { put(VerbaDeskMutes.SETTING, JsonArray(latest.map { JsonPrimitive(it) })) })
            }
            if (result is GoodsOutResult.Loaded) {
                waitingMuteSaves--
                mutableState.update { it.copy(settings = keepingWaitingSaves(result.value)) }
            } else {
                val fresh = (client.settings() as? GoodsOutResult.Loaded)?.value
                waitingMuteSaves--
                localChanges++
                mutableState.update { state ->
                    when {
                        waitingMuteSaves > 0 -> state
                        fresh != null -> VerbaDeskMutes.reloaded(state.copy(settings = keepingWaitingSaves(fresh)), channelId)
                        else -> VerbaDeskMutes.applied(state, channelId, !isMuted)
                    }
                }
                refreshDesks()
            }
            onDone(VerbaChatViewModel.changeOutcomeOf(result))
        }
    }

    override fun saveSettings(changes: JsonObject, onDone: (Boolean) -> Unit) {
        viewModelScope.launch {
            when (val result = client.updateSettings(changes)) {
                is GoodsOutResult.Loaded -> {
                    mutableState.update { it.copy(settings = keepingWaitingSaves(result.value)) }
                    onDone(true)
                }
                else -> onDone(false)
            }
        }
    }

    override fun replaceSettings(settings: VerbaSettings) {
        mutableState.update { it.copy(settings = keepingWaitingSaves(settings)) }
    }

    override fun refreshPresence() {
        mutableState.update { it.copy(minute = it.minute + 1) }
        if (refreshJob?.isActive == true || presenceJob?.isActive == true) {
            return
        }
        presenceJob = viewModelScope.launch {
            val changesAtStart = localChanges
            val page = (client.presencePage() as? GoodsOutResult.Loaded)?.value ?: return@launch
            mutableState.update { current ->
                current.copy(
                    coworkers = VerbaNameMarks.withPresence(current.coworkers, page.data),
                    myPresence = page.me?.takeIf { localChanges == changesAtStart } ?: current.myPresence,
                )
            }
        }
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
        saved.forget(ulid)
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

    private fun keepingWaitingSaves(fresh: VerbaSettings): VerbaSettings {
        val starred = if (waitingStarSaves == 0) fresh.starred else mutableState.value.settings?.starred ?: fresh.starred
        val mutedDesks = if (waitingMuteSaves == 0) fresh.mutedDesks else mutableState.value.settings?.mutedDesks ?: fresh.mutedDesks
        return keepingWaitingCategories(fresh.copy(starred = starred, mutedDesks = mutedDesks))
    }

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
        keptUnread = keptUnread - VerbaReadAll.keysOf(plan)
        mutableState.update { VerbaReadAll.applied(it, plan) }
        viewModelScope.launch {
            val conversationReads = plan.conversationUlids.map { ulid -> async { client.markRead(ulid) } }
            val everyDeskRead = if (plan.isEveryDeskAtOnce) listOf(async { client.markAllSlackRead() }) else emptyList()
            val slackReads = plan.oneByOne.map { channelId -> async { client.markSlackChannelRead(channelId) } }
            val results = (conversationReads + everyDeskRead + slackReads).map { it.await() }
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
