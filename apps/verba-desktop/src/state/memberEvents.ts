import type { MemberEvent } from "../api/types"
import { t } from "../i18n"
import { personName } from "./verba"

const nameOf = (userId: number | null | undefined, name: string | null | undefined) => (userId ? personName(userId, name ?? "") : name || t("Someone"))

export function memberEventText(event: MemberEvent): string {
    const name = nameOf(event.user_id, event.name)
    const person = nameOf(event.subject_id, event.subject_name)
    switch (event.kind) {
        case "created": return t(":name created this V·Desk", { name })
        case "invited": return t(":name invited :person", { name, person })
        case "joined": return t(":name joined", { name })
        case "left": return t(":name left", { name })
        case "removed": return t(":name removed :person, who no longer works here", { name, person })
        case "kicked": return t(":name removed :person", { name, person })
        case "opened": return t(":name made this V·Desk open: anyone in aiku can join", { name })
        case "made_private": return t(":name made this V·Desk private", { name })
        case "members_invite": return t(":name let every member invite people", { name })
        case "creator_invites": return t(":name let only the creator invite people", { name })
        case "photo_changed": return t(":name changed the photo of this V·Desk", { name })
        case "photo_removed": return t(":name removed the photo of this V·Desk", { name })
    }
}
