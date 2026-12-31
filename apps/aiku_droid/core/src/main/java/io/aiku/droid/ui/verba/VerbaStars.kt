package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.size
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.theme.LocalAikuColors

object VerbaStars {
    fun keyOf(conversation: VerbaConversation?): String? = conversation?.takeUnless { it.isAlertsFeed }?.starKey

    fun keyOf(channel: VerbaSlackChannel): String? = channel.starKey.takeIf { channel.directType == null && !channel.isNotes }

    fun keyOf(header: VerbaSlackChannelHeader?, isPersonalNotes: Boolean): String? = header?.takeUnless { it.isDirect || isPersonalNotes }?.let { "slack-${it.id}" }
}

@Composable
fun VerbaStarButton(starKey: String?) {
    starKey ?: return
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val toggle = rememberStarToggle()
    val isStarred = starKey in hub.starred
    HeaderIconButton(
        icon = if (isStarred) R.drawable.ic_verba_star_filled else R.drawable.ic_verba_star,
        description = stringResource(if (isStarred) R.string.verba_remove_star else R.string.verba_add_star),
        onClick = { toggle(starKey) },
    )
}

@Composable
fun VerbaStarAction(starKey: String?, onDone: () -> Unit) {
    starKey ?: return
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val toggle = rememberStarToggle()
    val isStarred = starKey in hub.starred
    VerbaSheetAction(
        icon = if (isStarred) R.drawable.ic_verba_star_filled else R.drawable.ic_verba_star,
        label = stringResource(if (isStarred) R.string.verba_remove_star else R.string.verba_add_star),
        onClick = {
            toggle(starKey)
            onDone()
        },
    )
}

@Composable
fun VerbaDraftPencil() {
    Icon(painter = painterResource(R.drawable.ic_ui_edit), contentDescription = stringResource(R.string.verba_draft_label), tint = LocalAikuColors.current.textSecondary, modifier = Modifier.size(14.dp))
}
