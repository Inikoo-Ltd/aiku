package io.aiku.droid.ui.mywork

import androidx.compose.runtime.staticCompositionLocalOf
import io.aiku.droid.data.api.WorkBadges
import io.aiku.droid.ui.components.visibleBadgeCount
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow


interface WorkBadgesController {
    val badges: StateFlow<WorkBadges>

    fun refresh()

    fun showInboxUnread(count: Int)
}

private object NoWorkBadges : WorkBadgesController {
    override val badges: StateFlow<WorkBadges> = MutableStateFlow(WorkBadges()).asStateFlow()
    override fun refresh() = Unit
    override fun showInboxUnread(count: Int) = Unit
}

val LocalWorkBadges = staticCompositionLocalOf<WorkBadgesController> { NoWorkBadges }


val WorkBadges.myWorkBadge: Int? get() = visibleBadgeCount(myWork)

val WorkBadges.goodsOutUnassignedBadge: Int? get() = visibleBadgeCount(goodsOutUnassigned)

val WorkBadges.inboxBadge: Int? get() = visibleBadgeCount(inboxUnread)

val WorkBadges.goodsInReceivedBadge: Int? get() = visibleBadgeCount(goodsInReceived)
