package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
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
import io.aiku.droid.data.api.startDirect
import io.aiku.droid.data.api.openContext
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.data.live.LiveEventNames
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaNewChatRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.navigation.VerbaSlackThreadRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import java.time.Instant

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
const val LIVE_STAFF_CALL = "staff-call"

val LIVE_VERBA_LIST_EVENTS = setOf(LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_READ, LIVE_STAFF_ARCHIVED, LIVE_STAFF_DELETED, LIVE_SLACK_READ)
val LIVE_VERBA_CHAT_EVENTS = setOf(LiveEventNames.STAFF_MESSAGE, LIVE_STAFF_REACTION, LIVE_STAFF_TRANSLATED, LIVE_STAFF_UPDATED, LIVE_STAFF_DELETED, LIVE_STAFF_READ, LIVE_STAFF_DELIVERED)

fun NavGraphBuilder.verbaDestinations(container: AppContainer) {
    composable<VerbaRoute> { entry -> VerbaScreen(section = entry.toRoute<VerbaRoute>().section) }
    composable<VerbaChatRoute> { entry ->
        val route = entry.toRoute<VerbaChatRoute>()
        val chat: VerbaChatViewModel = viewModel(
            key = "verba-chat-${route.ulid}",
            factory = viewModelFactory { initializer { VerbaChatViewModel(container.verbaClient, route.ulid) } },
        )
        WithVerbaLinks { VerbaChatScreen(chat = chat, fallbackTitle = route.title, focusMessageId = route.messageId) }
    }
    composable<VerbaSlackChatRoute> { entry ->
        val route = entry.toRoute<VerbaSlackChatRoute>()
        val chat: VerbaSlackChatViewModel = viewModel(
            key = "verba-slack-${route.channelId}",
            factory = viewModelFactory { initializer { VerbaSlackChatViewModel(container.verbaClient, route.channelId) } },
        )
        WithVerbaLinks { VerbaSlackChatScreen(chat = chat, fallbackTitle = route.title) }
    }
    composable<VerbaSlackThreadRoute> { entry ->
        val route = entry.toRoute<VerbaSlackThreadRoute>()
        val thread: VerbaSlackThreadViewModel = viewModel(
            key = "verba-slack-thread-${route.channelId}-${route.ts}",
            factory = viewModelFactory { initializer { VerbaSlackThreadViewModel(container.verbaClient, route.channelId, route.ts) } },
        )
        WithVerbaLinks { VerbaSlackThreadScreen(thread = thread, channelTitle = route.title) }
    }
    composable<VerbaNewChatRoute> { VerbaNewChatScreen() }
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
            val myId = hub.state.value.settings?.userId
            val existing = hub.state.value.conversations.firstOrNull { conversation ->
                conversation.isDirect && conversation.participants.any { it.id == userId } && conversation.participants.all { it.id == userId || it.id == myId }
            }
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

@Composable
fun VerbaNewChatScreen() {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val opener = rememberDirectOpener()
    var query by rememberSaveable { mutableStateOf("") }
    val now = remember { Instant.now().epochSecond }
    val people = hub.coworkers.filter { query.isBlank() || hub.nameOf(it.id, it.name).contains(query, ignoreCase = true) }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_new_verb_title)) },
        activeTab = MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(top = 12.dp, bottom = 16.dp),
    ) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_new_verb_search), modifier = Modifier.padding(horizontal = 16.dp))
        Column(modifier = Modifier.fillMaxWidth().background(LocalAikuColors.current.surface)) {
            people.forEachIndexed { index, person ->
                if (index > 0) {
                    RowDivider()
                }
                val name = hub.nameOf(person.id, person.name)
                VerbaChatRow(
                    title = name,
                    preview = person.status?.let { listOfNotNull(it.emoji, it.text).joinToString(" ") }.orEmpty(),
                    time = "",
                    unread = 0,
                    isStarred = false,
                    onClick = { opener(person.id, name) },
                    onToggleStar = null,
                    leading = { VerbaAvatar(name = name, url = person.avatar?.url, isOnline = person.isOnline(now)) },
                )
            }
        }
    }
}

@Composable
fun VerbaContextChatScreen(container: AppContainer, contextType: String, contextId: Long, reference: String) {
    var ulid by rememberSaveable(contextType, contextId) { mutableStateOf<String?>(null) }
    var problem by remember { mutableStateOf<io.aiku.droid.ui.goodsout.GoodsOutProblem?>(null) }
    var attempt by remember { mutableStateOf(0) }
    val opened = ulid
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
        factory = viewModelFactory { initializer { VerbaChatViewModel(container.verbaClient, opened) } },
    )
    VerbaChatScreen(chat = chat, fallbackTitle = reference)
}

@Composable
fun VerbaComingSoon(modifier: Modifier = Modifier) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp), modifier = modifier.padding(horizontal = 16.dp)) {
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_coming_title), body = stringResource(R.string.verba_coming_body))
    }
}
