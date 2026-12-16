type Participant = { id: number, avatar?: unknown }
type Conversation = { type?: string, participants?: Participant[] } | null | undefined

export const conversationAvatar = (conversation: Conversation, myId: number | undefined) => {
    if (conversation?.type === "group") {
        return null
    }

    return (conversation?.participants ?? []).find((participant) => participant.id !== myId)?.avatar ?? null
}
