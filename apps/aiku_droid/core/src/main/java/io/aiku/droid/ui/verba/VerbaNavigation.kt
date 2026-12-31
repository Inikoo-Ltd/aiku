package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.ui.Alignment
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.sp
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.startConversation
import io.aiku.droid.data.api.startDirect
import io.aiku.droid.data.api.openContext
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.data.live.LiveEventNames
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaNewChatRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.navigation.VerbaSlackThreadRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

const val LIVE_STAFF_TYPING = "staff-typing"
const val LIVE_STAFF_READ = "staff-conversation-read"
const val LIVE_STAFF_DELIVERED = "staff-conversation-delivered"
const val LIVE_STAFF_UPDATED = "staff-message-updated"
const val LIVE_STAFF_DELETED = "staff-message-deleted"
const val LIVE_STAFF_REACTION = "staff-message-reaction"
const val LIVE_STAFF_TRANSLATED = "staff-message-translated"
const val LIVE_STAFF_ARCHIVED = "staff-conversation-archived"
const val LIVE_SLACK_MESSAGE = "slack-message"
const val LIVE_SLACK_READ = "slack-channel-read"
const val LIVE_SLACK_DESK_COUNTS = "slack-desk-counts"
const val LIVE_STAFF_CALL = "staff-call"
const val LIVE_CHAT_LISTS = "my-chat-lists"
const val LIVE_CHAT_MEMBERS = "staff-conversation-members"
const val LIVE_MY_PRESENCE = "my-presence"
const val LIVE_CALL_SUMMARIES = "call-summaries-update"
const val LIVE_STAFF_NOTES = "staff-notes-changed"

val LIVE_VERBA_LIST_EVENTS = setOf(LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_ARCHIVED, LIVE_STAFF_DELETED, LIVE_SLACK_READ, LIVE_CHAT_MEMBERS, LIVE_MY_PRESENCE)
val LIVE_VERBA_MESSAGE_EVENTS = setOf(LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_REACTION, LIVE_STAFF_TRANSLATED, LIVE_STAFF_UPDATED, LIVE_STAFF_DELETED)
val LIVE_VERBA_SLACK_EVENTS = setOf(LIVE_SLACK_MESSAGE)
val LIVE_VERBA_COUNT_EVENTS = setOf(LIVE_STAFF_CALL, LIVE_CALL_SUMMARIES)
val LIVE_VERBA_CHAT_EVENTS = setOf(LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_REACTION, LIVE_STAFF_TRANSLATED, LIVE_STAFF_UPDATED, LIVE_STAFF_DELETED, LIVE_STAFF_READ, LIVE_STAFF_DELIVERED)

fun NavGraphBuilder.verbaDestinations(container: AppContainer) {
    composable<VerbaRoute> { entry -> VerbaScreen(section = entry.toRoute<VerbaRoute>().section) }
    composable<VerbaChatRoute> { entry ->
        val route = entry.toRoute<VerbaChatRoute>()
        val chat: VerbaChatViewModel = viewModel(
            key = "verba-chat-${route.ulid}",
            factory = viewModelFactory { initializer { VerbaChatViewModel(container.verbaClient, container.verbaDrafts, route.ulid, saved = container.verbaSavedChats) } },
        )
        WithVerbaLinks { VerbaChatScreen(chat = chat, fallbackTitle = route.title, focusMessageId = route.messageId) }
    }
    composable<VerbaSlackChatRoute> { entry ->
        val route = entry.toRoute<VerbaSlackChatRoute>()
        val chat: VerbaSlackChatViewModel = viewModel(
            key = "verba-slack-${route.channelId}",
            factory = viewModelFactory { initializer { VerbaSlackChatViewModel(container.verbaClient, container.verbaDrafts, route.channelId, container.verbaSavedChats) } },
        )
        WithVerbaLinks { VerbaSlackChatScreen(chat = chat, fallbackTitle = route.title, focusTs = route.focusTs) }
    }
    composable<VerbaSlackThreadRoute> { entry ->
        val route = entry.toRoute<VerbaSlackThreadRoute>()
        val thread: VerbaSlackThreadViewModel = viewModel(
            key = "verba-slack-thread-${route.channelId}-${route.ts}",
            factory = viewModelFactory { initializer { VerbaSlackThreadViewModel(container.verbaClient, container.verbaDrafts, route.channelId, route.ts) } },
        )
        WithVerbaLinks { VerbaSlackThreadScreen(thread = thread, channelTitle = route.title, focusTs = route.focusTs) }
    }
    composable<VerbaNewChatRoute> { VerbaNewChatScreen() }
    composable<VerbaNotesRoute> { VerbaNotesScreen(notes = container.verbaNotes, clipboard = container.noteClipboard) }
    verbaChatExtrasDestinations(container)
    verbaHubExtrasDestinations(container)
    verbaCallDestinations(container)
}

