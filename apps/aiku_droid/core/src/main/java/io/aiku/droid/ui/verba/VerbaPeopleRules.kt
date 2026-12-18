package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker

object VerbaPeopleRules {
    fun myTeam(coworkers: List<VerbaCoworker>): List<VerbaCoworker> = coworkers.filter { it.isInTeam }

    fun withTeamMember(coworkers: List<VerbaCoworker>, userId: Long, isInTeam: Boolean): List<VerbaCoworker> =
        coworkers.map { if (it.id == userId) it.copy(isInTeam = isInTeam) else it }

    fun isUnnamedGroup(conversation: VerbaConversation): Boolean =
        !conversation.isDirect && !conversation.isOps && conversation.team == null && !conversation.isAlertsFeed && conversation.name.isNullOrBlank()

    fun existingDirect(conversations: List<VerbaConversation>, userId: Long, myId: Long?): VerbaConversation? =
        conversations.firstOrNull { conversation ->
            conversation.isDirect && conversation.participants.any { it.id == userId } && conversation.participants.all { it.id == userId || it.id == myId }
        }

    fun existingGroup(conversations: List<VerbaConversation>, pickedIds: Set<Long>, myId: Long): VerbaConversation? {
        val members = pickedIds + myId
        return conversations.firstOrNull { conversation ->
            isUnnamedGroup(conversation) && conversation.myLeftAt == null && conversation.participants.map { it.id }.toSet() == members
        }
    }

    fun picked(current: List<Long>, userId: Long): List<Long> = if (userId in current) current - userId else current + userId

    fun groupTitle(names: List<String>): String = names.filter { it.isNotBlank() }.joinToString(", ")
}
