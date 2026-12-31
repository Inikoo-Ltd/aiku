package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSlackBookmark
import io.aiku.droid.data.api.VerbaSlackMember
import io.aiku.droid.data.api.deskCreatorId
import io.aiku.droid.data.api.slackMembers
import io.aiku.droid.data.api.slackMessages
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaProfileRoute
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaDeskDetailsScreen(title: String, conversationUlid: String?, slackChannelId: Long?) {
    val client = LocalVerbaClient.current
    val navigator = LocalAppNavigator.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val starToggle = rememberStarToggle()
    val colors = LocalAikuColors.current
    var header by remember { mutableStateOf<VerbaSlackChannelHeader?>(null) }
    var stats by remember { mutableStateOf<VerbaChatStats?>(null) }
    var shared by remember { mutableStateOf<VerbaSharedPage?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    var attempt by remember { mutableIntStateOf(0) }
    var isWallpaperOpen by remember { mutableStateOf(false) }
    var showAllMembers by remember { mutableStateOf(false) }
    var memberQuery by remember { mutableStateOf("") }
    var slackMembers by remember { mutableStateOf<List<VerbaSlackMember>?>(null) }
    var bookmarks by remember { mutableStateOf<List<VerbaSlackBookmark>?>(null) }
    var bookmarkSheet by remember { mutableStateOf<VerbaBookmarkEdit?>(null) }
    var isAddingPeople by remember { mutableStateOf(false) }
    var isLeaving by remember { mutableStateOf(false) }
    var isPinnedOpen by remember { mutableStateOf(false) }
    var isConnectingSlack by remember { mutableStateOf(false) }
    var fetchedCreatorId by remember { mutableStateOf<Long?>(null) }
    var removing by remember { mutableStateOf<VerbaParticipant?>(null) }
    val controls = rememberConversationControls()
    val deskManager = rememberDeskManager(controls)
    val openLink = rememberWebOpener()
    val conversation = conversationUlid?.let { ulid -> hub.conversations.firstOrNull { it.ulid == ulid } }
    val starKey = conversation?.starKey ?: slackChannelId?.let { "slack-$it" }
    val isStarred = starKey != null && starKey in hub.starred

    LaunchedEffect(conversationUlid, slackChannelId, attempt) {
        isLoading = true
        if (slackChannelId != null) {
            when (val result = client.slackMessages(slackChannelId)) {
                is GoodsOutResult.Loaded -> {
                    header = result.value.channel
                    bookmarks = result.value.channel?.bookmarks
                    problem = null
                }
                else -> problem = result.problem()
            }
            if (header?.isDirect == false) {
                (client.slackMembers(slackChannelId) as? GoodsOutResult.Loaded)?.let { slackMembers = it.value }
            }
        }
        (client.chatStats(conversationUlid, slackChannelId, VerbaStatsRange.Week) as? GoodsOutResult.Loaded)?.let { stats = it.value }
        (client.sharedInChat(conversationUlid, slackChannelId) as? GoodsOutResult.Loaded)?.let { shared = it.value }
        isLoading = false
    }

    val asksForCreator = conversation?.isNamedDesk == true && conversation.creatorId == null
    LaunchedEffect(conversationUlid, asksForCreator, attempt) {
        if (asksForCreator && conversationUlid != null) {
            (client.deskCreatorId(conversationUlid) as? GoodsOutResult.Loaded)?.let { fetchedCreatorId = it.value }
        }
    }
    val creatorId = conversation?.creatorId ?: fetchedCreatorId

    val name = header?.name ?: conversation?.name ?: title.removePrefix("#")
    val isPrivate = header?.isPrivate ?: (conversation?.isOpen == false)
    val isFromSlack = slackChannelId != null
    val members = conversation?.participants.orEmpty()
    val memberCount = if (isFromSlack) header?.memberCount ?: 0 else members.size

    AppScreen(
        header = {
            AppHeader(
                title = stringResource(R.string.verba_desk_title),
                actions = {
                    if (starKey != null) {
                        HeaderIconButton(
                            icon = if (isStarred) R.drawable.ic_verba_star_filled else R.drawable.ic_verba_star,
                            description = stringResource(if (isStarred) R.string.verba_unstar else R.string.verba_star),
                            onClick = { starToggle(starKey) },
                        )
                    }
                    HeaderIconButton(
                        icon = R.drawable.ic_ui_search,
                        description = stringResource(R.string.verba_search_in_chat),
                        onClick = {
                            when {
                                conversationUlid != null -> navigator.open(VerbaSearchRoute(conversationUlid = conversationUlid, title = title))
                                slackChannelId != null -> navigator.open(VerbaSearchRoute(slackChannelId = slackChannelId, title = title))
                            }
                        },
                    )
                    HeaderIconButton(icon = R.drawable.ic_verba_wallpaper, description = stringResource(R.string.verba_menu_wallpaper), onClick = { isWallpaperOpen = true })
                },
            )
        },
        activeTab = MainTab.Verba,
        spacing = 14.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && (header != null || conversation != null), onRefresh = { attempt += 1 }),
    ) {
        when {
            isFromSlack && header == null && problem != null -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_desk_failed), onRetry = { attempt += 1 })
            isFromSlack && header == null -> SkeletonListCard()
            else -> {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp), horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.fillMaxWidth()) {
                    VerbaDeskDetailsPhoto(
                        conversation = conversation,
                        isPrivate = isPrivate,
                        isBusy = deskManager.isBusy,
                        onPick = { uri -> conversation?.let { deskManager.setPhoto(it, uri) } },
                    )
                    Text(text = if (isPrivate) name else "#$name", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = colors.text)
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        VerbaTag(text = stringResource(if (isPrivate) R.string.verba_desks_private_tag else R.string.verba_desk_public))
                        if (isFromSlack) {
                            VerbaTag(text = stringResource(R.string.verba_desks_slack_tag))
                        }
                    }
                    if (conversation != null) {
                        VerbaDeskCreatorLine(conversation = conversation, creatorId = creatorId, hub = hub, isBusy = deskManager.isBusy, onRemovePhoto = { deskManager.removePhoto(conversation) })
                    }
                }
                val topic = header?.topic
                val purpose = header?.purpose ?: conversation?.purpose
                if (!topic.isNullOrBlank() || !purpose.isNullOrBlank()) {
                    DeskCard {
                        topic?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text) }
                        purpose?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 14.sp, color = colors.textSecondary) }
                    }
                }
                if (isFromSlack) {
                    Text(text = stringResource(R.string.verba_desk_from_slack_note), fontSize = 13.sp, color = colors.textSecondary)
                }
                VerbaDetailsEntry(
                    icon = R.drawable.ic_fa_chart_network,
                    title = stringResource(R.string.verba_stats_title),
                    summary = stats?.let { week ->
                        stringResource(R.string.verba_desk_this_week, pluralStringResource(R.plurals.verba_desk_week_messages, week.messages, week.messages), pluralStringResource(R.plurals.verba_desk_week_people, week.people, week.people))
                    },
                    onClick = { navigator.open(VerbaStatsRoute(title = title, conversationUlid = conversationUlid, slackChannelId = slackChannelId)) },
                )
                if (conversation?.team != null) {
                    VerbaDetailsEntry(
                        icon = R.drawable.ic_verba_group_line,
                        title = stringResource(R.string.verba_team_votes_title),
                        summary = null,
                        onClick = { navigator.open(VerbaTeamVotesRoute(conversationUlid = conversation.ulid, title = title)) },
                    )
                }
                if (conversation?.isNamedDesk == true) {
                    VerbaDetailsEntry(
                        icon = R.drawable.ic_fa_history,
                        title = stringResource(R.string.verba_desk_history),
                        summary = null,
                        onClick = { navigator.open(VerbaDeskHistoryRoute(conversationUlid = conversation.ulid, title = title)) },
                    )
                }
                val shownHeader = header
                if (shownHeader != null && VerbaDeskMutes.canMute(shownHeader)) {
                    val isDeskMuted = hub.isDeskMuted(shownHeader.id)
                    VerbaDetailsEntry(
                        icon = if (isDeskMuted) R.drawable.ic_ui_bell else R.drawable.ic_verba_bell_off,
                        title = stringResource(if (isDeskMuted) R.string.verba_unmute else R.string.verba_mute),
                        summary = if (isDeskMuted) stringResource(R.string.verba_desk_muted_note) else null,
                        onClick = { controls.toggleDeskMute(shownHeader.id, isDeskMuted) },
                    )
                }
                if (shownHeader != null && !shownHeader.isDirect) {
                    VerbaDetailsEntry(
                        icon = R.drawable.ic_verba_pin,
                        title = stringResource(R.string.verba_pinned_title, shownHeader.pinnedCount),
                        summary = null,
                        onClick = { isPinnedOpen = true },
                    )
                }
                if (conversation != null && conversation.canAttachSlack && !conversation.isSlackAttached) {
                    VerbaDetailsEntry(icon = R.drawable.ic_verba_link, title = stringResource(R.string.verba_connect_slack), summary = null, onClick = { isConnectingSlack = true })
                }
                if (isFromSlack && header?.isDirect == false) {
                    VerbaBookmarkList(
                        bookmarks = bookmarks.orEmpty(),
                        canChange = header?.write?.allowed == true && header?.isArchived == false,
                        onOpen = { bookmark -> bookmark.url?.let(openLink) },
                        onEdit = { bookmark -> bookmarkSheet = VerbaBookmarkEdit(bookmark) },
                        onAdd = { bookmarkSheet = VerbaBookmarkEdit(null) },
                    )
                }
                if (shownHeader != null) {
                    VerbaDeskOptionsCard(
                        header = shownHeader,
                        isVerbaAdmin = hub.desks.isVerbaAdmin,
                        isAttachedToVerba = conversationUlid != null,
                        onChanged = {
                            attempt += 1
                            hubController.refresh()
                        },
                        onGone = {
                            hubController.refresh()
                            navigator.switchSection(VerbaRoute(VerbaSections.DESKS))
                        },
                    )
                }
                if (conversation != null && (VerbaGroupRules.isGroup(conversation) || VerbaGroupRules.canLeave(conversation))) {
                    VerbaGroupPeopleCard(
                        conversation = conversation,
                        onAddPeople = { isAddingPeople = true },
                        onOpenChange = { isOpen -> controls.setOpen(conversation, isOpen) },
                        onLeave = { isLeaving = true },
                        isBusy = deskManager.isBusy,
                        onMembersInviteChange = { isAllowed -> deskManager.setMembersCanInvite(conversation, isAllowed) },
                    )
                }
                GroupLabel(text = stringResource(R.string.verba_desk_members, slackMembers?.size ?: memberCount))
                val loadedSlackMembers = slackMembers
                if (isFromSlack && !loadedSlackMembers.isNullOrEmpty()) {
                    if (showAllMembers) {
                        SearchField(value = memberQuery, onValueChange = { memberQuery = it }, placeholder = stringResource(R.string.verba_desk_search_members))
                    }
                    VerbaSlackMemberList(
                        members = loadedSlackMembers.filter { hub.isCalled(it.userId, it.name, memberQuery) }.let { if (showAllMembers) it else it.take(MEMBERS_SHOWN) },
                        hub = hub,
                        onOpen = { userId -> navigator.open(VerbaProfileRoute(userId = userId, conversationUlid = null)) },
                    )
                    if (!showAllMembers && loadedSlackMembers.size > MEMBERS_SHOWN) {
                        Text(
                            text = stringResource(R.string.verba_desk_see_all, loadedSlackMembers.size),
                            fontWeight = FontWeight.SemiBold,
                            color = colors.link,
                            modifier = Modifier.clickable(role = Role.Button) { showAllMembers = true }.padding(vertical = 6.dp),
                        )
                    }
                } else if (isFromSlack || members.isEmpty()) {
                    DeskCard {
                        if (isFromSlack && memberCount > 0) {
                            Text(text = pluralStringResource(R.plurals.verba_desk_slack_member_count, memberCount, memberCount), fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
                        }
                        Text(text = stringResource(R.string.verba_desk_no_member_list), fontSize = 13.sp, color = colors.textSecondary)
                    }
                } else {
                    if (showAllMembers) {
                        SearchField(value = memberQuery, onValueChange = { memberQuery = it }, placeholder = stringResource(R.string.verba_desk_search_members))
                    }
                    val shown = members
                        .filter { hub.isCalled(it.id, it.name, memberQuery) }
                        .let { if (showAllMembers) it else it.take(MEMBERS_SHOWN) }
                    MemberList(
                        members = shown,
                        hub = hub,
                        creatorId = creatorId,
                        canRemove = { member -> conversation != null && VerbaDeskCreatorRules.canRemove(conversation, member.id, hub.myId) },
                        isBusy = deskManager.isBusy,
                        onRemove = { removing = it },
                        onOpen = { navigator.open(VerbaProfileRoute(userId = it.id, conversationUlid = null)) },
                    )
                    if (!showAllMembers && members.size > MEMBERS_SHOWN) {
                        Text(
                            text = stringResource(R.string.verba_desk_see_all, members.size),
                            fontWeight = FontWeight.SemiBold,
                            color = colors.link,
                            modifier = Modifier.clickable(role = Role.Button) { showAllMembers = true }.padding(vertical = 6.dp),
                        )
                    }
                }
                VerbaSharedSummary(page = shared, onOpen = { tab -> navigator.open(verbaMediaRoute(title = title, conversationUlid = conversationUlid, slackChannelId = slackChannelId, tab = tab)) })
            }
        }
    }

    if (isAddingPeople && conversation != null) {
        VerbaAddPeopleSheet(conversation = conversation, onDismiss = { isAddingPeople = false })
    }
    if (isLeaving && conversation != null) {
        ConfirmDialog(
            title = stringResource(R.string.verba_leave_title, title),
            body = stringResource(VerbaGroupRules.leaveNoteOf(conversation)),
            confirmLabel = stringResource(R.string.verba_desk_leave),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_fa_sign_out),
            onConfirm = {
                isLeaving = false
                controls.leave(conversation) { navigator.switchSection(VerbaRoute(VerbaGroupRules.sectionOf(conversation))) }
            },
            onDismiss = { isLeaving = false },
        )
    }
    val memberToRemove = removing
    if (memberToRemove != null && conversation != null) {
        VerbaRemoveMemberDialog(
            name = hub.nameOf(memberToRemove.id, memberToRemove.name),
            onConfirm = {
                removing = null
                deskManager.removeMember(conversation, memberToRemove.id)
            },
            onDismiss = { removing = null },
        )
    }
    if (isPinnedOpen && slackChannelId != null) {
        VerbaSlackPinnedSheet(
            channelId = slackChannelId,
            canWrite = header?.write?.allowed == true,
            onOpen = { message ->
                isPinnedOpen = false
                navigator.open(VerbaSlackChatRoute(channelId = slackChannelId, title = title, focusTs = message.ts))
            },
            onDismiss = { isPinnedOpen = false },
        )
    }
    if (isConnectingSlack && conversation != null) {
        VerbaAttachSlackSheet(conversation = conversation, title = title, onAttached = { hubController.refresh() }, onDismiss = { isConnectingSlack = false })
    }
    if (slackChannelId != null) {
        bookmarkSheet?.let { edit ->
            VerbaBookmarkSheet(channelId = slackChannelId, bookmark = edit.bookmark, onSaved = { bookmarks = it }, onDismiss = { bookmarkSheet = null })
        }
    }
    if (isWallpaperOpen) {
        val wallpaper = conversation?.wallpaper ?: header?.wallpaper
        val isSet = conversation?.isWallpaperSet ?: header?.isWallpaperSet ?: false
        VerbaChatWallpaperSheet(conversationUlid = conversationUlid, slackChannelId = slackChannelId, current = wallpaper, isSet = isSet, onDismiss = {
            isWallpaperOpen = false
            attempt += 1
        })
    }
}