@Composable
internal fun WithVerbaLinks(content: @Composable () -> Unit) {
    val opener = rememberVerbaLinkOpener()
    val openLink = remember(opener) { { url: String -> opener(url, "") } }
    CompositionLocalProvider(LocalVerbaLinkOpener provides openLink, content = content)
}

@Composable
fun rememberWebOpener(): (String) -> Unit {
    val files = rememberFileOpener()
    return remember(files) { { url -> files.openLink(url) } }
}

@Composable
fun rememberDirectOpener(): (userId: Long, name: String) -> Unit {
    val navigator = LocalAppNavigator.current
    val hub = LocalVerbaHub.current
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    return remember(navigator, hub, client, toasts, resources, scope) {
        { userId, name ->
            val existing = VerbaPeopleRules.existingDirect(hub.state.value.conversations, userId, hub.state.value.settings?.userId)
            if (existing != null) {
                navigator.open(VerbaChatRoute(ulid = existing.ulid, title = name))
            } else {
                scope.launch {
                    when (val result = client.startDirect(userId)) {
                        is GoodsOutResult.Loaded -> {
                            hub.refresh()
                            navigator.open(VerbaChatRoute(ulid = result.value.ulid, title = name))
                        }
                        else -> toasts.show(resources.getString(R.string.verba_new_verb_failed), ToastKind.Error)
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaNewChatScreen() {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val staff = LocalStaff.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val opener = rememberDirectOpener()
    val colors = LocalAikuColors.current
    var query by rememberSaveable { mutableStateOf("") }
    var picked by rememberSaveable { mutableStateOf(listOf<Long>()) }
    var isStarting by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    val now = hub.rememberNow()
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    val people = hub.coworkers.filter { it.id != myId && hub.isCalled(it.id, it.name, query) }
    val nameOf = { userId: Long -> hub.coworker(userId)?.let { hub.nameOf(it.id, it.name) }.orEmpty() }
    val start: () -> Unit = {
        problem = null
        val single = picked.singleOrNull()
        if (single != null) {
            opener(single, nameOf(single))
        } else {
            val title = VerbaPeopleRules.groupTitle(picked.map(nameOf))
            val existing = VerbaPeopleRules.existingGroup(hub.conversations, picked.toSet(), myId)
            if (existing != null) {
                navigator.open(VerbaChatRoute(ulid = existing.ulid, title = title))
            } else {
                isStarting = true
                scope.launch {
                    when (val result = client.startConversation(picked)) {
                        is GoodsOutResult.Loaded -> {
                            hubController.replaceConversation(result.value)
                            navigator.open(VerbaChatRoute(ulid = result.value.ulid, title = title))
                        }
                        else -> problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
                            ?: resources.getString(R.string.verba_new_chat_failed)
                    }
                    isStarting = false
                }
            }
        }
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_new_verb_title)) },
        activeTab = MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(top = 12.dp, bottom = 16.dp),
        footer = if (picked.isEmpty()) {
            null
        } else {
            {
                problem?.let { Text(text = it, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.danger) }
                AikuButton(
                    text = stringResource(if (picked.size > 1) R.string.verba_new_chat_start_group else R.string.verba_new_chat_start),
                    onClick = start,
                    isLoading = isStarting,
                    enabled = !isStarting,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        },
    ) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_new_verb_search), modifier = Modifier.padding(horizontal = 16.dp))
        if (picked.isNotEmpty()) {
            FlowRow(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
            ) {
                picked.forEach { userId ->
                    VerbaPickedPerson(name = nameOf(userId), avatarUrl = hub.coworker(userId)?.avatar?.url, onRemove = {
                        problem = null
                        picked = VerbaPeopleRules.picked(picked, userId)
                    })
                }
            }
        }
        Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
            people.forEachIndexed { index, person ->
                if (index > 0) {
                    RowDivider()
                }
                val name = hub.nameOf(person.id, person.name)
                val isPicked = person.id in picked
                val marks = hub.nameMarksOf(person.id)
                VerbaChatRow(
                    title = name,
                    marks = marks,
                    preview = nameMarksLine(marks, now),
                    time = "",
                    unread = 0,
                    isStarred = false,
                    onClick = {
                        problem = null
                        picked = VerbaPeopleRules.picked(picked, person.id)
                    },
                    onToggleStar = null,
                    modifier = Modifier.semantics { selected = isPicked },
                    leading = {
                        Box {
                            VerbaAvatar(name = name, url = person.avatar?.url, presence = person.presence(now.toEpochSecond()))
                            if (isPicked) {
                                Box(
                                    contentAlignment = Alignment.Center,
                                    modifier = Modifier.align(Alignment.BottomEnd).size(18.dp).clip(CircleShape).background(colors.primary),
                                ) {
                                    Icon(painter = painterResource(R.drawable.ic_ui_check), contentDescription = null, tint = colors.onPrimary, modifier = Modifier.size(12.dp))
                                }
                            }
                        }
                    },
                )
            }
        }
    }
}

@Composable
private fun VerbaPickedPerson(name: String, avatarUrl: String?, onRemove: () -> Unit) {
    val colors = LocalAikuColors.current
    val pill = RoundedCornerShape(999.dp)
    val removeLabel = stringResource(R.string.verba_new_chat_remove)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .heightIn(min = 36.dp)
            .clip(pill)
            .background(colors.soft)
            .border(1.dp, colors.softBorder, pill)
            .clickable(role = Role.Button, onClickLabel = removeLabel, onClick = onRemove)
            .padding(start = 4.dp, end = 10.dp),
    ) {
        VerbaAvatar(name = name, url = avatarUrl, size = 26.dp)
        Text(text = name, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.softInk, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Icon(painter = painterResource(R.drawable.ic_ui_close), contentDescription = removeLabel, tint = colors.softInk, modifier = Modifier.size(14.dp))
    }
}

@Composable
fun VerbaContextChatScreen(container: AppContainer, contextType: String, contextId: Long, reference: String) {
    var ulid by rememberSaveable(contextType, contextId) { mutableStateOf<String?>(null) }
    var problem by remember { mutableStateOf<io.aiku.droid.ui.goodsout.GoodsOutProblem?>(null) }
    var attempt by remember { mutableStateOf(0) }
    val opened = ulid
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    if (VerbaJoinRules.isOpsClosed(contextType, hub.settings?.join)) {
        AppScreen(header = { AppHeader(title = reference) }, activeTab = MainTab.Verba, contentPadding = PaddingValues(vertical = 16.dp)) {
            VerbaOpsClosedNotice(join = hub.settings?.join)
        }
        return
    }
    if (opened == null) {
        androidx.compose.runtime.LaunchedEffect(contextType, contextId, attempt) {
            when (val result = container.verbaClient.openContext(contextType, contextId)) {
                is GoodsOutResult.Loaded -> ulid = result.value.ulid
                else -> problem = result.problem()
            }
        }
        AppScreen(header = { AppHeader(title = reference) }, activeTab = MainTab.Verba) {
            problem?.let {
                io.aiku.droid.ui.goodsout.GoodsOutLoadProblem(problem = it, title = stringResource(R.string.verba_chat_failed), onRetry = {
                    problem = null
                    attempt += 1
                })
            }
        }
        return
    }
    val chat: VerbaChatViewModel = viewModel(
        key = "verba-chat-$opened",
        factory = viewModelFactory { initializer { VerbaChatViewModel(container.verbaClient, container.verbaDrafts, opened, saved = container.verbaSavedChats) } },
    )
    VerbaChatScreen(chat = chat, fallbackTitle = reference)
}

@Composable
fun VerbaComingSoon(modifier: Modifier = Modifier) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp), modifier = modifier.padding(horizontal = 16.dp)) {
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_coming_title), body = stringResource(R.string.verba_coming_body))
    }
}
