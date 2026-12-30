package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackMessage

data class VerbaCategorySplit<T>(val byCategory: Map<String, List<T>>, val rest: List<T>) {
    fun inCategory(categoryId: String): List<T> = byCategory[categoryId].orEmpty()
}

object VerbaChatCategoryRules {
    const val NAME_LENGTH = 40
    const val PER_SECTION = 30
    const val NOTES = "notes"
    private const val ID_LENGTH = 24
    private const val RADIX = 36

    val sections = setOf(VerbaSections.OPS, VerbaSections.VERBS, VerbaSections.DESKS, NOTES)

    fun inSection(categories: List<VerbaChatCategory>, section: String): List<VerbaChatCategory> = categories.filter { it.section == section }

    fun canAdd(categories: List<VerbaChatCategory>, section: String): Boolean = section in sections && inSection(categories, section).size < PER_SECTION

    fun cleanName(name: String): String = shortened(name.trim()).trim()

    fun shortened(name: String): String =
        if (name.codePointCount(0, name.length) <= NAME_LENGTH) name else name.substring(0, name.offsetByCodePoints(0, NAME_LENGTH))

    fun newId(nowMillis: Long, random: Int): String = ("c" + nowMillis.toString(RADIX) + random.toString(RADIX)).take(ID_LENGTH)

    fun categoryOf(categories: List<VerbaChatCategory>, section: String, chatKey: String?): VerbaChatCategory? =
        chatKey?.let { key -> inSection(categories, section).firstOrNull { key in it.items } }

    fun <T> split(items: List<T>, sectionCategories: List<VerbaChatCategory>, keyOf: (T) -> String?): VerbaCategorySplit<T> {
        val categoryIdOf = { item: T -> keyOf(item)?.let { key -> sectionCategories.firstOrNull { key in it.items }?.id } }
        val placed = items.mapNotNull { item -> categoryIdOf(item)?.let { it to item } }
        return VerbaCategorySplit(
            byCategory = placed.groupBy({ it.first }, { it.second }),
            rest = items.filter { categoryIdOf(it) == null },
        )
    }

    fun shown(sectionCategories: List<VerbaChatCategory>, isFiltering: Boolean, hasChats: (VerbaChatCategory) -> Boolean): List<VerbaChatCategory> =
        if (isFiltering) sectionCategories.filter(hasChats) else sectionCategories

    fun created(categories: List<VerbaChatCategory>, section: String, name: String, chatKey: String?, id: String): List<VerbaChatCategory>? {
        val cleaned = cleanName(name)
        if (cleaned.isEmpty() || !canAdd(categories, section)) {
            return null
        }
        return withoutChat(categories, chatKey) + VerbaChatCategory(id = id, section = section, name = cleaned, items = listOfNotNull(chatKey))
    }

    fun renamed(categories: List<VerbaChatCategory>, id: String, name: String): List<VerbaChatCategory>? {
        val cleaned = cleanName(name)
        val current = categories.firstOrNull { it.id == id } ?: return null
        if (cleaned.isEmpty() || cleaned == current.name) {
            return null
        }
        return categories.map { if (it.id == id) it.copy(name = cleaned) else it }
    }

    fun canMove(categories: List<VerbaChatCategory>, id: String, step: Int): Boolean = neighbourOf(categories, id, step) != null

    fun moved(categories: List<VerbaChatCategory>, id: String, step: Int): List<VerbaChatCategory>? {
        val index = categories.indexOfFirst { it.id == id }
        val neighbour = neighbourOf(categories, id, step) ?: return null
        return categories.toMutableList().apply {
            this[index] = categories[neighbour]
            this[neighbour] = categories[index]
        }
    }

    fun deleted(categories: List<VerbaChatCategory>, id: String): List<VerbaChatCategory>? =
        categories.takeIf { list -> list.any { it.id == id } }?.filterNot { it.id == id }

    fun withChatIn(categories: List<VerbaChatCategory>, chatKey: String, categoryId: String?): List<VerbaChatCategory>? {
        val current = categories.firstOrNull { chatKey in it.items }?.id
        if (current == categoryId || (categoryId != null && categories.none { it.id == categoryId })) {
            return null
        }
        return withoutChat(categories, chatKey).map { if (it.id == categoryId) it.copy(items = it.items + chatKey) else it }
    }

