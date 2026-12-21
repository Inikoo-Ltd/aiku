export const MENTION_MARK = String.fromCharCode(0xe000)

const EVERYONE_CONFIRM_ABOVE = 6

export const notifiesEveryone = (text: string) => ["here", "channel"].some((code) => text.includes(`${MENTION_MARK}!${code}${MENTION_MARK}`))

export const needsEveryoneConfirm = (text: string, memberCount: number | null | undefined) => notifiesEveryone(text) && (!memberCount || memberCount > EVERYONE_CONFIRM_ABOVE)

export class EveryoneConfirmNeeded extends Error {}
