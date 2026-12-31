package io.aiku.droid.ui.verba

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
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
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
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
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.CountBadge
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaNewChatRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.LocalDate
import java.time.LocalTime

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

    LaunchedEffect(hub.starred) { home.load() }
    LaunchedEffect(hub.isLoading) {
        if (hub.isLoading) {
            home.load()
        }
    }

    VerbaGreeting()
    VerbaHomeButtons()
    VerbaHomeShortcuts(hub = hub)
    val loaded = state.home
    when {
        loaded == null && state.problem != null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) {
            GoodsOutLoadProblem(problem = state.problem!!, title = stringResource(R.string.verba_home_failed), onRetry = home::load)
        }
        loaded == null -> Column(modifier = Modifier.padding(horizontal = 16.dp)) { SkeletonListCard() }
        else -> {
            VerbaHighlights(home = loaded, hub = hub)
            VerbaCelebrations(home = loaded, hub = hub)
        }
    }
    VerbaPeople(home = loaded, hub = hub)
}

@Composable
private fun VerbaGreeting() {
    val staff = LocalStaff.current
    val firstName = staff.displayName.substringBefore(' ').ifBlank { staff.username }
    val greeting = when (LocalTime.now().hour) {
        in 0 until MORNING_ENDS_AT -> stringResource(R.string.home_greeting_morning, firstName)
        in MORNING_ENDS_AT until AFTERNOON_ENDS_AT -> stringResource(R.string.home_greeting_afternoon, firstName)
        else -> stringResource(R.string.home_greeting_evening, firstName)
    }
    Text(
        text = greeting,
        fontSize = 26.sp,
        lineHeight = 32.sp,
        fontWeight = FontWeight.Black,
        color = LocalAikuColors.current.text,
        modifier = Modifier.padding(horizontal = 16.dp).semantics { heading() },
    )
}

@Composable
private fun VerbaHomeButtons() {
    val navigator = LocalAppNavigator.current
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
    ) {
        VerbaHomeButton(icon = R.drawable.ic_verba_chat_plus, label = stringResource(R.string.verba_home_new_verb), onClick = { navigator.open(VerbaNewChatRoute) })
        VerbaHomeButton(icon = R.drawable.ic_verba_hashtag, label = stringResource(R.string.verba_home_browse_desks), onClick = { navigator.openTab(MainTab.VerbaDesks) })
    }
}

@Composable
private fun RowScope.VerbaHomeButton(icon: Int, label: String, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(8.dp)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally),
        modifier = Modifier
            .weight(1f)
            .heightIn(min = 44.dp)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 8.dp),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.text, modifier = Modifier.size(16.dp))
        Text(text = label, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun VerbaHomeShortcuts(hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().height(IntrinsicSize.Max).padding(horizontal = 16.dp),
    ) {
        VerbaShortcutCard(
            icon = R.drawable.ic_ui_bell,
            label = stringResource(R.string.verba_section_activity),
            hint = stringResource(R.string.verba_home_activity_hint),
            count = hub.unreadActivity,
            onClick = { navigator.open(VerbaRoute(VerbaSections.ACTIVITY)) },
        )
        if (hub.settings?.isCallsEnabled == true) {
            VerbaShortcutCard(
                icon = R.drawable.ic_ui_phone,
                label = stringResource(R.string.verba_section_calls),
                hint = if (hub.missedCalls > 0) stringResource(R.string.verba_home_calls_missed, hub.missedCalls) else stringResource(R.string.verba_home_calls_hint),
                count = hub.unreadCalls,
                onClick = { navigator.open(VerbaRoute(VerbaSections.CALLS)) },
            )
        } else {
            VerbaNotesCard()
        }
    }
    if (hub.settings?.isCallsEnabled == true) {
        Row(modifier = Modifier.fillMaxWidth().height(IntrinsicSize.Max).padding(horizontal = 16.dp)) { VerbaNotesCard() }
    }
}

@Composable
private fun RowScope.VerbaNotesCard() {
    val navigator = LocalAppNavigator.current
    VerbaShortcutCard(
        icon = R.drawable.ic_verba_notes,
        label = stringResource(R.string.notes_title),
        hint = stringResource(R.string.notes_home_hint),
        count = 0,
        onClick = { navigator.open(VerbaNotesRoute) },
    )
}

@Composable
private fun RowScope.VerbaShortcutCard(icon: Int, label: String, hint: String, count: Int, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(8.dp)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        modifier = Modifier
            .weight(1f)
            .fillMaxHeight()
            .heightIn(min = 52.dp)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 8.dp),
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier.size(30.dp).clip(RoundedCornerShape(8.dp)).background(colors.soft),
        ) {
            Icon(painter = painterResource(icon), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(18.dp))
        }
        Column(modifier = Modifier.weight(1f)) {
            Text(text = label, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(text = hint, fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (count > 0) {
            CountBadge(count = count)
        }
    }
}

@Composable
private fun VerbaHomeTitle(text: String, modifier: Modifier = Modifier, icon: Int? = null) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = modifier.semantics { heading() },
    ) {
        if (icon != null) {
            Icon(painter = painterResource(icon), contentDescription = null, tint = colors.text, modifier = Modifier.size(17.dp))
        }
        Text(text = text, fontSize = 16.sp, fontWeight = FontWeight.Black, color = colors.text)
    }
}

