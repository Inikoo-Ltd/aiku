/*
 * Author Louis Perez
 * Created on 29-12-2026-18h-10m
 * Github: https://github.com/louis-perez
 * Copyright: 2026
 */

import type { Conversation } from "../api/types"
import { t } from "../i18n"
import { isNamedDesk } from "./verba"

const RECORDS_THAT_OPEN_THEIR_CHAT = ["Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote"]

export const canLeave = (conversation: Conversation | null | undefined) => !!conversation?.can_leave && !conversation.my_left_at

export function leaveNoteOf(conversation: Conversation): string {
    if (conversation.context_type) {
        return RECORDS_THAT_OPEN_THEIR_CHAT.includes(conversation.context_type) ? t("You stop getting its messages. Open the chat from the record itself to come back.") : t("You stop getting its messages.")
    }
    if (!isNamedDesk(conversation)) {
        return t("You stop getting its messages. Nobody can add you back.")
    }
    return conversation.is_open || conversation.team ? t("You keep the messages up to now and can join again at any time.") : t("You keep the messages up to now and get back in only if invited again.")
}
