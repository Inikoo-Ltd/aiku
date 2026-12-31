package io.aiku.droid.ui.goodsout

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.Ability
import io.aiku.droid.data.api.DeliveryNote
import io.aiku.droid.data.api.DeliveryNoteAction
import io.aiku.droid.data.api.DeliveryNoteLine
import io.aiku.droid.data.api.DeliveryNoteWrite
import io.aiku.droid.data.api.NoteActionKey
import io.aiku.droid.data.api.NotPickedReason
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ControlShape
import io.aiku.droid.ui.components.DeliveryNoteStage
import io.aiku.droid.ui.components.EmptyState
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.components.ListRow
import io.aiku.droid.ui.components.ProductPhoto
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.RequireAbility
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.SwipeAction
import io.aiku.droid.ui.components.SwipeActionRow
import io.aiku.droid.ui.components.SwipeSide
import io.aiku.droid.ui.components.Tone
import io.aiku.droid.ui.components.tone
import io.aiku.droid.ui.live.LIVE_RECORD_DELIVERY_NOTE
import io.aiku.droid.ui.live.LIVE_RECORD_EVENTS
import io.aiku.droid.ui.live.LiveEffect
import io.aiku.droid.ui.live.LiveStockEffect
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.OnlineOnlyRoute
import io.aiku.droid.ui.scan.ScanEffect
import io.aiku.droid.ui.states.SessionExpiredScreen
import io.aiku.droid.ui.theme.LocalAikuColors

private val BarShape = RoundedCornerShape(3.dp)
private val LocationShape = RoundedCornerShape(6.dp)

private data class OpenSwipe(val lineId: Long, val side: SwipeSide)

internal val DeliveryNote.canFastPick: Boolean get() = canWorkLines && lines.any { it.quantityToPick > 0.0 }

internal fun pickAllWrite(line: DeliveryNoteLine): DeliveryNoteWrite =
    DeliveryNoteWrite.PickAll(lineId = line.id, locationOrgStockId = line.defaultLocation()?.locationOrgStockId)

internal fun outOfStockWrite(line: DeliveryNoteLine): DeliveryNoteWrite =
    DeliveryNoteWrite.NotPicked(lineId = line.id, quantity = null, reason = NotPickedReason.OutOfStock, note = null)

@Composable
internal fun FastPickingCard(onClick: () -> Unit) {
    ListGroup {
        ListRow(
            title = stringResource(R.string.goodsout_fast_picking),
            subtitle = stringResource(R.string.goodsout_fast_picking_caption),
            leading = { IconTile40(icon = R.drawable.ic_ui_swipe, tone = Tone.Primary) },
            onClick = onClick,
        )
    }
}

@Composable
fun FastPickingScreen(note: DeliveryNoteViewModel, reference: String) {
    val state by note.state.collectAsStateWithLifecycle()

    LifecycleEventEffect(Lifecycle.Event.ON_START) { note.onStart() }
    LiveEffect(channel = state.note?.id?.let { LiveChannelNames.record(LIVE_RECORD_DELIVERY_NOTE, it) }, events = LIVE_RECORD_EVENTS) { note.onStart() }
    LiveStockEffect(state.note?.lines.orEmpty().mapNotNull { it.orgStock?.id }.toSet()) { note.onStart() }

    RequireAbility(ability = Ability.PickAndPack, title = stringResource(R.string.module_goods_out), activeTab = MainTab.Menu) {
        val loaded = state.note
        when {
            state.isSessionExpired -> SessionExpiredScreen(onSignIn = note::signInAgain)
            loaded != null -> FastPickingContent(viewModel = note, state = state, note = loaded)
            else -> AppScreen(
                header = { AppHeader(title = reference, kicker = stringResource(R.string.goodsout_fast_picking_kicker)) },
                activeTab = MainTab.Menu,
                showBar = true,
            ) {
                val problem = state.problem
                if (problem == null) {
                    SkeletonListCard(rows = 5)
                } else {
                    GoodsOutLoadProblem(problem = problem, title = stringResource(R.string.goodsout_note_failed_title, reference), onRetry = note::retry)
                }
            }
        }
    }
}