@Composable
private fun VerbaHomeCard(content: @Composable ColumnScope.() -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .padding(horizontal = 16.dp)
            .fillMaxWidth()
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .padding(14.dp),
        content = content,
    )
}

@Composable
fun VerbaPeopleList(people: List<VerbaCoworker>, hub: VerbaHubState, onPicked: () -> Unit = {}) {
    val opener = rememberDirectOpener()
    val now = hub.rememberNow()
    val colors = LocalAikuColors.current
    Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
        people.forEachIndexed { index, person ->
            if (index > 0) {
                RowDivider()
            }
            val name = hub.nameOf(person.id, person.name)
            val marks = hub.nameMarksOf(person.id)
            VerbaChatRow(
                title = name,
                marks = marks,
                preview = nameMarksLine(marks, now),
                time = stringResource(R.string.verba_home_message),
                unread = 0,
                isStarred = false,
                onClick = {
                    onPicked()
                    opener(person.id, name)
                },
                onToggleStar = null,
                leading = { VerbaAvatar(name = name, url = person.avatar?.url, presence = person.presence(now.toEpochSecond())) },
            )
        }
    }
}

@Composable
private fun VerbaHighlights(home: VerbaHome, hub: VerbaHubState) {
    val colors = LocalAikuColors.current
    var category by rememberSaveable { mutableIntStateOf(0) }
    val categories = listOf<String?>(null) + home.categories
    val chosen = categories.getOrNull(category)
    val stories = home.highlights.filter { chosen == null || it.category == chosen }

    VerbaHomeTitle(text = stringResource(R.string.verba_home_highlights), modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 4.dp))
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
        stories.take(MAX_STORY_CARDS).forEach { story -> VerbaStoryCard(story = story, author = story.author?.let { hub.nameOf(null, it) }) }
    }
    val rest = stories.drop(MAX_STORY_CARDS)
    if (rest.isNotEmpty()) {
        Column(modifier = Modifier.padding(horizontal = 8.dp)) {
            rest.forEach { story -> VerbaStoryLine(story = story, author = story.author?.let { hub.nameOf(null, it) }) }
        }
    }
}

