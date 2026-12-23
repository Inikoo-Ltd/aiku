package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackDesks

object VerbaDeskMutes {
    const val SETTING = "desk_muted"

    fun idsOf(mutedDesks: List<Long>, desks: VerbaSlackDesks, mutedByVerbaChat: Map<Long, Boolean> = emptyMap()): Set<Long> {
        val own = mutedDesks.toSet() + (desks.channels + desks.privateChannels + desks.directChannels).filter { it.isMuted }.map { it.id }
        return own - mutedByVerbaChat.keys + mutedByVerbaChat.filterValues { it }.keys
    }

    fun isMuted(channel: VerbaSlackChannel, mutedIds: Set<Long>): Boolean = channel.id in mutedIds

    fun badgeOf(channel: VerbaSlackChannel, mutedIds: Set<Long>): Int = if (isMuted(channel, mutedIds)) 0 else channel.badge

    fun canMute(channel: VerbaSlackChannel): Boolean = !channel.isNotes && !channel.isArchived

    fun canMute(header: VerbaSlackChannelHeader): Boolean = !header.isDirect && !header.isArchived

    fun toggled(mutedDesks: List<Long>, channelId: Long, isMuting: Boolean): List<Long> =
        mutedDesks.filterNot { it == channelId } + if (isMuting) listOf(channelId) else emptyList()

    fun applied(hub: VerbaHubState, channelId: Long, isMuted: Boolean): VerbaHubState {
        val settings = hub.settings ?: return hub
        return marked(hub.copy(settings = settings.copy(mutedDesks = toggled(settings.mutedDesks, channelId, isMuted))), channelId, isMuted)
    }

    fun reloaded(hub: VerbaHubState, channelId: Long): VerbaHubState =
        marked(hub, channelId, channelId in hub.settings?.mutedDesks.orEmpty())

    private fun marked(hub: VerbaHubState, channelId: Long, isMuted: Boolean): VerbaHubState {
        val mark = { channel: VerbaSlackChannel -> if (channel.id == channelId) channel.copy(isMuted = isMuted) else channel }
        return hub.copy(
            desks = hub.desks.copy(
                channels = hub.desks.channels.map(mark),
                privateChannels = hub.desks.privateChannels.map(mark),
                directChannels = hub.desks.directChannels.map(mark),
            ),
        )
    }

    fun showsPush(slackChannelId: Long?, mutedIds: Set<Long>): Boolean = slackChannelId == null || slackChannelId !in mutedIds
}
