package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.ExperimentalLayoutApi
import kotlinx.coroutines.delay
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.FilterChips
import androidx.compose.ui.draw.rotate
import androidx.compose.foundation.layout.isImeVisible
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.goodsout.LoadingMore
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.time.format.TextStyle
import androidx.compose.ui.platform.LocalConfiguration

enum class VerbaMediaKind(val key: String, val label: Int, val itemKind: String?) {
    All("all", R.string.verba_activity_all, null),
    Media("media", R.string.verba_media_kind_media, VerbaSharedItem.KIND_MEDIA),
    Files("files", R.string.verba_media_kind_files, VerbaSharedItem.KIND_FILE),
    Links("links", R.string.verba_media_kind_links, VerbaSharedItem.KIND_LINK);

    companion object {
        fun of(tab: String): VerbaMediaKind = entries.firstOrNull { it.key == tab || it.itemKind == tab } ?: All
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaMediaScreen(title: String, conversationUlid: String?, slackChannelId: Long?, initialTab: String) {
    val client = LocalVerbaClient.current
    var kind by rememberSaveable { mutableStateOf(VerbaMediaKind.of(initialTab)) }
    var isOldestFirst by rememberSaveable { mutableStateOf(false) }
    var query by rememberSaveable { mutableStateOf("") }
    var items by remember { mutableStateOf<List<VerbaSharedItem>?>(null) }
    var cursor by remember { mutableStateOf<String?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(false) }
    var attempt by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()
    val words = query.trim()

    suspend fun loadPage(from: String?) {
        val asked = Triple(kind, isOldestFirst, query.trim())
        isLoading = true
        val result = client.sharedInChat(conversationUlid, slackChannelId, kind = asked.first.key, cursor = from, words = asked.third, isOldestFirst = asked.second)
        if (asked != Triple(kind, isOldestFirst, query.trim())) {
            return
        }
        when (result) {
            is GoodsOutResult.Loaded -> {
                items = if (from == null) result.value.items else (items.orEmpty() + result.value.items).distinctBy { it.key }
                cursor = result.value.cursor
                problem = null
            }
            else -> {
                problem = result.problem()
                if (from == null && asked.third.isNotEmpty()) {
                    items = null
                }
            }
        }
        isLoading = false
    }

    LaunchedEffect(conversationUlid, slackChannelId, kind, isOldestFirst, words, attempt) {
        if (items != null) {
            delay(TYPING_PAUSE_MILLIS)
        }
        loadPage(null)
    }

    val all = items.orEmpty()

    AppScreen(
        header = { AppHeader(title = title, kicker = stringResource(R.string.verba_media_title)) },
        modifier = Modifier.imePadding(),
        activeTab = MainTab.Verba,
        showBar = !WindowInsets.isImeVisible,
        spacing = 12.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && items != null, onRefresh = { attempt += 1 }),
    ) {
        SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_media_search))
        FilterChips(
            options = VerbaMediaKind.entries.map { FilterOption(stringResource(it.label)) },
            selectedIndex = kind.ordinal,
            onSelect = {
                if (kind.ordinal != it) {
                    items = null
                    kind = VerbaMediaKind.entries[it]
                }
            },
        )
        SortSwitch(
            isOldestFirst = isOldestFirst,
            onSwitch = {
                items = null
                isOldestFirst = !isOldestFirst
            },
        )
        when {
            items == null && problem != null && !isLoading -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_media_failed), onRetry = { attempt += 1 })
            items == null -> SkeletonListCard()
            all.isEmpty() && cursor == null -> EmptyState(
                icon = R.drawable.ic_ui_photo,
                title = if (words.isEmpty()) stringResource(R.string.verba_media_empty_title) else stringResource(R.string.verba_filter_no_match, words),
                body = stringResource(R.string.verba_media_empty_body),
            )
            else -> {
                val media = all.filter { it.isMedia }
                val files = all.filter { it.isFile }
                val links = all.filter { it.isLink }
                if (media.isNotEmpty()) {
                    SharedHeading(text = stringResource(R.string.verba_media_tab_media, media.size), isShown = kind == VerbaMediaKind.All)
                    SharedMonths(items = media, isOldestFirst = isOldestFirst) { group -> WithVerbaPhotos(pictures = group.mapNotNull(VerbaPictures::of)) { MediaGrid(items = group) } }
                }
                if (files.isNotEmpty()) {
                    SharedHeading(text = stringResource(R.string.verba_media_tab_files, files.size), isShown = kind == VerbaMediaKind.All)
                    SharedMonths(items = files, isOldestFirst = isOldestFirst) { group -> group.forEach { FileRow(it) } }
                }
                if (links.isNotEmpty()) {
                    SharedHeading(text = stringResource(R.string.verba_media_tab_links, links.size), isShown = kind == VerbaMediaKind.All)
                    SharedMonths(items = links, isOldestFirst = isOldestFirst) { group -> group.forEach { LinkRow(it) } }
                }
                if (cursor != null) {
                    if (isLoading) {
                        LoadingMore()
                    } else {
                        Text(
                            text = stringResource(R.string.verba_media_more),
                            fontWeight = FontWeight.SemiBold,
                            color = LocalAikuColors.current.link,
                            modifier = Modifier.clickable(role = Role.Button) { scope.launch { loadPage(cursor) } }.padding(vertical = 8.dp),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun SortSwitch(isOldestFirst: Boolean, onSwitch: () -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(4.dp),
        modifier = Modifier.clip(RoundedCornerShape(8.dp)).clickable(role = Role.Button, onClick = onSwitch).heightIn(min = 40.dp).padding(horizontal = 6.dp),
    ) {
        Text(
            text = stringResource(if (isOldestFirst) R.string.filter_sort_oldest else R.string.goodsin_sort_newest),
            fontSize = 13.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.link,
        )
        Icon(
            painter = painterResource(R.drawable.ic_ui_chevron_down),
            contentDescription = null,
            tint = colors.link,
            modifier = Modifier.size(16.dp).rotate(if (isOldestFirst) 180f else 0f),
        )
    }
}

@Composable
private fun SharedHeading(text: String, isShown: Boolean) {
    if (isShown) {
        Text(text = text, fontSize = 16.sp, fontWeight = FontWeight.Bold, color = LocalAikuColors.current.text)
    }
}

@Composable
private fun SharedMonths(items: List<VerbaSharedItem>, isOldestFirst: Boolean, content: @Composable (List<VerbaSharedItem>) -> Unit) {
    val locale = LocalConfiguration.current.locales[0]
    VerbaShared.groupByMonth(items, isOldestFirst = isOldestFirst).forEach { group ->
        GroupLabel(text = group.month?.let { "${it.month.getDisplayName(TextStyle.FULL, locale)} ${if (it.year != LocalDate.now().year) it.year else ""}".trim() }.orEmpty())
        content(group.items)
    }
}

private const val TYPING_PAUSE_MILLIS = 350L

@Composable
private fun MediaGrid(items: List<VerbaSharedItem>) {
    val opener = rememberWebOpener()
    val client = LocalVerbaClient.current
    val files = rememberFileOpener()
    val board = LocalVerbaPhotoBoard.current
    items.chunked(GRID_COLUMNS).forEach { row ->
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth()) {
            row.forEach { item ->
                VerbaSharedTile(
                    item = item,
                    modifier = Modifier
                        .weight(1f)
                        .clickable(role = Role.Image) {
                            val file = item.file
                            if (VerbaPictures.of(item)?.let { board?.open(it.key) } == true) {
                                return@clickable
                            }
                            if (file != null && file.url.isNotBlank()) {
                                files.open(file.id.ifBlank { item.key }, "verba", file.name, download = { target -> client.download(file.url, target) })
                            } else {
                                item.media?.fullUrl?.let(opener)
                            }
                        },
                )
            }
            repeat(GRID_COLUMNS - row.size) { androidx.compose.foundation.layout.Box(modifier = Modifier.weight(1f)) }
        }
    }
}

private const val GRID_COLUMNS = 3

@Composable
private fun FileRow(item: VerbaSharedItem) {
    val file = item.file ?: return
    val colors = LocalAikuColors.current
    val client = LocalVerbaClient.current
    val opener = rememberFileOpener()
    val canOpen = file.url.isNotBlank()
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .background(colors.surface)
            .clickable(role = Role.Button, enabled = canOpen) { opener.open(file.id.ifBlank { item.key }, "verba", file.name, download = { target -> client.download(file.url, target) }) }
            .heightIn(min = 56.dp)
            .padding(horizontal = 12.dp, vertical = 8.dp),
    ) {
        Text(text = file.type ?: "FILE", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.danger, modifier = Modifier.width(44.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(text = file.name, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(text = sharedLine(item, file.size), fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (canOpen) {
            Icon(painter = painterResource(R.drawable.ic_verba_download), contentDescription = stringResource(R.string.verba_media_save), tint = colors.textSecondary, modifier = Modifier.size(20.dp))
        }
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun LinkRow(item: VerbaSharedItem) {
    val link = item.link ?: return
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val opener = rememberWebOpener()
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val chatUlid = VerbaShared.chatUlidOf(link.url)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .background(colors.surface)
            .combinedClickable(
                onClick = { if (chatUlid != null) navigator.open(VerbaChatRoute(ulid = chatUlid, title = link.text ?: link.url)) else opener(link.url) },
                onLongClick = {
                    scope.launch {
                        clipboard.setClipEntry(ClipEntry(android.content.ClipData.newPlainText("link", link.url)))
                        toasts.show(resources.getString(R.string.verba_media_link_copied), ToastKind.Info)
                    }
                },
                onLongClickLabel = stringResource(R.string.verba_media_copy_link),
            )
            .heightIn(min = 56.dp)
            .padding(horizontal = 12.dp, vertical = 8.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_verba_link), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(text = link.text?.takeIf { it != link.url } ?: hostOf(link.url), fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(text = "${link.url} · ${dayOf(item.sentAt)}", fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

private fun hostOf(url: String): String = runCatching { java.net.URI(url).host }.getOrNull() ?: url

private fun dayOf(value: String?): String = VerbaTime.dayOf(value)?.format(DateTimeFormatter.ofPattern("d MMM")).orEmpty()

@Composable
private fun sharedLine(item: VerbaSharedItem, size: Long?): String {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    return listOfNotNull(size?.let { readableSize(it) }, dayOf(item.sentAt).ifBlank { null }, item.sharedBy?.let { hub.nameOf(null, it) }).joinToString(" · ")
}