    private fun withoutChat(categories: List<VerbaChatCategory>, chatKey: String?): List<VerbaChatCategory> =
        if (chatKey == null) categories else categories.map { category -> category.copy(items = category.items.filterNot { it == chatKey }) }

    private fun neighbourOf(categories: List<VerbaChatCategory>, id: String, step: Int): Int? {
        val index = categories.indexOfFirst { it.id == id }
        if (index < 0) {
            return null
        }
        var neighbour = index + step
        while (neighbour in categories.indices && categories[neighbour].section != categories[index].section) {
            neighbour += step
        }
        return neighbour.takeIf { it in categories.indices }
    }
}

object VerbaCategoryKeys {
    fun of(conversation: VerbaConversation, starred: Set<String>): String? =
        conversation.starKey.takeIf { conversation.team == null && !conversation.isAlertsFeed && it !in starred }

    fun of(channel: VerbaSlackChannel, starred: Set<String>): String? =
        channel.starKey.takeIf { !channel.isNotes && it !in starred }

    fun canCategorise(conversation: VerbaConversation): Boolean = conversation.team == null && !conversation.isAlertsFeed

    fun canCategorise(channel: VerbaSlackChannel): Boolean = !channel.isNotes
}

data class VerbaReadAllPlan(
    val conversationUlids: List<String> = emptyList(),
    val slackChannelIds: List<Long> = emptyList(),
    val isEveryDeskAtOnce: Boolean = false,
    val alsoOneByOne: List<Long> = emptyList(),
) {
    val isEmpty: Boolean get() = conversationUlids.isEmpty() && slackChannelIds.isEmpty()

    val oneByOne: List<Long> get() = if (isEveryDeskAtOnce) alsoOneByOne else slackChannelIds
}

object VerbaReadAll {
    fun hasSomethingUnread(section: String, hub: VerbaHubState): Boolean {
        val plan = planFor(section, hub)
        val quietIds = (hub.desks.everyChannel + hub.desks.directs).filter(hub::isQuiet).map { it.id }.toSet()
        return plan.conversationUlids.isNotEmpty() || plan.slackChannelIds.any { it !in quietIds }
    }

    fun planFor(section: String, hub: VerbaHubState): VerbaReadAllPlan {
        return when (section) {
            VerbaSections.OPS -> VerbaReadAllPlan(conversationUlids = hub.opsConversations.filter { it.isUnread }.map { it.ulid })
            VerbaSections.VERBS -> VerbaReadAllPlan(
                conversationUlids = hub.verbConversations.filter { it.isUnread }.map { it.ulid },
                slackChannelIds = hub.desks.directs.filter { it.isUnread }.map { it.id },
            )
            VerbaSections.DESKS -> {
                val unreadDesks = hub.desks.everyChannel.filter { it.isUnread }
                VerbaReadAllPlan(
                    conversationUlids = hub.deskConversations.filter { it.isUnread }.map { it.ulid },
                    slackChannelIds = unreadDesks.map { it.id },
                    isEveryDeskAtOnce = unreadDesks.count { !it.isPrivate } > 1,
                    alsoOneByOne = unreadDesks.filter { it.isPrivate }.map { it.id },
                )
            }
            else -> VerbaReadAllPlan()
        }
    }

    fun keysOf(plan: VerbaReadAllPlan): Set<String> =
        (plan.conversationUlids.map(VerbaChatKeys::conversation) + plan.slackChannelIds.map(VerbaChatKeys::slack)).toSet()

    fun applied(hub: VerbaHubState, plan: VerbaReadAllPlan): VerbaHubState = VerbaReading.read(hub, keysOf(plan))
}

object VerbaUnreadRules {
    fun canMarkUnread(message: VerbaMessage, myId: Long): Boolean = message.id > 0 && message.userId != myId

    fun canMarkUnread(message: VerbaSlackMessage, myId: Long): Boolean =
        message.ts.isNotBlank() && !message.isSystem && !message.isDeleted && !VerbaSlackRules.isMine(message, myId)
}
