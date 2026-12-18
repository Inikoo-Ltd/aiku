package io.aiku.droid.ui.verba

import androidx.compose.ui.text.style.TextAlign
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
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
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaNewChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate

data class VerbaHomeUiState(
    val home: VerbaHome? = null,
    val isLoading: Boolean = false,
    val problem: GoodsOutProblem? = null,
)

class VerbaHomeViewModel(private val client: VerbaClient) : ViewModel() {

    private val mutableState = MutableStateFlow(VerbaHomeUiState())
    val state: StateFlow<VerbaHomeUiState> = mutableState.asStateFlow()

    fun load() {
        if (mutableState.value.isLoading) {
            return
        }
        viewModelScope.launch {
            mutableState.update { it.copy(isLoading = true) }
            when (val result = client.home()) {
                is GoodsOutResult.Loaded -> mutableState.update { it.copy(home = result.value, isLoading = false, problem = null) }
                else -> mutableState.update { it.copy(isLoading = false, problem = result.problem()) }
            }
        }
    }
}

@Composable
fun VerbaHomeContent() {
    val client = LocalVerbaClient.current
    val home: VerbaHomeViewModel = viewModel(key = "verba-home", factory = viewModelFactory { initializer { VerbaHomeViewModel(client) } })
    val state by home.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    var isCallPickerOpen by remember { mutableStateOf(false) }
    var isNewDeskOpen by remember { mutableStateOf(false) }

    LaunchedEffect(hub.starred) { home.load() }
    LaunchedEffect(hub.isLoading) {
        if (hub.isLoading) {
            home.load()
        }
    }

    VerbaQuickActions(
        onNewDesk = { isNewDeskOpen = true },
        onCall = { isCallPickerOpen = true },
        meetingUrl = hub.settings?.join?.webUrl?.let { "${it.trimEnd('/')}/calls" },
    )
    VerbaFindAnyone(hub = hub)
    val loaded = state.home
    when {
        loaded == null && state.problem != null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) {
            GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_home_failed), onRetry = home::load)
        }
        loaded == null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) { SkeletonListCard() }
        else -> {
            VerbaHighlights(home = loaded)
            VerbaCelebrations(home = loaded, hub = hub)
            VerbaMyTeam(hub = hub)
            VerbaStarredAndRecent(home = loaded, hub = hub)
        }
    }

    if (isCallPickerOpen) {
        VerbaPeoplePickerSheet(title = stringResource(R.string.verba_home_pick_call_title), hub = hub, onDismiss = { isCallPickerOpen = false })
    }
    if (isNewDeskOpen) {
        VerbaNewDeskSheet(onDismiss = { isNewDeskOpen = false })
    }
}

@Composable
private fun VerbaQuickActions(onNewDesk: () -> Unit, onCall: () -> Unit, meetingUrl: String?) {
    val navigator = LocalAppNavigator.current
    val opener = rememberWebOpener()
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().height(IntrinsicSize.Max).padding(horizontal = 16.dp),
    ) {
        VerbaQuickAction(icon = R.drawable.ic_verba_chat_plus, label = stringResource(R.string.verba_home_new_verb), onClick = { navigator.open(VerbaNewChatRoute) })
        VerbaQuickAction(icon = R.drawable.ic_verba_hash_line, label = stringResource(R.string.verba_home_new_desk), onClick = onNewDesk)
        VerbaQuickAction(icon = R.drawable.ic_ui_phone, label = stringResource(R.string.verba_home_call), onClick = onCall)
        if (meetingUrl != null) {
            VerbaQuickAction(icon = R.drawable.ic_verba_video_line, label = stringResource(R.string.verba_home_new_meeting), onClick = { opener(meetingUrl) })
        }
    }
}

