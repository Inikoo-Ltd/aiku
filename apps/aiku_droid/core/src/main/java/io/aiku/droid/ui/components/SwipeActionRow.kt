package io.aiku.droid.ui.components

import androidx.annotation.DrawableRes
import androidx.compose.animation.core.animate
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.Orientation
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.draggable
import androidx.compose.foundation.gestures.rememberDraggableState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.CustomAccessibilityAction
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.customActions
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlin.math.roundToInt
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch

enum class SwipeSide { Leading, Trailing }

data class SwipeAction(
    val label: String,
    @param:DrawableRes val icon: Int,
    val container: Color,
    val content: Color,
    val onClick: () -> Unit,
)

internal data class SwipeLimits(val leadingWidth: Float, val trailingWidth: Float, val openAfter: Float, val fullLeadingAfter: Float, val fullTrailingAfter: Float) {
    fun restingOffset(side: SwipeSide?): Float = when (side) {
        SwipeSide.Leading -> leadingWidth
        SwipeSide.Trailing -> -trailingWidth
        null -> 0f
    }

    fun sideAt(offset: Float): SwipeSide? = when {
        offset > openAfter -> SwipeSide.Leading
        offset < -openAfter -> SwipeSide.Trailing
        else -> null
    }

    fun fullSideAt(offset: Float): SwipeSide? = when {
        offset > fullLeadingAfter -> SwipeSide.Leading
        offset < -fullTrailingAfter -> SwipeSide.Trailing
        else -> null
    }
}

internal fun swipeLimits(rowWidth: Float, leadingWidth: Float, trailingWidth: Float, openAfter: Float, fullExtra: Float): SwipeLimits = SwipeLimits(
    leadingWidth = leadingWidth,
    trailingWidth = trailingWidth,
    openAfter = openAfter,
    fullLeadingAfter = maxOf(leadingWidth + fullExtra, rowWidth * FULL_SWIPE_FRACTION),
    fullTrailingAfter = maxOf(trailingWidth + fullExtra, rowWidth * FULL_SWIPE_FRACTION),
)

private const val FULL_SWIPE_FRACTION = 0.7f
private const val SETTLE_MILLIS = 200
private val LeadingActionWidth = 120.dp
private val TrailingActionWidth = 100.dp
private val OpenAfter = 50.dp
private val FullSwipeExtra = 48.dp

@Composable
fun SwipeActionRow(
    openSide: SwipeSide?,
    onOpenSideChange: (SwipeSide?) -> Unit,
    leading: List<SwipeAction>,
    trailing: List<SwipeAction>,
    modifier: Modifier = Modifier,
    onDragStarted: () -> Unit = {},
    onFullLeading: (() -> Unit)? = null,
    onFullTrailing: (() -> Unit)? = null,
    content: @Composable () -> Unit,
) {
    val density = LocalDensity.current
    val haptics = LocalHapticFeedback.current
    val scope = rememberCoroutineScope()
    var rowWidth by remember { mutableIntStateOf(0) }
    var offset by remember { mutableFloatStateOf(0f) }
    var settling by remember { mutableStateOf<Job?>(null) }
    val limits = with(density) {
        swipeLimits(
            rowWidth = rowWidth.toFloat(),
            leadingWidth = (LeadingActionWidth * leading.size).toPx(),
            trailingWidth = (TrailingActionWidth * trailing.size).toPx(),
            openAfter = OpenAfter.toPx(),
            fullExtra = FullSwipeExtra.toPx(),
        )
    }
    val restingOffset = limits.restingOffset(openSide)
    val shownSide by remember {
        derivedStateOf {
            when {
                offset > 0f -> SwipeSide.Leading
                offset < 0f -> SwipeSide.Trailing
                else -> null
            }
        }
    }
    val fullSwipeOf: (SwipeSide?) -> (() -> Unit)? = { side ->
        when (side) {
            SwipeSide.Leading -> onFullLeading
            SwipeSide.Trailing -> onFullTrailing
            null -> null
        }
    }
    val run: (SwipeAction) -> Unit = { action ->
        onOpenSideChange(null)
        action.onClick()
    }

    val settle: (Float) -> Unit = { target ->
        settling?.cancel()
        settling = scope.launch { animate(initialValue = offset, targetValue = target, animationSpec = tween(SETTLE_MILLIS)) { value, _ -> offset = value } }
    }

    LaunchedEffect(restingOffset) { settle(restingOffset) }

    Box(
        modifier = modifier
            .fillMaxWidth()
            .clipToBounds()
            .onSizeChanged { rowWidth = it.width }
            .draggable(
                orientation = Orientation.Horizontal,
                enabled = leading.isNotEmpty() || trailing.isNotEmpty(),
                state = rememberDraggableState { delta ->
                    val before = offset
                    val after = (before + delta).coerceIn(
                        minimumValue = if (trailing.isEmpty()) 0f else -rowWidth.toFloat(),
                        maximumValue = if (leading.isEmpty()) 0f else rowWidth.toFloat(),
                    )
                    val reached = limits.fullSideAt(after)
                    if (reached != null && limits.fullSideAt(before) == null && fullSwipeOf(reached) != null) {
                        haptics.performHapticFeedback(HapticFeedbackType.GestureThresholdActivate)
                    }
                    offset = after
                },
                onDragStarted = {
                    settling?.cancel()
                    onDragStarted()
                },
                onDragStopped = {
                    val fullSwipe = fullSwipeOf(limits.fullSideAt(offset))
                    val side = if (fullSwipe == null) limits.sideAt(offset) else null
                    onOpenSideChange(side)
                    fullSwipe?.invoke()
                    settle(limits.restingOffset(side))
                },
            ),
    ) {
        when (shownSide) {
            SwipeSide.Leading -> SwipeActions(actions = leading, width = LeadingActionWidth, arrangement = Arrangement.Start, fill = leading.firstOrNull()?.container, onAction = run, modifier = Modifier.matchParentSize())
            SwipeSide.Trailing -> SwipeActions(actions = trailing, width = TrailingActionWidth, arrangement = Arrangement.End, fill = trailing.lastOrNull()?.container, onAction = run, modifier = Modifier.matchParentSize())
            null -> Unit
        }
        Box(
            modifier = Modifier
                .offset { IntOffset(offset.roundToInt(), 0) }
                .then(if (openSide != null) Modifier.pointerInput(Unit) { detectTapGestures { onOpenSideChange(null) } } else Modifier)
                .semantics {
                    customActions = (leading + trailing).map { action ->
                        CustomAccessibilityAction(action.label) {
                            run(action)
                            true
                        }
                    }
                },
        ) {
            content()
        }
    }
}

@Composable
private fun SwipeActions(
    actions: List<SwipeAction>,
    width: Dp,
    arrangement: Arrangement.Horizontal,
    fill: Color?,
    onAction: (SwipeAction) -> Unit,
    modifier: Modifier = Modifier,
) {
    Row(horizontalArrangement = arrangement, modifier = modifier.then(if (fill != null) Modifier.background(fill) else Modifier)) {
        actions.forEach { action ->
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(4.dp, Alignment.CenterVertically),
                modifier = Modifier
                    .width(width)
                    .fillMaxHeight()
                    .background(action.container)
                    .clickable(role = Role.Button) { onAction(action) }
                    .padding(horizontal = 6.dp),
            ) {
                Icon(painter = painterResource(action.icon), contentDescription = null, tint = action.content, modifier = Modifier.size(22.dp))
                Text(
                    text = action.label,
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = action.content,
                    textAlign = TextAlign.Center,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }
    }
}
