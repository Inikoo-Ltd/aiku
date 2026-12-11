import { t } from "../i18n"
import { allDesks } from "./verba"

export function channelLabelOf(node: { [key: string]: any }): string {
    const known = node.channel_name ?? node.name
    if (known) {
        return known
    }
    const ownDesk = typeof node.id === "string" ? allDesks.value.find((desk) => desk.slack_id === node.id) : undefined
    if (ownDesk?.name) {
        return ownDesk.name
    }
    return node.is_private ? t("private channel") : t("unknown")
}
