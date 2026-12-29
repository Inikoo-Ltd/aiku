export type BadgedConversation = {
    type: string
    name?: string | null
    context_type?: string | null
    is_alerts_feed?: boolean
    team?: unknown
    is_muted?: boolean
    my_left_at?: string | null
    unread_count: number
    has_mention: boolean
    badge_count?: number | null
    mention_count?: number | null
}

export const isWorkThread = (conversation: Pick<BadgedConversation, "context_type">) => !!conversation.context_type

/** A chat with people: every message in it counts in the unread number, elsewhere only the ones that mention you (verba-platforms.md, L17). */
export const countsEveryMessage = (conversation: BadgedConversation) =>
    !isWorkThread(conversation) && !conversation.is_alerts_feed && !conversation.team && !(conversation.type === "group" && !!conversation.name?.trim())

export const mentionsOf = (conversation: Pick<BadgedConversation, "mention_count" | "has_mention">) =>
    Math.max(conversation.mention_count ?? 0, Number(!!conversation.has_mention))

export const badgeOf = (conversation: BadgedConversation) => {
    if (conversation.is_muted || conversation.my_left_at || !conversation.unread_count) return 0
    return conversation.badge_count ?? (countsEveryMessage(conversation) ? conversation.unread_count : mentionsOf(conversation))
}

/** aiku counts a muted chat as 0 in badge_count, so once the mute changes the number is worked out here again from its unread messages and mentions. */
export const applyMute = (conversation: BadgedConversation, isMuted: boolean) => {
    conversation.is_muted = isMuted
    conversation.badge_count = null
}

export const loudUnread = (unread: number | undefined, isMuted: boolean | undefined) => (isMuted ? 0 : unread ?? 0)