@Composable
private fun RowScope.VerbaQuickAction(icon: Int, label: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(14.dp)
    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp, Alignment.Top),
        modifier = Modifier
            .weight(1f)
            .fillMaxHeight()
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(vertical = 12.dp, horizontal = 4.dp),
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(40.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(colors.soft),
        ) {
            Icon(painter = painterResource(icon), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(22.dp))
        }
        Text(
            text = label,
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.text,
            textAlign = TextAlign.Center,
            lineHeight = 15.sp,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

@Composable
private fun VerbaFindAnyone(hub: VerbaHubState) {
    var query by rememberSaveable { mutableStateOf("") }
    SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_home_find_anyone), modifier = Modifier.padding(horizontal = 16.dp))
    if (query.isNotBlank()) {
        VerbaPeopleList(people = hub.coworkers.filter { hub.nameOf(it.id, it.name).contains(query, ignoreCase = true) }.take(MAX_FOUND), hub = hub)
    }
}

@Composable
fun VerbaPeopleList(people: List<VerbaCoworker>, hub: VerbaHubState, onPicked: () -> Unit = {}) {
    val opener = rememberDirectOpener()
    val now = remember { Instant.now().epochSecond }
    val colors = LocalAikuColors.current
    Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
        people.forEachIndexed { index, person ->
            if (index > 0) {
                RowDivider()
            }
            val name = hub.nameOf(person.id, person.name)
            VerbaChatRow(
                title = name,
                preview = person.status?.let { listOfNotNull(it.emoji, it.text).joinToString(" ") }.orEmpty(),
                time = stringResource(R.string.verba_home_message),
                unread = 0,
                isStarred = false,
                onClick = {
                    onPicked()
                    opener(person.id, name)
                },
                onToggleStar = null,
                leading = { VerbaAvatar(name = name, url = person.avatar?.url, isOnline = person.isOnline(now)) },
            )
        }
    }
}

@Composable
private fun VerbaHighlights(home: VerbaHome) {
    val colors = LocalAikuColors.current
    var category by rememberSaveable { mutableIntStateOf(0) }
    val categories = listOf<String?>(null) + home.categories
    val chosen = categories.getOrNull(category)
    val stories = home.highlights.filter { chosen == null || it.category == chosen }

    Column(modifier = Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        GroupLabel(text = stringResource(R.string.verba_home_highlights))
        Text(text = stringResource(R.string.verba_home_highlights_body), fontSize = 13.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 4.dp))
    }
    if (categories.size > 2) {
        FilterChips(
            options = categories.map { FilterOption(stringResource(categoryLabelOf(it))) },
            selectedIndex = category.coerceAtMost(categories.lastIndex),
            onSelect = { category = it },
            modifier = Modifier.padding(horizontal = 16.dp),
        )
    }
    if (stories.isEmpty()) {
        Text(text = stringResource(R.string.verba_home_no_highlights), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 16.dp))
        return
    }
    Column(verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.padding(horizontal = 16.dp)) {
        stories.forEach { story -> VerbaStoryCard(story = story) }
    }
}

@Composable
private fun VerbaStoryCard(story: VerbaStory, footer: (@Composable () -> Unit)? = null) {
    val colors = LocalAikuColors.current
    val opener = rememberVerbaLinkOpener()
    val shape = RoundedCornerShape(12.dp)
    val image = rememberRemoteImage(story.imageUrl)
    val day = VerbaTime.listLabel(story.happenedAt, LocalDate.now(), stringResource(R.string.verba_yesterday))
    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, enabled = story.url != null) { opener(story.url, story.where.orEmpty()) }
            .padding(14.dp),
    ) {
        Text(
            text = stringResource(R.string.verba_home_story_meta, stringResource(categoryLabelOf(story.category)), listOfNotNull(story.where, day.ifBlank { null }).joinToString(" · ")),
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.textSecondary,
        )
        story.headline?.let { Text(text = it, fontSize = 16.sp, fontWeight = FontWeight.Bold, color = colors.text) }
        story.blurb?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 14.sp, color = colors.textSecondary, maxLines = 3, overflow = TextOverflow.Ellipsis) }
        if (image != null) {
            Image(bitmap = image, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxWidth().heightIn(max = 180.dp).clip(RoundedCornerShape(8.dp)))
        }
        story.author?.let { author ->
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                VerbaAvatar(name = author, url = story.avatar?.url, size = 24.dp)
                Text(text = author, fontSize = 13.sp, color = colors.textSecondary)
            }
        }
        footer?.invoke()
    }
}

