package io.aiku.droid.ui.verba

import androidx.compose.ui.res.painterResource
import androidx.compose.material3.Icon
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.Box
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
import io.aiku.droid.ui.app.isVerbaHomePage
import io.aiku.droid.ui.app.verbaTabOf
import io.aiku.droid.ui.navigation.LocalAikuApp
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaJoinState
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
            VerbaSections.ALERTS -> hub.alertsFeed?.let { hub.badgeOf(it) } ?: 0
            VerbaSections.ACTIVITY -> hub.unreadActivity
            VerbaSections.CALLS -> hub.unreadCalls
            else -> 0
        }
        val label = stringResource(sectionLabelOf(key))
        SectionTabItem(label = if (count > 0) "$label $count" else label, isActive = key == current, onClick = { navigator.switchSection(VerbaRoute(key)) })
    }

    val isVerbaApp = LocalAikuApp.current == AikuApp.Verba
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val canMarkAllRead = VerbaReadAll.hasSomethingUnread(current, hub)
    val isHomePage = isVerbaApp && isVerbaHomePage(current)
    val opener = rememberWebOpener()
    val meetingUrl = hub.settings?.join?.webUrl?.let { "${it.trimEnd('/')}/calls" }
    var isNewDeskOpen by remember { mutableStateOf(false) }

    AppScreen(
        header = {
            VerbaSidebarColors(isOn = isVerbaApp) {
                AppHeader(
                    title = stringResource(if (isVerbaApp) sectionLabelOf(current) else R.string.verba_title),
                    showBack = isHomePage,
                    tabs = if (isVerbaApp) emptyList() else tabs,
                    leading = if (isVerbaApp && !isHomePage) ({ VerbaMe() }) else null,
                    actions = {
                        if (!isHomePage) {
                            HeaderIconButton(icon = R.drawable.ic_ui_search, description = stringResource(R.string.verba_search), onClick = { navigator.open(VerbaSearchRoute()) })
                        }
                        if (canMarkAllRead) {
                            HeaderIconButton(
                                icon = R.drawable.ic_verba_mail_open,
                                description = stringResource(R.string.verba_activity_mark_all),
                                onClick = { hubController.markAllRead(current) { toasts.show(resources.getString(R.string.verba_change_failed), ToastKind.Error) } },
                            )
                        }
                        when {
                            isHomePage && current == VerbaSections.CALLS && meetingUrl != null ->
                                HeaderIconButton(icon = R.drawable.ic_verba_video_line, description = stringResource(R.string.verba_home_new_meeting), onClick = { opener(meetingUrl) })
                            isHomePage || (isVerbaApp && current == VerbaSections.HOME) -> Unit
                            isVerbaApp && current == VerbaSections.DESKS ->
                                HeaderIconButton(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_home_new_desk), onClick = { isNewDeskOpen = true })
                            else -> HeaderIconButton(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_new_verb), onClick = { navigator.open(VerbaNewChatRoute) })
                        }
                        if (!isVerbaApp) {
                            HeaderIconButton(icon = R.drawable.ic_verba_gear, description = stringResource(R.string.verba_settings), onClick = { navigator.open(VerbaSettingsRoute()) })
                        }
                    },
                )
            }
        },
        activeTab = if (isVerbaApp) verbaTabOf(current) else MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(start = 0.dp, end = 0.dp, top = 12.dp, bottom = 16.dp),
        refresh = PullRefresh(isRefreshing = hub.isRefreshingByHand && hub.hasLoaded, onRefresh = hubController::refreshByHand),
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
                GoodsOutLoadProblem(problem = problem, title = stringResource(R.string.verba_failed), onRetry = hubController::refreshByHand)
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
    if (isNewDeskOpen) {
        VerbaNewDeskSheet(onDismiss = { isNewDeskOpen = false })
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

object VerbaJoinRules {
    private val closedContexts = setOf("StaffTask", "Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote", "Ticket")

    fun isOpsClosed(contextType: String?, join: VerbaJoinState?): Boolean =
        contextType in closedContexts && join?.ops != null && join.isDeadlinePassed

    fun isDirectClosed(conversation: VerbaConversation?, join: VerbaJoinState?): Boolean =
        conversation?.isDirect == true && conversation.isBotDirect == false && join?.dm != null
}

@Composable
private fun VerbaJoinNotice(hub: VerbaHubState) {
    val join = hub.settings?.join ?: return
    if (!join.isPending) {
        return
    }
    VerbaJoinCard(title = stringResource(R.string.verba_join_title), body = stringResource(R.string.verba_join_body), webUrl = join.webUrl) {
        join.opsDeadline?.let { deadline ->
            VerbaTime.dayOf(deadline)?.let { day -> Text(text = stringResource(R.string.verba_join_deadline, day.toString()), fontSize = 13.sp, color = LocalAikuColors.current.textSecondary) }
        }
    }
}

@Composable
fun VerbaOpsClosedNotice(join: VerbaJoinState?) {
    VerbaJoinCard(title = stringResource(R.string.verba_ops_closed_title), body = stringResource(R.string.verba_ops_closed_body), webUrl = join?.webUrl)
}

@Composable
fun VerbaDirectClosedNotice(join: VerbaJoinState?) {
    VerbaJoinCard(title = null, body = stringResource(R.string.verba_direct_closed_body), webUrl = join?.webUrl)
}

@Composable
private fun VerbaJoinCard(title: String?, body: String, webUrl: String?, extra: @Composable () -> Unit = {}) {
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
        title?.let { Text(text = it, fontWeight = FontWeight.Bold, fontSize = 15.sp, color = colors.text) }
        Text(text = body, fontSize = 13.sp, color = colors.textSecondary)
        extra()
        webUrl?.let { url ->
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
                OpsFilter.Unread -> hub.isUnread(conversation)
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
    val categories = hub.categoriesIn(VerbaSections.OPS)
    val split = VerbaChatCategoryRules.split(shown, categories) { VerbaCategoryKeys.of(it, hub.starred) }
    val shownCategories = VerbaChatCategoryRules.shown(categories, isFiltering = chosen != OpsFilter.All) { split.inCategory(it.id).isNotEmpty() }
    if (shown.isEmpty() && shownCategories.isEmpty()) {
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_ops_empty_title), body = stringResource(R.string.verba_ops_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
        return
    }
    val (starred, others) = VerbaChatGroup(split.rest).split { it in hub.starred }
    val folds = rememberVerbaFolds(VerbaSections.OPS)
    FoldGroup(section = VerbaSections.OPS, key = VerbaFoldRules.STARRED, title = stringResource(R.string.verba_home_starred), group = starred, hub = hub, folds = folds, isFiltering = false)
    CategoryGroups(section = VerbaSections.OPS, categories = shownCategories, conversations = split, channels = null, hub = hub, folds = folds, isFiltering = false)
    FoldGroup(section = VerbaSections.OPS, key = VerbaFoldRules.WORK, title = stringResource(R.string.verba_ops_work), group = others, hub = hub, folds = folds, isFiltering = false)
}

@Composable
private fun FoldGroup(section: String, key: String, title: String, group: VerbaChatGroup, hub: VerbaHubState, folds: VerbaFolds, isFiltering: Boolean) {
    if (group.isEmpty) {
        return
    }
    val isFolded = !isFiltering && folds.isFolded(key)
    VerbaFoldHeader(text = title, isFolded = isFolded, unread = hub.badgeOf(group), onFold = { folds.toggle(key) })
    if (!isFolded) {
        ChatLists(section = section, conversations = group.conversations, channels = group.channels, hub = hub)
    }
}

@Composable
private fun ChatLists(section: String, conversations: List<VerbaConversation>, channels: List<VerbaSlackChannel>, hub: VerbaHubState) {
    if (conversations.isNotEmpty()) {
        ConversationList(conversations = conversations, hub = hub, section = section)
    }
    if (channels.isNotEmpty()) {
        SlackChannelList(channels = channels, hub = hub, section = section)
    }
}

@Composable
private fun CategoryGroups(
    section: String,
    categories: List<VerbaChatCategory>,
    conversations: VerbaCategorySplit<VerbaConversation>,
    channels: VerbaCategorySplit<VerbaSlackChannel>?,
    hub: VerbaHubState,
    folds: VerbaFolds,
    isFiltering: Boolean,
) {
    var managedCategory by remember { mutableStateOf<String?>(null) }
    categories.forEach { category ->
        val inside = VerbaChatGroup(conversations.inCategory(category.id), channels?.inCategory(category.id).orEmpty())
        val foldKey = VerbaFoldRules.ofCategory(category.id)
        val isFolded = !isFiltering && folds.isFolded(foldKey)
        VerbaCategoryHeader(category = category, isFolded = isFolded, onFold = { folds.toggle(foldKey) }, onOptions = { managedCategory = category.id }, unread = hub.badgeOf(inside))
        if (!isFolded) {
            if (inside.isEmpty) {
                VerbaCategoryEmpty()
            }
            ChatLists(section = section, conversations = inside.conversations, channels = inside.channels, hub = hub)
        }
    }
    managedCategory?.let { categoryId -> VerbaManageCategorySheet(categoryId = categoryId, onDismiss = { managedCategory = null }) }
}

@Composable
private fun VerbsSection(hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    var query by rememberSaveable { mutableStateOf("") }
    val now = hub.rememberNow().toEpochSecond()
    val online = hub.coworkers.filter { it.presence(now) == VerbaPresence.Active }
    val directs = hub.verbConversations.filterByQuery(query, hub)
    val directSlack = hub.separateDirects.filter { hub.isCalled(it.otherUserId, it.name.orEmpty(), query) }
    val notesTitle = stringResource(R.string.verba_personal_notes)
    val personalNotes = hub.desks.personalNotes?.takeIf { query.isBlank() || notesTitle.contains(query, ignoreCase = true) }

    SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_find_coworker), modifier = Modifier.padding(horizontal = 16.dp))
    val categories = hub.categoriesIn(VerbaSections.VERBS)
    val directSplit = VerbaChatCategoryRules.split(directs.sortedForList(hub), categories) { VerbaCategoryKeys.of(it, hub.starred) }
    val slackSplit = VerbaChatCategoryRules.split(directSlack, categories) { VerbaCategoryKeys.of(it, hub.starred) }
    val folds = rememberVerbaFolds(VerbaSections.VERBS)
    val isFiltering = query.isNotBlank()
    val (starred, others) = VerbaChatGroup(directSplit.rest, slackSplit.rest).split { it in hub.starred }
    if (query.isNotBlank()) {
        val people = VerbaListing.peopleFound(hub, query, directs, directSlack).take(MAX_PEOPLE_RESULTS)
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
    hub.desks.aikuUserId?.takeIf { query.isBlank() }?.let { aikuUserId -> AskAikuRow(aikuUserId = aikuUserId) }
    FoldGroup(section = VerbaSections.VERBS, key = VerbaFoldRules.STARRED, title = stringResource(R.string.verba_home_starred), group = starred, hub = hub, folds = folds, isFiltering = isFiltering)
    val shownCategories = VerbaChatCategoryRules.shown(categories, isFiltering = query.isNotBlank()) { directSplit.inCategory(it.id).isNotEmpty() || slackSplit.inCategory(it.id).isNotEmpty() }
    CategoryGroups(section = VerbaSections.VERBS, categories = shownCategories, conversations = directSplit, channels = slackSplit, hub = hub, folds = folds, isFiltering = isFiltering)
    if (directs.isEmpty() && directSlack.isEmpty()) {
        GroupLabel(text = stringResource(R.string.verba_direct_messages), modifier = Modifier.padding(horizontal = 16.dp))
        EmptyState(icon = R.drawable.ic_ui_chat, title = stringResource(R.string.verba_verbs_empty_title), body = stringResource(R.string.verba_verbs_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
    } else {
        FoldGroup(section = VerbaSections.VERBS, key = VerbaFoldRules.DIRECT, title = stringResource(R.string.verba_direct_messages), group = others, hub = hub, folds = folds, isFiltering = isFiltering)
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
private fun AskAikuRow(aikuUserId: Long) {
    val opener = rememberDirectOpener()
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .background(colors.surface)
            .clickable(role = Role.Button) { opener(aikuUserId, AIKU_NAME) }
            .padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        Box(contentAlignment = Alignment.Center, modifier = Modifier.size(40.dp).clip(RoundedCornerShape(10.dp)).background(colors.soft)) {
            Icon(painter = painterResource(R.drawable.ic_verba_at), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(20.dp))
        }
        Text(text = stringResource(R.string.verba_ask_aiku), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
    }
}

private const val AIKU_NAME = "Aiku"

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
                VerbaAvatar(name = name, url = person.avatar?.url, size = 48.dp, presence = person.presence(now))
                Text(text = name.substringBefore(' '), fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, color = LocalAikuColors.current.textSecondary)
            }
        }
    }
}

enum class DeskFilter(val label: Int) {
    All(R.string.verba_desks_filter_all),
    Public(R.string.verba_desks_filter_public),
    Private(R.string.verba_desks_filter_private),
    ;

    fun shows(isPrivate: Boolean): Boolean = this == All || (this == Private) == isPrivate
}

@Composable
private fun DesksSection(hub: VerbaHubState) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    var query by rememberSaveable { mutableStateOf("") }
    val chosen = DeskFilter.entries[filter]
    val channels = hub.deskChannels
        .filter { it.displayName().contains(query.trim(), ignoreCase = true) && chosen.shows(isPrivate = it.isPrivate) }
        .sortedWith(compareByDescending<VerbaSlackChannel> { it.starKey in hub.starred }.thenByDescending { it.mentions }.thenByDescending { if (hub.isQuiet(it)) 0 else it.unread }.thenBy { it.name.orEmpty() })
    val (teams, conversations) = hub.deskConversations
        .filter { it.team != null || chosen.shows(isPrivate = !it.isOpen) }
        .filterByQuery(query, hub)
        .sortedForList(hub)
        .partition { it.team != null }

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
    val categories = hub.categoriesIn(VerbaSections.DESKS)
    val conversationSplit = VerbaChatCategoryRules.split(conversations, categories) { VerbaCategoryKeys.of(it, hub.starred) }
    val channelSplit = VerbaChatCategoryRules.split(channels, categories) { VerbaCategoryKeys.of(it, hub.starred) }
    val isSearching = query.isNotBlank()
    val shownCategories = VerbaChatCategoryRules.shown(categories, isFiltering = isSearching || chosen != DeskFilter.All) { conversationSplit.inCategory(it.id).isNotEmpty() || channelSplit.inCategory(it.id).isNotEmpty() }
    if (teams.isEmpty() && channels.isEmpty() && conversations.isEmpty() && shownCategories.isEmpty()) {
        EmptyState(icon = R.drawable.ic_verba_hashtag, title = stringResource(R.string.verba_desks_empty_title), body = stringResource(R.string.verba_desks_empty_body), modifier = Modifier.padding(horizontal = 16.dp))
        return
    }
    val folds = rememberVerbaFolds(VerbaSections.DESKS)
    val groups = VerbaDeskGroups.of(teams = teams, uncategorised = VerbaChatGroup(conversationSplit.rest, channelSplit.rest), starred = hub.starred)
    val group: @Composable (String, String, VerbaChatGroup) -> Unit = { key, title, chats ->
        FoldGroup(section = VerbaSections.DESKS, key = key, title = title, group = chats, hub = hub, folds = folds, isFiltering = isSearching)
    }
    group(VerbaFoldRules.STARRED, stringResource(R.string.verba_home_starred), groups.starred)
    group(VerbaFoldRules.TEAMS, stringResource(R.string.verba_teams), groups.teams)
    CategoryGroups(section = VerbaSections.DESKS, categories = shownCategories, conversations = conversationSplit, channels = channelSplit, hub = hub, folds = folds, isFiltering = isSearching)
    group(VerbaFoldRules.JOINED, stringResource(R.string.verba_desks_joined), groups.joined)
    group(VerbaFoldRules.PUBLIC, stringResource(R.string.verba_desks_public), groups.public)
    group(VerbaFoldRules.ARCHIVED, stringResource(R.string.verba_desks_archived, groups.archived.channels.size), groups.archived)
}