@Composable
private fun VerbaStoryCard(story: VerbaStory, author: String?) {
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
        if (image != null) {
            Image(bitmap = image, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxWidth().height(120.dp).clip(RoundedCornerShape(8.dp)))
        }
        Text(
            text = stringResource(R.string.verba_home_story_meta, stringResource(categoryLabelOf(story.category)), day.ifBlank { stringResource(R.string.verba_today) }),
            fontSize = 12.sp,
            color = colors.textSecondary,
        )
        story.headline?.let { Text(text = it, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text) }
        story.blurb?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 13.sp, color = colors.textSecondary, maxLines = 3, overflow = TextOverflow.Ellipsis) }
        val byline = listOfNotNull(author, story.where).joinToString(" · ")
        if (byline.isNotBlank()) {
            Text(text = byline, fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

@Composable
private fun VerbaStoryLine(story: VerbaStory, author: String?) {
    val colors = LocalAikuColors.current
    val opener = rememberVerbaLinkOpener()
    val day = VerbaTime.listLabel(story.happenedAt, LocalDate.now(), stringResource(R.string.verba_yesterday))
    val text = buildAnnotatedString {
        story.headline?.let { withStyle(SpanStyle(fontWeight = FontWeight.Bold, color = colors.text)) { append(it) } }
        story.blurb?.takeIf { it.isNotBlank() }?.let { blurb ->
            if (length > 0) {
                append(' ')
            }
            withStyle(SpanStyle(color = colors.textSecondary)) { append(blurb) }
        }
    }
    Row(
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .clickable(role = Role.Button, enabled = story.url != null) { opener(story.url, story.where.orEmpty()) }
            .padding(8.dp),
    ) {
        VerbaAvatar(name = author ?: story.where.orEmpty(), url = story.avatar?.url, size = 32.dp)
        Text(text = text, fontSize = 14.sp, maxLines = 3, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
        if (day.isNotBlank()) {
            Text(text = day, fontSize = 12.sp, color = colors.textSecondary)
        }
    }
}

@Composable
private fun VerbaCelebrations(home: VerbaHome, hub: VerbaHubState) {
    if (home.celebrations.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    val opener = rememberDirectOpener()
    VerbaHomeCard {
        VerbaHomeTitle(text = stringResource(R.string.verba_home_celebrations))
        home.celebrations.forEach { story ->
            val personId = celebratedPerson(story, hub.coworkers.map { it.id to it.name })
            Text(
                text = buildAnnotatedString {
                    story.headline?.let { withStyle(SpanStyle(fontWeight = FontWeight.Bold, color = colors.text)) { append(it) } }
                    story.blurb?.takeIf { it.isNotBlank() }?.let { blurb ->
                        if (length > 0) {
                            append(' ')
                        }
                        withStyle(SpanStyle(color = colors.textSecondary)) { append(blurb) }
                    }
                },
                fontSize = 14.sp,
            )
            if (personId != null) {
                Text(
                    text = stringResource(R.string.verba_home_send_wishes),
                    fontSize = 14.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                    modifier = Modifier
                        .clip(RoundedCornerShape(6.dp))
                        .clickable(role = Role.Button) { opener(personId, hub.coworker(personId)?.let { hub.nameOf(it.id, it.name) }.orEmpty()) }
                        .heightIn(min = 44.dp)
                        .padding(vertical = 12.dp),
                )
            }
        }
    }
}

@Composable
private fun VerbaPeople(home: VerbaHome?, hub: VerbaHubState) {
    val colors = LocalAikuColors.current
    var query by rememberSaveable { mutableStateOf("") }
    val starred = home?.starred.orEmpty()
    val starredIds = starred.map { it.userId }.toSet()
    val recent = home?.people.orEmpty().filterNot { it.userId in starredIds }.take(MAX_RECENT)

    VerbaHomeCard {
        VerbaHomeTitle(text = stringResource(R.string.verba_home_people), icon = R.drawable.ic_ui_person)
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_home_find_anyone))
        if (query.isNotBlank()) {
            VerbaPeopleList(people = hub.coworkers.filter { hub.isCalled(it.id, it.name, query) }.take(MAX_FOUND), hub = hub)
            return@VerbaHomeCard
        }
        VerbaTeamRow(hub = hub)
        if (starred.isNotEmpty()) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.padding(top = 4.dp)) {
                Icon(painter = painterResource(R.drawable.ic_verba_star_filled), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(12.dp))
                Text(text = stringResource(R.string.verba_home_starred), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary)
            }
            starred.forEach { person -> VerbaPersonLine(person = person, hub = hub) }
        }
        if (recent.isNotEmpty()) {
            Text(text = stringResource(R.string.verba_home_recent), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary, modifier = Modifier.padding(top = 4.dp))
            recent.forEach { person -> VerbaPersonLine(person = person, hub = hub) }
        }
    }
}

@Composable
private fun VerbaPersonLine(person: VerbaHomePerson, hub: VerbaHubState) {
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val now = hub.rememberNow().toEpochSecond()
    val name = hub.nameOf(person.userId, person.name)
    val presence = hub.presenceOf(person.userId, now)
    val draftPlaces by LocalVerbaDrafts.current.places.collectAsStateWithLifecycle()
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .fillMaxWidth()
            .heightIn(min = 44.dp)
            .clip(RoundedCornerShape(6.dp))
            .clickable(role = Role.Button, onClickLabel = name) { navigator.open(VerbaChatRoute(ulid = person.conversationUlid, title = name)) }
            .padding(horizontal = 6.dp),
    ) {
        VerbaAvatar(name = name, url = person.avatar?.url ?: hub.avatarOf(person.userId), size = 26.dp)
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.weight(1f)) {
            Text(text = name, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
            VerbaStatusMarks(marks = hub.nameMarksOf(person.userId))
        }
        if (VerbaPlaces.hasDraft(draftPlaces, VerbaPlaces.conversation(person.conversationUlid))) {
            VerbaDraftPencil()
        }
        Box(modifier = Modifier.size(8.dp).clip(CircleShape).background(presenceColour(presence)))
    }
}

@Composable
private fun VerbaTeamRow(hub: VerbaHubState) {
    val team = hub.myTeam
    if (team.isEmpty()) {
        return
    }
    val opener = rememberDirectOpener()
    val colors = LocalAikuColors.current
    val now = hub.rememberNow().toEpochSecond()
    Text(text = stringResource(R.string.verba_home_my_team), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary, modifier = Modifier.padding(top = 4.dp))
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
    ) {
        team.forEach { person ->
            val name = hub.nameOf(person.id, person.name)
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier
                    .width(60.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .clickable(role = Role.Button, onClickLabel = name) { opener(person.id, name) }
                    .padding(vertical = 4.dp),
            ) {
                VerbaAvatar(name = name, url = person.avatar?.url, size = 40.dp, presence = person.presence(now))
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
            people = hub.coworkers.filter { hub.isCalled(it.id, it.name, query) }.take(MAX_PICKER),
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
private const val MAX_RECENT = 8
private const val MAX_STORY_CARDS = 3
private const val MORNING_ENDS_AT = 12
private const val AFTERNOON_ENDS_AT = 18