@Composable
private fun FastPickingContent(viewModel: DeliveryNoteViewModel, state: DeliveryNoteUiState, note: DeliveryNote) {
    val navigator = LocalAppNavigator.current
    var open by remember { mutableStateOf<OpenSwipe?>(null) }
    var sheet by remember { mutableStateOf<NoteSheet?>(null) }
    var sheetProblem by remember { mutableStateOf<String?>(null) }
    var isLeaving by remember { mutableStateOf(false) }
    val openSheet: (NoteSheet) -> Unit = {
        open = null
        sheetProblem = null
        sheet = it
    }
    val closeSheet: () -> Unit = {
        sheet = null
        sheetProblem = null
    }
    val runAction: (DeliveryNoteAction) -> Unit = { action ->
        val step = note.stepFor(action)
        when {
            step is ActionStep.Blocked -> Unit
            !state.isOnline -> navigator.open(OnlineOnlyRoute(reference = note.reference))
            step is ActionStep.Run -> viewModel.act(step.write)
            step is ActionStep.Sheet -> openSheet(step.sheet)
            step is ActionStep.Open -> navigator.open(step.route)
        }
    }
    val scanTarget = state.scanTarget?.takeIf { note.canScanToPick }

    DeliveryNoteEvents(
        event = state.event,
        onSheetProblem = if (sheet != null) ({ sheetProblem = it }) else null,
        onActed = {
            closeSheet()
            if (!note.canWorkLines) {
                navigator.back()
            }
        },
        onHandled = viewModel::eventHandled,
        followsRoute = false,
    )
    ScanEffect(enabled = note.canScanToPick) { scan -> viewModel.scanToPick(scan.code) }
    BackHandler(enabled = state.isSendingLines) { isLeaving = true }
    LaunchedEffect(isLeaving, state.isSendingLines) {
        if (isLeaving && !state.isSendingLines) {
            isLeaving = false
            navigator.back()
        }
    }

    AppScreen(
        header = { FastPickingHeader(note = note, onBack = { if (state.isSendingLines) isLeaving = true else navigator.back() }) },
        activeTab = MainTab.Menu,
        showBar = true,
        bottomPanel = scanTarget?.let { target ->
            {
                ScanToPickPanel(
                    note = note,
                    target = target,
                    isWorking = state.queuedScans > 0,
                    onPickAll = viewModel::pickAllScanned,
                    onPickAmount = viewModel::pickScannedAmount,
                    onClose = viewModel::closeScanPanel,
                )
            }
        },
        footer = if (note.canWorkLines) {
            fastPickingFooter(note = note, isWorking = state.isWorking && sheet == null, hasScanPanel = scanTarget != null, onAction = runAction)
        } else {
            null
        },
        refresh = PullRefresh(isRefreshing = state.isRefreshing, onRefresh = viewModel::refresh, isEnabled = state.canRefresh),
    ) {
        state.problem?.let { GoodsOutLoadProblem(problem = it, title = stringResource(R.string.goodsout_note_refresh_failed_title), onRetry = viewModel::retry) }
        state.offlineCopy?.let { OfflineCopyNotice(copy = it, isPickedInSession = note.isPickedInSession) }
        if (!note.canWorkLines) {
            EmptyState(
                icon = R.drawable.ic_ui_box,
                title = "${note.reference} · ${note.stateLabel}",
                body = stringResource(R.string.goodsout_fast_picking_not_picking),
                action = {
                    AikuButton(text = stringResource(R.string.goodsout_open_delivery_note), onClick = navigator::back, style = ButtonStyle.Outline)
                },
            )
            return@AppScreen
        }
        SwipeHint()
        ListGroup {
            note.lines.forEachIndexed { index, line ->
                if (index > 0) {
                    RowDivider()
                }
                FastPickLine(
                    note = note,
                    line = line,
                    state = state,
                    openSide = open?.takeIf { it.lineId == line.id }?.side,
                    onOpenSideChange = { side ->
                        if (side != null) {
                            open = OpenSwipe(lineId = line.id, side = side)
                        } else if (open?.lineId == line.id) {
                            open = null
                        }
                    },
                    onDragStarted = { if (open?.lineId != line.id) open = null },
                    onSend = viewModel::sendLine,
                    onMore = { openSheet(NoteSheet.Line(line.id)) },
                )
            }
        }
        GoodsOutFootNote(
            text = listOfNotNull(
                stringResource(R.string.goodsout_fast_picking_order),
                if (note.canScanToPick) stringResource(R.string.goodsout_fast_picking_scanner) else null,
            ).joinToString(" · "),
        )
    }
    NoteSheets(
        sheet = sheet,
        note = note,
        state = state,
        problem = sheetProblem,
        viewModel = viewModel,
        openingKey = null,
        onOpenDocument = {},
        onDismiss = closeSheet,
    )
}