@Composable
private fun VerbaCelebrations(home: VerbaHome, hub: VerbaHubState) {
    if (home.celebrations.isEmpty()) {
        return
    }
    val opener = rememberDirectOpener()
    GroupLabel(text = stringResource(R.string.verba_home_celebrations), modifier = Modifier.padding(horizontal = 16.dp))
    Column(verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.padding(horizontal = 16.dp)) {
        home.celebrations.forEach { story ->
            val personId = celebratedPerson(story, hub.coworkers.map { it.id to hub.nameOf(it.id, it.name) })
            VerbaStoryCard(
                story = story,
                footer = personId?.let { id ->
                    {
                        AikuButton(
                            text = stringResource(R.string.verba_home_send_wishes),
                            onClick = { opener(id, hub.coworker(id)?.let { hub.nameOf(it.id, it.name) }.orEmpty()) },
                            style = io.aiku.droid.ui.components.ButtonStyle.Soft,
                            height = 40.dp,
                        )
                    }
                },
            )
        }
    }
}

@Composable
private fun VerbaMyTeam(hub: VerbaHubState) {
    val team = hub.myTeam
    if (team.isEmpty()) {
        return
    }
    val opener = rememberDirectOpener()
    val colors = LocalAikuColors.current
    val now = remember { Instant.now().epochSecond }
    GroupLabel(text = stringResource(R.string.verba_home_my_team), modifier = Modifier.padding(horizontal = 16.dp))
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
    ) {
        team.forEach { person ->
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
                Text(text = name.substringBefore(' '), fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, color = colors.textSecondary)
            }
        }
    }
}

@Composable
private fun VerbaStarredAndRecent(home: VerbaHome, hub: VerbaHubState) {
    val people = home.starredAndRecent
    if (people.isEmpty()) {
        return
    }
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val now = remember { Instant.now().epochSecond }
    GroupLabel(text = stringResource(R.string.verba_home_starred_recent), modifier = Modifier.padding(horizontal = 16.dp))
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp),
    ) {
        people.forEach { person ->
            val name = hub.nameOf(person.userId, person.name)
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier
                    .width(64.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(role = Role.Button, onClickLabel = name) { navigator.open(VerbaChatRoute(ulid = person.conversationUlid, title = name)) }
                    .padding(vertical = 4.dp),
            ) {
                Box {
                    VerbaAvatar(name = name, url = person.avatar?.url, size = 48.dp, isOnline = hub.coworker(person.userId)?.isOnline(now) == true)
                }
                Text(text = name.substringBefore(' '), fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis, color = colors.textSecondary)
            }
        }
    }
}

@Composable
fun VerbaPeoplePickerSheet(title: String, hub: VerbaHubState, onDismiss: () -> Unit) {
    var query by remember { mutableStateOf("") }
    AikuBottomSheet(title = title, onDismiss = onDismiss) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_new_verb_search))
        VerbaPeopleList(
            people = hub.coworkers.filter { query.isBlank() || hub.nameOf(it.id, it.name).contains(query, ignoreCase = true) }.take(MAX_PICKER),
            hub = hub,
            onPicked = onDismiss,
        )
    }
}

fun categoryLabelOf(category: String?): Int = when (category) {
    null -> R.string.verba_category_all
    "announcement" -> R.string.verba_category_announcement
    "ops" -> R.string.verba_category_ops
    "people" -> R.string.verba_category_people
    "product" -> R.string.verba_category_product
    "sales" -> R.string.verba_category_sales
    "celebration" -> R.string.verba_category_celebration
    else -> R.string.verba_category_other
}

private const val MAX_FOUND = 20
private const val MAX_PICKER = 60
