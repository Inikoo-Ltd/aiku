package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.AikuApp
import io.aiku.droid.R
import io.aiku.droid.ui.app.verbaTabOf
import io.aiku.droid.ui.navigation.LocalAikuApp
import io.aiku.droid.ui.navigation.ProfileRoute
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.SectionTabItem
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaNewChatRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.navigation.VerbaSettingsRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.Instant
import java.time.LocalDate

@Composable
fun VerbaScreen(section: String) {
    val navigator = LocalAppNavigator.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val current = section.takeIf { it in VerbaSections.all && isSectionShown(it, hub) } ?: VerbaSections.HOME
    val sections = VerbaSections.all.filter { isSectionShown(it, hub) && (it != VerbaSections.ALERTS || hub.alertsFeed != null) }
    val alertsFeed = hub.alertsFeed
    if (current == VerbaSections.ALERTS && alertsFeed != null) {
        VerbaAlertsSection(feed = alertsFeed)
        return
    }
    val tabs = sections.map { key ->
        val count = when (key) {
            VerbaSections.OPS -> hub.unreadOps
            VerbaSections.VERBS -> hub.unreadVerbs
            VerbaSections.DESKS -> hub.unreadDesks
            VerbaSections.ALERTS -> hub.alertsFeed?.unreadCount ?: 0
            else -> 0
        }
        val label = stringResource(sectionLabelOf(key))
        SectionTabItem(label = if (count > 0) "$label $count" else label, isActive = key == current, onClick = { navigator.switchSection(VerbaRoute(key)) })
    }

    val isVerbaApp = LocalAikuApp.current == AikuApp.Verba

    AppScreen(
        header = {
            AppHeader(
                title = stringResource(if (isVerbaApp) sectionLabelOf(current) else R.string.verba_title),
                showBack = false,
                tabs = if (isVerbaApp) emptyList() else tabs,
                actions = {
                    HeaderIconButton(icon = R.drawable.ic_ui_search, description = stringResource(R.string.verba_search), onClick = { navigator.open(VerbaSearchRoute) })
                    HeaderIconButton(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_new_verb), onClick = { navigator.open(VerbaNewChatRoute) })
                    HeaderIconButton(icon = R.drawable.ic_verba_gear, description = stringResource(R.string.verba_settings), onClick = { navigator.open(VerbaSettingsRoute) })
                    if (isVerbaApp) {
                        HeaderIconButton(icon = R.drawable.ic_ui_person, description = stringResource(R.string.profile_title), onClick = { navigator.open(ProfileRoute) })
                    }
                },
            )
        },
        activeTab = if (isVerbaApp) verbaTabOf(current) else MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(start = 0.dp, end = 0.dp, top = 12.dp, bottom = 16.dp),
        refresh = PullRefresh(isRefreshing = hub.isLoading && hub.hasLoaded, onRefresh = hubController::refresh),
    ) {
        if (!hub.hasLoaded) {
            Column(modifier = Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                SkeletonListCard()
                SkeletonListCard()
            }
            return@AppScreen
        }
        hub.problem?.takeIf { hub.conversations.isEmpty() }?.let { problem ->
            Column(modifier = Modifier.padding(horizontal = 16.dp)) {
                GoodsOutLoadProblem(problem = problem, title = stringResource(R.string.verba_failed), onRetry = hubController::refresh)
            }
        }
        VerbaJoinNotice(hub = hub)
        when (current) {
            VerbaSections.OPS -> OpsSection(hub = hub)
            VerbaSections.VERBS -> VerbsSection(hub = hub)
            VerbaSections.DESKS -> DesksSection(hub = hub)
            VerbaSections.ACTIVITY -> VerbaActivitySection()
            VerbaSections.CALLS -> VerbaCallsSection()
            else -> VerbaHomeSection()
        }
    }
}

private fun isSectionShown(section: String, hub: VerbaHubState): Boolean = when (section) {
    VerbaSections.CALLS -> hub.settings?.isCallsEnabled == true
    VerbaSections.ALERTS -> hub.alertsFeed != null || !hub.hasLoaded
    else -> true
}