@Composable
private fun fastPickingFooter(
    note: DeliveryNote,
    isWorking: Boolean,
    hasScanPanel: Boolean,
    onAction: (DeliveryNoteAction) -> Unit,
): (@Composable ColumnScope.() -> Unit)? {
    val finish = note.action(NoteActionKey.SET_AS_PICKED)?.takeIf { !it.isDisabled && !note.canFastPick }
        ?: return deliveryNoteFooter(note = note, loadingKey = if (isWorking) directActionKey(note) else null, onAction = onAction, hasScanPanel = hasScanPanel)
    return {
        AikuButton(
            text = stringResource(R.string.goodsout_fast_picking_go_to_packing),
            onClick = { onAction(finish) },
            style = ButtonStyle.Finish,
            icon = R.drawable.ic_ui_check,
            isLoading = isWorking,
            height = 52.dp,
            modifier = Modifier.fillMaxWidth(),
        )
    }
}

@Composable
private fun FastPickingHeader(note: DeliveryNote, onBack: () -> Unit) {
    val colors = LocalAikuColors.current
    val counts = note.lineCounts
    val progressText = pluralStringResource(R.plurals.goodsout_lines_done_of, counts.all, counts.done, counts.all)
    val progress = if (counts.all > 0) (counts.done.toFloat() / counts.all).coerceIn(0f, 1f) else 0f

    AppHeader(
        title = note.reference,
        kicker = stringResource(R.string.goodsout_fast_picking_kicker),
        onBack = onBack,
        actions = {
            Text(
                text = "${counts.done} / ${counts.all}",
                fontSize = 15.sp,
                fontWeight = FontWeight.Bold,
                color = colors.onNav,
                modifier = Modifier.padding(end = 4.dp).semantics { contentDescription = progressText },
            )
        },
        below = {
            Box(modifier = Modifier.padding(horizontal = 16.dp).fillMaxWidth().height(6.dp).clip(BarShape).background(colors.navActive)) {
                Box(modifier = Modifier.fillMaxWidth(progress).fillMaxHeight().clip(BarShape).background(colors.navAccent))
            }
        },
    )
}

@Composable
private fun SwipeHint() {
    val colors = LocalAikuColors.current

    Row(
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        modifier = Modifier.fillMaxWidth().clip(ControlShape).background(colors.soft).padding(horizontal = 12.dp, vertical = 10.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_swipe), contentDescription = null, tint = colors.softInk, modifier = Modifier.size(20.dp))
        Text(text = stringResource(R.string.goodsout_fast_picking_hint), fontSize = 13.sp, lineHeight = 18.sp, color = colors.softInk)
    }
}

@Composable
private fun FastPickLine(
    note: DeliveryNote,
    line: DeliveryNoteLine,
    state: DeliveryNoteUiState,
    openSide: SwipeSide?,
    onOpenSideChange: (SwipeSide?) -> Unit,
    onDragStarted: () -> Unit,
    onSend: (DeliveryNoteWrite) -> Unit,
    onMore: () -> Unit,
) {
    val colors = LocalAikuColors.current
    val offers = lineOffers(note, line)
    val pickable = line.pickableAt(line.defaultLocation())
    val canPickAll = offers.pickAll && pickable > 0.0
    val pickAll = { onSend(pickAllWrite(line)) }
    val notPicked = { onSend(outOfStockWrite(line)) }
    val leading = if (canPickAll) {
        listOf(
            SwipeAction(
                label = stringResource(R.string.goodsout_fast_picking_picked, line.pickableText(pickable)),
                icon = R.drawable.ic_ui_check,
                container = colors.finish,
                content = colors.onFinish,
                onClick = pickAll,
            ),
        )
    } else {
        emptyList()
    }
    val trailing = listOfNotNull(
        SwipeAction(
            label = stringResource(R.string.goodsout_fast_picking_partial),
            icon = R.drawable.ic_ui_filter,
            container = colors.primary,
            content = colors.onPrimary,
            onClick = onMore,
        ).takeIf { offers.pickAll },
        SwipeAction(
            label = stringResource(R.string.goodsout_line_not_picked),
            icon = R.drawable.ic_ui_warning,
            container = colors.dangerStrong,
            content = colors.onDangerStrong,
            onClick = notPicked,
        ).takeIf { offers.notPicked },
    )

    SwipeActionRow(
        openSide = openSide.takeIf { offers.pickAll },
        onOpenSideChange = onOpenSideChange,
        leading = leading,
        trailing = trailing,
        onDragStarted = onDragStarted,
        onFullLeading = pickAll.takeIf { canPickAll },
        onFullTrailing = notPicked.takeIf { offers.notPicked },
    ) {
        FastPickRow(line = line, queued = state.queuedFor(line.id), isSending = line.id in state.sendingLines, onMore = onMore)
    }
}

