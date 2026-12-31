package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.ui.components.CountBadge

data class VerbaChatGroup(val conversations: List<VerbaConversation> = emptyList(), val channels: List<VerbaSlackChannel> = emptyList()) {
    val isEmpty: Boolean get() = conversations.isEmpty() && channels.isEmpty()

    fun split(isIn: (String) -> Boolean): Pair<VerbaChatGroup, VerbaChatGroup> {
        val (conversationsIn, conversationsOut) = conversations.partition { isIn(it.starKey) }
        val (channelsIn, channelsOut) = channels.partition { isIn(it.starKey) }
        return VerbaChatGroup(conversationsIn, channelsIn) to VerbaChatGroup(conversationsOut, channelsOut)
    }
}

data class VerbaDeskGroups(
    val teams: VerbaChatGroup,
    val starred: VerbaChatGroup,
    val joined: VerbaChatGroup,
    val public: VerbaChatGroup,
    val archived: VerbaChatGroup,
) {
    companion object {
        fun of(teams: List<VerbaConversation>, uncategorised: VerbaChatGroup, starred: Set<String>): VerbaDeskGroups {
            val (starredTeams, otherTeams) = teams.partition { it.starKey in starred }
            val (starredDesks, others) = uncategorised.split { it in starred }
            val (archived, open) = others.channels.partition { it.isArchived }
            val (joined, public) = open.partition { it.isPrivate || it.isJoined == true }
            return VerbaDeskGroups(
                teams = VerbaChatGroup(otherTeams),
                starred = starredDesks.copy(conversations = starredTeams + starredDesks.conversations),
                joined = VerbaChatGroup(others.conversations, joined),
                public = VerbaChatGroup(channels = public),
                archived = VerbaChatGroup(channels = archived),
            )
        }
    }
}

object VerbaFoldRules {
    const val STARRED = "starred"
    const val TEAMS = "teams"
    const val JOINED = "joined"
    const val PUBLIC = "public"
    const val ARCHIVED = "archived"
    const val DIRECT = "direct"
    const val WORK = "work"

    private val foldedAtFirst = setOf(ARCHIVED)

    fun keyOf(section: String, group: String): String = "$section:$group"

    fun ofCategory(id: String): String = "category-$id"

    fun isFolded(changed: Set<String>, section: String, group: String): Boolean = (keyOf(section, group) in changed) != (group in foldedAtFirst)

    fun toggled(changed: Set<String>, section: String, group: String): Set<String> = keyOf(section, group).let { if (it in changed) changed - it else changed + it }
}

@Stable
class VerbaFolds(private val section: String, private val memory: VerbaPhoneMemory) {
    private var changed by mutableStateOf(memory.changedChatFolds)

    fun isFolded(group: String): Boolean = VerbaFoldRules.isFolded(changed, section, group)

    fun toggle(group: String) {
        changed = VerbaFoldRules.toggled(changed, section, group)
        memory.changedChatFolds = changed
    }
}

@Composable
fun rememberVerbaFolds(section: String): VerbaFolds {
    val memory = rememberVerbaPhoneMemory()
    return remember(section, memory) { VerbaFolds(section, memory) }
}

@Composable
fun VerbaFoldHeader(text: String, isFolded: Boolean, unread: Int, onFold: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp)) {
        VerbaFoldLabel(text = text, isFolded = isFolded, onFold = onFold, modifier = Modifier.weight(1f))
        if (isFolded && unread > 0) {
            CountBadge(count = unread)
        }
    }
}