fun sectionLabelOf(section: String): Int = when (section) {
    VerbaSections.OPS -> R.string.verba_section_ops
    VerbaSections.VERBS -> R.string.verba_section_verbs
    VerbaSections.DESKS -> R.string.verba_section_desks
    VerbaSections.ACTIVITY -> R.string.verba_section_activity
    VerbaSections.CALLS -> R.string.verba_section_calls
    VerbaSections.ALERTS -> R.string.verba_section_alerts
    else -> R.string.verba_section_home
}

@Composable
private fun VerbaJoinNotice(hub: VerbaHubState) {
    val join = hub.settings?.join ?: return
    if (!join.isPending) {
        return
    }
    val colors = LocalAikuColors.current
    val opener = rememberWebOpener()
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .padding(horizontal = 16.dp)
            .fillMaxWidth()
            .clip(shape)
            .background(colors.cautionSoft)
            .border(1.dp, colors.cautionBorder, shape)
            .padding(14.dp),
    ) {
        Text(text = stringResource(R.string.verba_join_title), fontWeight = FontWeight.Bold, fontSize = 15.sp, color = colors.text)
        Text(text = stringResource(R.string.verba_join_body), fontSize = 13.sp, color = colors.textSecondary)
        join.opsDeadline?.let { deadline ->
            VerbaTime.dayOf(deadline)?.let { day -> Text(text = stringResource(R.string.verba_join_deadline, day.toString()), fontSize = 13.sp, color = colors.textSecondary) }
        }
        join.webUrl?.let { url ->
            Text(
                text = stringResource(R.string.verba_join_open),
                fontSize = 14.sp,
                fontWeight = FontWeight.SemiBold,
                color = colors.link,
                modifier = Modifier.clickable(role = Role.Button) { opener(url) }.padding(vertical = 4.dp),
            )
        }
    }
}

private enum class OpsFilter(val label: Int, val contexts: Set<String>?) {
    All(R.string.verba_ops_filter_all, null),
    Unread(R.string.verba_ops_filter_unread, null),
    DeliveryNotes(R.string.verba_ops_filter_delivery_notes, setOf("DeliveryNote")),
    Picking(R.string.verba_ops_filter_picking, setOf("PickingSession")),
    Orders(R.string.verba_ops_filter_orders, setOf("Order")),
    Tasks(R.string.verba_ops_filter_tasks, setOf("StaffTask")),
    Tickets(R.string.verba_ops_filter_tickets, setOf("Ticket")),
}

@Composable
private fun OpsSection(hub: VerbaHubState) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    val filters = OpsFilter.entries
    val chosen = filters[filter]
    val shown = hub.opsConversations
        .filter { conversation ->
            when (chosen) {
                OpsFilter.All -> true
                OpsFilter.Unread -> conversation.unreadCount > 0
                else -> conversation.contextType in chosen.contexts.orEmpty()
            }
        }
        .sortedForList(hub)

    FilterChips(
        options = filters.map { FilterOption(stringResource(it.label)) },
        selectedIndex = filter,
        onSelect = { filter = it },
        modifier = Modifier.padding(horizontal = 16.dp),
    )
    if (shown.isEmpty()) {
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_ops_empty_title), body = stringResource(R.string.verba_ops_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
        return
    }
    ConversationList(conversations = shown, hub = hub)
}