@Composable
private fun FastPickRow(line: DeliveryNoteLine, queued: List<QueuedLineWork>, isSending: Boolean, onMore: () -> Unit) {
    val colors = LocalAikuColors.current
    val status = lineStatusOf(line, DeliveryNoteStage.Picking)
    val tone = lineQuantityTone(status)?.let { colors.tone(it) }
    val isProblem = status == LineStatus.Waiting || status == LineStatus.NotPicked
    val code = line.orgStock?.code?.takeIf { it.isNotBlank() } ?: stringResource(R.string.goodsout_line_unknown_sko)
    val location = line.defaultLocation()?.code?.takeIf { it.isNotBlank() }
    val name = line.orgStock?.name?.takeIf { it.isNotBlank() }

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .background(if (isProblem && tone != null) tone.container else colors.surface)
            .height(IntrinsicSize.Min)
            .padding(start = 12.dp, end = 4.dp, top = 10.dp, bottom = 10.dp),
    ) {
        Box(modifier = Modifier.width(6.dp).fillMaxHeight().clip(BarShape).background(tone?.content ?: colors.borderStrong))
        ProductPhoto(code = code, imageUrl = line.orgStock?.imageUrl)
        Column(verticalArrangement = Arrangement.spacedBy(3.dp), modifier = Modifier.weight(1f).semantics(mergeDescendants = true) {}) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                location?.let {
                    Text(
                        text = it,
                        fontSize = 13.sp,
                        fontWeight = FontWeight.Bold,
                        color = colors.softInk,
                        maxLines = 1,
                        modifier = Modifier.clip(LocationShape).background(colors.soft).padding(horizontal = 6.dp, vertical = 2.dp),
                    )
                }
                Text(text = code, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            name?.let { Text(text = it, fontSize = 13.sp, lineHeight = 17.sp, color = colors.textTertiary, maxLines = 2, overflow = TextOverflow.Ellipsis) }
            Text(text = fastPickStatusText(line, status), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = tone?.content ?: colors.textTertiary)
            line.noteToPickers?.takeIf { it.isNotBlank() }?.let {
                Text(text = stringResource(R.string.goodsout_line_note_pickers, it), fontSize = 12.sp, lineHeight = 16.sp, color = colors.warnInk)
            }
            QueuedWorkMarks(work = queued, line = line)
        }
        Text(text = "×${quantityText(line.quantityRequired, line.quantityRequiredLabel)}", fontSize = 18.sp, fontWeight = FontWeight.Bold, color = colors.text)
        if (isSending) {
            Box(contentAlignment = Alignment.Center, modifier = Modifier.size(44.dp)) {
                CircularProgressIndicator(color = colors.primary, trackColor = colors.divider, strokeWidth = 2.5.dp, modifier = Modifier.size(20.dp))
            }
        } else {
            val description = stringResource(R.string.goodsout_fast_picking_more, code)
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(44.dp)
                    .clip(ControlShape)
                    .clickable(role = Role.Button, onClickLabel = description, onClick = onMore)
                    .semantics { contentDescription = description },
            ) {
                Icon(painter = painterResource(R.drawable.ic_ui_more), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(20.dp))
            }
        }
    }
}

@Composable
private fun fastPickStatusText(line: DeliveryNoteLine, status: LineStatus): String = when {
    status == LineStatus.Picked || (status == LineStatus.Partial && line.quantityNotPicked <= 0.0) -> stringResource(
        R.string.goodsout_fast_picking_picked_of,
        quantityText(line.quantityPicked, line.quantityPickedLabel),
        quantityText(line.quantityRequired, line.quantityRequiredLabel),
    )
    else -> lineStatusChip(line, status, DeliveryNoteStage.Picking) ?: stringResource(R.string.goodsout_fast_picking_to_pick)
}