@Composable
private fun ConversationList(conversations: List<VerbaConversation>, hub: VerbaHubState, section: String? = null) {
    val navigator = LocalAppNavigator.current
    val myId = hub.settings?.userId ?: LocalStaff.current.userId
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    val starToggle = rememberStarToggle()
    var optionsFor by remember { mutableStateOf<Pair<VerbaConversation, String>?>(null) }
    var categoryChoice by remember { mutableStateOf<VerbaCategoryChoice?>(null) }
    val controls = rememberConversationControls()
    val draftPlaces by LocalVerbaDrafts.current.places.collectAsStateWithLifecycle()

    Column(modifier = Modifier.fillMaxWidth().background(LocalAikuColors.current.surface)) {
        conversations.forEachIndexed { index, conversation ->
            if (index > 0) {
                RowDivider()
            }
            val title = conversationTitle(conversation, myId, hub)
            VerbaChatRow(
                title = title,
                marks = hub.nameMarksOf(VerbaListing.partnerOf(conversation, myId)),
                preview = conversationPreview(conversation, myId, hub),
                time = VerbaTime.listLabel(hub.lastActivityOf(conversation), today, yesterday),
                unread = hub.badgeOf(conversation),
                isUnread = hub.isUnread(conversation) && !conversation.isMuted,
                isStarred = conversation.starKey in hub.starred,
                hasMention = hub.hasMention(conversation),
                tag = if (conversation.isOps) stringResource(contextLabelOf(conversation.contextType)) else null,
                onClick = { navigator.open(VerbaChatRoute(ulid = conversation.ulid, title = title)) },
                onToggleStar = { starToggle(conversation.starKey) },
                leading = { VerbaConversationAvatar(conversation = conversation, myId = myId, hub = hub) },
                isMuted = conversation.isMuted,
                hasDraft = VerbaPlaces.hasDraft(draftPlaces, VerbaPlaces.conversation(conversation.ulid)),
                onLongPress = { optionsFor = conversation to title },
            )
        }
    }
    optionsFor?.let { (conversation, title) ->
        VerbaConversationRowSheet(
            conversation = conversation,
            title = title,
            controls = controls,
            onDismiss = { optionsFor = null },
            isUnread = hub.isUnread(conversation),
            onMoveToCategory = section?.takeIf { VerbaCategoryKeys.canCategorise(conversation) }?.let { categorySection -> { categoryChoice = VerbaCategoryChoice(categorySection, conversation.starKey) } },
        )
    }
    categoryChoice?.let { choice -> VerbaMoveToCategorySheet(choice = choice, onDismiss = { categoryChoice = null }) }
}