@Composable
private fun VerbsSection(hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    var query by rememberSaveable { mutableStateOf("") }
    val now = remember { Instant.now().epochSecond }
    val online = hub.coworkers.filter { it.isOnline(now) }
    val teams = hub.verbConversations.filter { it.team != null }.filterByQuery(query, hub)
    val directs = hub.verbConversations.filter { it.team == null }.filterByQuery(query, hub)
    val directSlack = hub.desks.directsWithoutNotes.filter { query.isBlank() || it.displayName().contains(query, ignoreCase = true) }
    val notesTitle = stringResource(R.string.verba_personal_notes)
    val personalNotes = hub.desks.personalNotes?.takeIf { query.isBlank() || notesTitle.contains(query, ignoreCase = true) }

    SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_find_coworker), modifier = Modifier.padding(horizontal = 16.dp))
    if (query.isNotBlank()) {
        val people = hub.coworkers.filter { it.name.contains(query, ignoreCase = true) }.take(MAX_PEOPLE_RESULTS)
        if (people.isNotEmpty()) {
            PeopleRow(people = people, hub = hub, now = now)
        }
    }
    if (online.isNotEmpty() && query.isBlank()) {
        GroupLabel(text = stringResource(R.string.verba_online_now, online.size), modifier = Modifier.padding(horizontal = 16.dp))
        PeopleRow(people = online.take(MAX_ONLINE_SHOWN), hub = hub, now = now)
    }
    personalNotes?.let { notes ->
        SlackChannelList(channels = listOf(notes), hub = hub)
    }
    if (teams.isNotEmpty()) {
        GroupLabel(text = stringResource(R.string.verba_teams), modifier = Modifier.padding(horizontal = 16.dp))
        ConversationList(conversations = teams.sortedForList(hub), hub = hub)
    }
    GroupLabel(text = stringResource(R.string.verba_direct_messages), modifier = Modifier.padding(horizontal = 16.dp))
    if (directs.isEmpty() && directSlack.isEmpty()) {
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_verbs_empty_title), body = stringResource(R.string.verba_verbs_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
    } else {
        ConversationList(conversations = directs.sortedForList(hub), hub = hub)
        if (directSlack.isNotEmpty()) {
            SlackChannelList(channels = directSlack, hub = hub)
        }
    }
    Text(
        text = stringResource(R.string.verba_new_verb),
        fontWeight = FontWeight.SemiBold,
        color = LocalAikuColors.current.link,
        modifier = Modifier
            .padding(horizontal = 16.dp)
            .clickable(role = Role.Button) { navigator.open(VerbaNewChatRoute) }
            .padding(vertical = 8.dp),
    )
}

@Composable
private fun PeopleRow(people: List<VerbaCoworker>, hub: VerbaHubState, now: Long) {
    val opener = rememberDirectOpener()
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState())
            .padding(horizontal = 16.dp),
    ) {
        people.forEach { person ->
            val name = hub.nameOf(person.id, person.name)
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier
                    .width(64.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(role = Role.Button, onClickLabel = name) { opener(person.id, name) }
                    .padding(vertical = 4.dp),
            ) {
                VerbaAvatar(name = name, url = person.avatar?.url, size = 48.dp, isOnline = person.isOnline(now))
                Text(text = name.substringBefore(' '), fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, color = LocalAikuColors.current.textSecondary)
            }
        }
    }
}

private enum class DeskFilter(val label: Int) { All(R.string.verba_desks_filter_all), Public(R.string.verba_desks_filter_public), Private(R.string.verba_desks_filter_private) }

@Composable
private fun DesksSection(hub: VerbaHubState) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var query by rememberSaveable { mutableStateOf("") }
    val chosen = DeskFilter.entries[filter]
    val everyChannel = hub.desks.everyChannel
    val channels = (if (query.isBlank()) hub.deskChannels else everyChannel.filter { it.displayName().contains(query, ignoreCase = true) })
        .filter { chosen == DeskFilter.All || (chosen == DeskFilter.Private) == it.isPrivate }
        .sortedWith(compareByDescending<VerbaSlackChannel> { it.starKey in hub.starred }.thenByDescending { it.mentions }.thenByDescending { it.unread }.thenBy { it.name.orEmpty() })
    val conversations = hub.deskConversations
        .filter { chosen != DeskFilter.Private }
        .filterByQuery(query, hub)
        .sortedForList(hub)

    FilterChips(
        options = DeskFilter.entries.map { FilterOption(stringResource(it.label)) },
        selectedIndex = filter,
        onSelect = { filter = it },
        modifier = Modifier.padding(horizontal = 16.dp),
    )
    SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_desks_search), modifier = Modifier.padding(horizontal = 16.dp))
    var isBrowsing by rememberSaveable { mutableStateOf(false) }
    Text(
        text = stringResource(R.string.verba_browse_desks),
        fontWeight = FontWeight.SemiBold,
        color = LocalAikuColors.current.link,
        modifier = Modifier.padding(horizontal = 16.dp).clickable(role = Role.Button) { isBrowsing = true }.padding(vertical = 4.dp),
    )
    if (isBrowsing) {
        VerbaBrowseDesksSheet(onDismiss = { isBrowsing = false })
    }
    if (channels.isEmpty() && conversations.isEmpty()) {
        EmptyState(icon = R.drawable.ic_verba_hashtag, title = stringResource(R.string.verba_desks_empty_title), body = stringResource(R.string.verba_desks_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
        return
    }
    if (conversations.isNotEmpty()) {
        ConversationList(conversations = conversations, hub = hub)
    }
    if (channels.isNotEmpty()) {
        SlackChannelList(channels = channels, hub = hub)
    }
}

@Composable
private fun ConversationList(conversations: List<VerbaConversation>, hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    val myId = hub.settings?.userId ?: LocalStaff.current.userId
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    val starToggle = rememberStarToggle()
    var optionsFor by remember { mutableStateOf<Pair<VerbaConversation, String>?>(null) }
    val controls = rememberConversationControls()

    Column(modifier = Modifier.fillMaxWidth().background(LocalAikuColors.current.surface)) {
        conversations.forEachIndexed { index, conversation ->
            if (index > 0) {
                RowDivider()
            }
            val title = conversationTitle(conversation, myId, hub)
            VerbaChatRow(
                title = title,
                preview = conversationPreview(conversation, myId, hub),
                time = VerbaTime.listLabel(conversation.lastMessageAt, today, yesterday),
                unread = conversation.unreadCount,
                isStarred = conversation.starKey in hub.starred,
                hasMention = conversation.hasMention,
                tag = if (conversation.isOps) stringResource(contextLabelOf(conversation.contextType)) else null,
                onClick = { navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = title)) },
                onToggleStar = { starToggle(conversation.starKey) },
                leading = { VerbaConversationAvatar(conversation = conversation, myId = myId, hub = hub) },
                isMuted = conversation.isMuted,
                onLongPress = { optionsFor = conversation to title },
            )
        }
    }
    optionsFor?.let { (conversation, title) ->
        VerbaConversationRowSheet(conversation = conversation, title = title, controls = controls, onDismiss = { optionsFor = null })
    }
}

