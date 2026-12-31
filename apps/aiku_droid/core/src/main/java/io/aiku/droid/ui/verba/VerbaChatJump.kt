package io.aiku.droid.ui.verba

import androidx.compose.animation.animateColorAsState
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay

enum class VerbaJumpStep { Show, Wait, LoadOlder, GiveUp }

object VerbaJumpRules {
    const val MOST_PAGES = 40
    const val HIGHLIGHT_MILLIS = 2_500L

    fun stepOf(index: Int, isLoading: Boolean, needsOlder: Boolean, pagesAsked: Int, hasAnswered: Boolean): VerbaJumpStep = when {
        isLoading -> VerbaJumpStep.Wait
        index >= 0 -> VerbaJumpStep.Show
        needsOlder && hasAnswered && pagesAsked < MOST_PAGES -> VerbaJumpStep.LoadOlder
        else -> VerbaJumpStep.GiveUp
    }

    fun centringOffset(viewportSize: Int, itemSize: Int): Int = ((viewportSize - itemSize) / 2).coerceAtLeast(0)
}

@Stable
class VerbaJump<T : Any>(first: T?) {
    var target by mutableStateOf(first)
        private set
    var highlighted by mutableStateOf<T?>(null)
        private set
    val startsAtMessage: Boolean = first != null
    private var pagesAsked = 0
    private var countWhenAsked: Int? = null

    fun to(message: T) {
        pagesAsked = 0
        countWhenAsked = null
        target = message
    }

    internal fun stepOf(index: Int, isLoading: Boolean, needsOlder: Boolean, loadedCount: Int): VerbaJumpStep =
        VerbaJumpRules.stepOf(index, isLoading, needsOlder, pagesAsked, hasAnswered = countWhenAsked != loadedCount)

    internal fun asked(loadedCount: Int) {
        pagesAsked += 1
        countWhenAsked = loadedCount
    }

    internal fun arrived() {
        highlighted = target
        target = null
    }

    internal fun gaveUp() {
        target = null
    }

    internal fun faded() {
        highlighted = null
    }
}

@Composable
fun <T : Any> rememberVerbaJump(first: T?): VerbaJump<T> = remember(first) { VerbaJump(first) }

@Composable
fun <T : Any> VerbaJumpEffect(
    jump: VerbaJump<T>,
    listState: LazyListState,
    loadedCount: Int,
    isLoading: Boolean,
    indexOf: (T) -> Int,
    needsOlder: (T) -> Boolean,
    onLoadOlder: () -> Unit,
) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    LaunchedEffect(jump, jump.target, loadedCount, isLoading) {
        val target = jump.target ?: return@LaunchedEffect
        if (loadedCount == 0) {
            return@LaunchedEffect
        }
        val index = indexOf(target)
        when (jump.stepOf(index, isLoading, needsOlder(target), loadedCount)) {
            VerbaJumpStep.Show -> {
                listState.showCentred(index)
                jump.arrived()
            }
            VerbaJumpStep.Wait -> Unit
            VerbaJumpStep.LoadOlder -> {
                jump.asked(loadedCount)
                onLoadOlder()
            }
            VerbaJumpStep.GiveUp -> {
                jump.gaveUp()
                toasts.show(resources.getString(R.string.verba_message_too_far), ToastKind.Info)
            }
        }
    }
    LaunchedEffect(jump, jump.highlighted) {
        if (jump.highlighted != null) {
            delay(VerbaJumpRules.HIGHLIGHT_MILLIS)
            jump.faded()
        }
    }
}

private suspend fun LazyListState.showCentred(index: Int) {
    scrollToItem(index)
    val item = layoutInfo.visibleItemsInfo.firstOrNull { it.index == index } ?: return
    val offset = VerbaJumpRules.centringOffset(layoutInfo.viewportEndOffset - layoutInfo.viewportStartOffset, item.size)
    if (offset > 0) {
        scrollToItem(index, -offset)
    }
}

@Composable
fun Modifier.verbaJumpHighlight(isHighlighted: Boolean): Modifier {
    val highlight = LocalAikuColors.current.cautionSoft
    val colour by animateColorAsState(targetValue = if (isHighlighted) highlight else highlight.copy(alpha = 0f), label = "jump")
    return background(colour)
}

object VerbaNewLine {
    fun firstNewTs(messages: List<VerbaSlackMessage>, lastReadTs: String?, myId: Long): String? {
        if (lastReadTs.isNullOrEmpty()) {
            return null
        }
        return messages.filter { !it.isDeleted && it.author.userId != myId && it.ts > lastReadTs }.minOfOrNull { it.ts }
    }
}

@Composable
fun VerbaNewMessagesLine() {
    val colour = LocalAikuColors.current.danger
    val label = stringResource(R.string.verba_new_messages)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().padding(horizontal = 14.dp, vertical = 6.dp).clearAndSetSemantics { contentDescription = label },
    ) {
        HorizontalDivider(thickness = 1.dp, color = colour, modifier = Modifier.weight(1f))
        Text(text = stringResource(R.string.verba_new_line), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colour)
    }
}
