package io.aiku.droid.ui.goodsout

import androidx.compose.foundation.ScrollState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.flow.first

private const val LOAD_MORE_DISTANCE_DP = 600

@Composable
fun LoadMoreOnScroll(scrollState: ScrollState, itemCount: Int, canLoadMore: Boolean, onLoadMore: () -> Unit) {
    val currentOnLoadMore by rememberUpdatedState(onLoadMore)
    val distance = with(LocalDensity.current) { LOAD_MORE_DISTANCE_DP.dp.roundToPx() }

    LaunchedEffect(scrollState, itemCount, canLoadMore) {
        if (canLoadMore) {
            snapshotFlow { scrollState.maxValue - scrollState.value <= distance }.first { it }
            currentOnLoadMore()
        }
    }
}