@Composable
private fun SlackChannelList(channels: List<VerbaSlackChannel>, hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    val starToggle = rememberStarToggle()
    val slackTag = stringResource(R.string.verba_desks_slack_tag)
    val privateTag = stringResource(R.string.verba_desks_private_tag)

    Column(modifier = Modifier.fillMaxWidth().background(LocalAikuColors.current.surface)) {
        channels.forEachIndexed { index, channel ->
            if (index > 0) {
                RowDivider()
            }
            val title = channel.listTitle()
            VerbaChatRow(
                title = title,
                preview = channel.lastMessage.orEmpty(),
                time = VerbaTime.listLabel(channel.lastMessageAt, today, yesterday),
                unread = channel.mentions,
                isStarred = channel.starKey in hub.starred,
                hasMention = channel.mentions > 0,
                tag = when {
                    channel.isNotes -> null
                    channel.isPrivate && channel.directType == null -> privateTag
                    else -> slackTag
                },
                onClick = { navigator.open(VerbaSlackChatRoute(channelId = channel.id, title = title)) },
                onToggleStar = if (channel.directType == null) ({ starToggle(channel.starKey) }) else null,
                leading = { VerbaChannelBadge(isPrivate = channel.isPrivate, isNotes = channel.isNotes) },
            )
        }
    }
}

@Composable
fun rememberStarToggle(): (String) -> Unit {
    val hub = LocalVerbaHub.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    return remember(hub, toasts, resources) {
        { key ->
            hub.toggleStar(key) { isStarred ->
                toasts.show(
                    text = resources.getString(if (isStarred) R.string.verba_starred_toast else R.string.verba_unstarred_toast),
                    kind = ToastKind.Info,
                    actionLabel = resources.getString(R.string.verba_undo),
                    onAction = { hub.toggleStar(key) },
                )
            }
        }
    }
}

private fun List<VerbaConversation>.sortedForList(hub: VerbaHubState): List<VerbaConversation> =
    sortedWith(compareByDescending<VerbaConversation> { it.starKey in hub.starred }.thenByDescending { VerbaTime.instantOf(it.lastMessageAt) ?: Instant.EPOCH })

@Composable
private fun List<VerbaConversation>.filterByQuery(query: String, hub: VerbaHubState): List<VerbaConversation> {
    if (query.isBlank()) {
        return this
    }
    val myId = hub.settings?.userId ?: LocalStaff.current.userId
    return filter { conversation ->
        val title = conversation.name ?: conversation.participants.filter { it.id != myId }.joinToString { hub.nameOf(it.id, it.name) }
        title.contains(query, ignoreCase = true)
    }
}

private const val MAX_ONLINE_SHOWN = 12
private const val MAX_PEOPLE_RESULTS = 20