@Composable
private fun SlackChannelList(channels: List<VerbaSlackChannel>, hub: VerbaHubState, section: String? = null) {
    val navigator = LocalAppNavigator.current
    val directOpener = rememberDirectOpener()
    val now = hub.rememberNow().toEpochSecond()
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    val starToggle = rememberStarToggle()
    val slackTag = stringResource(R.string.verba_desks_slack_tag)
    val privateTag = stringResource(R.string.verba_desks_private_tag)
    var optionsFor by remember { mutableStateOf<Pair<VerbaSlackChannel, String>?>(null) }
    var categoryChoice by remember { mutableStateOf<VerbaCategoryChoice?>(null) }
    val controls = rememberConversationControls()
    val draftPlaces by LocalVerbaDrafts.current.places.collectAsStateWithLifecycle()

    Column(modifier = Modifier.fillMaxWidth().background(LocalAikuColors.current.surface)) {
        channels.forEachIndexed { index, channel ->
            if (index > 0) {
                RowDivider()
            }
            val title = if (channel.isNotes) stringResource(R.string.verba_personal_notes) else hub.nameOf(channel)
            val otherId = channel.otherUserId
            VerbaChatRow(
                title = title,
                marks = hub.nameMarksOf(otherId.takeUnless { channel.isNotes }),
                preview = channel.lastMessage.orEmpty(),
                time = VerbaTime.listLabel(channel.lastMessageAt, today, yesterday),
                unread = hub.deskBadgeOf(channel),
                isUnread = channel.isUnread && !hub.isDeskMuted(channel) && !hub.isQuiet(channel) && !hub.hasFaintNew(channel),
                hasFaintNew = hub.hasFaintNew(channel),
                isStarred = channel.starKey in hub.starred,
                hasMention = channel.mentions > 0 && !hub.isDeskMuted(channel),
                tag = when {
                    channel.isNotes -> null
                    channel.isPrivate && channel.directType == null -> privateTag
                    else -> slackTag
                },
                onClick = { if (otherId != null) directOpener(otherId, title) else navigator.open(VerbaSlackChatRoute(channelId = channel.id, title = title)) },
                onToggleStar = if (channel.directType == null) ({ starToggle(channel.starKey) }) else null,
                leading = {
                    if (otherId != null) {
                        VerbaAvatar(name = title, url = hub.avatarOf(otherId), presence = hub.presenceOf(otherId, now))
                    } else {
                        VerbaChannelBadge(isPrivate = channel.isPrivate, isNotes = channel.isNotes)
                    }
                },
                isMuted = hub.isDeskMuted(channel),
                hasDraft = !channel.isNotes && VerbaPlaces.hasDraft(draftPlaces, VerbaPlaces.slack(channel.id)),
                onLongPress = { optionsFor = channel to title },
            )
        }
    }
    optionsFor?.let { (channel, title) ->
        VerbaSlackChannelRowSheet(
            channel = channel,
            title = title,
            controls = controls,
            isMuted = hub.isDeskMuted(channel),
            isQuiet = hub.isQuiet(channel),
            onDismiss = { optionsFor = null },
            onMoveToCategory = section?.takeIf { VerbaCategoryKeys.canCategorise(channel) }?.let { categorySection -> { categoryChoice = VerbaCategoryChoice(categorySection, channel.starKey) } },
        )
    }
    categoryChoice?.let { choice -> VerbaMoveToCategorySheet(choice = choice, onDismiss = { categoryChoice = null }) }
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
    sortedWith(compareByDescending<VerbaConversation> { it.starKey in hub.starred }.thenByDescending { VerbaTime.instantOf(hub.lastActivityOf(it)) ?: Instant.EPOCH })

private fun List<VerbaConversation>.filterByQuery(query: String, hub: VerbaHubState): List<VerbaConversation> =
    if (query.isBlank()) this else filter { VerbaListing.matches(it, query, hub) }

private const val MAX_ONLINE_SHOWN = 12
private const val MAX_PEOPLE_RESULTS = 20