private const val MEMBERS_SHOWN = 5

@Composable
private fun DeskCard(content: @Composable () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(4.dp),
        modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(14.dp),
    ) { content() }
}

@Composable
private fun MemberList(
    members: List<VerbaParticipant>,
    hub: VerbaHubState,
    creatorId: Long?,
    canRemove: (VerbaParticipant) -> Boolean,
    isBusy: Boolean,
    onRemove: (VerbaParticipant) -> Unit,
    onOpen: (VerbaParticipant) -> Unit,
) {
    val colors = LocalAikuColors.current
    val now = hub.rememberNow().toEpochSecond()
    val shape = RoundedCornerShape(12.dp)
    Column(modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape)) {
        members.forEachIndexed { index, member ->
            if (index > 0) {
                RowDivider()
            }
            val name = hub.nameOf(member.id, member.name)
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                modifier = Modifier.fillMaxWidth().clickable(role = Role.Button) { onOpen(member) }.heightIn(min = 56.dp).padding(horizontal = 14.dp, vertical = 8.dp),
            ) {
                VerbaAvatar(name = name, url = member.avatar?.url ?: hub.coworker(member.id)?.avatar?.url, size = 36.dp, presence = hub.presenceOf(member.id, now))
                Column(modifier = Modifier.weight(1f)) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text(text = name, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                        VerbaStatusMarks(marks = hub.nameMarksOf(member.id))
                    }
                    member.handle?.let { Text(text = "@$it", fontSize = 12.sp, color = colors.textSecondary, maxLines = 1) }
                }
                if (member.id == creatorId) {
                    VerbaTag(text = stringResource(R.string.verba_desk_creator))
                } else if (canRemove(member)) {
                    HeaderlessIcon(
                        icon = R.drawable.ic_verba_person_remove,
                        description = stringResource(R.string.verba_desk_remove_from, name),
                        onClick = {
                            if (!isBusy) {
                                onRemove(member)
                            }
                        },
                    )
                }
            }
        }
    }
}
