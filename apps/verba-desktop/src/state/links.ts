import { invoke } from "@tauri-apps/api/core"
import { openUrl } from "@tauri-apps/plugin-opener"
import { allDesks, jumpToMessage, jumpToSlackMessage, jumpToSlackReply, openTarget, verba } from "./verba"

export async function openVerbaLink(url: string | null | undefined): Promise<void> {
    if (!url) {
        return
    }
    let parsed: URL
    try {
        parsed = new URL(url, "https://verba.invalid")
    } catch {
        return
    }

    const verbaChat = parsed.pathname.match(/\/vx\/(?:ops\/|groups\/)?c\/([0-9a-z]{26})/i)
    if (verbaChat) {
        await openTarget({ kind: "verba", ulid: verbaChat[1] })
        const messageId = Number(parsed.searchParams.get("message"))
        if (messageId) {
            await jumpToMessage(messageId)
        }
        return
    }

    const desk = parsed.pathname.match(/\/vx\/(?:groups\/|d\/)?slack\/(\d+)/)
    if (desk) {
        const ts = parsed.searchParams.get("ts") ?? parsed.searchParams.get("message") ?? parsed.searchParams.get("around")
        const threadTs = parsed.searchParams.get("thread")
        const replyTs = parsed.searchParams.get("reply")
        if (threadTs && replyTs) {
            await jumpToSlackReply(Number(desk[1]), threadTs, replyTs)
        } else if (ts) {
            await jumpToSlackMessage(Number(desk[1]), ts)
        } else {
            await openTarget({ kind: "slack", id: Number(desk[1]) })
        }
        return
    }

    const slackPermalink = parsed.pathname.match(/\/archives\/([A-Z0-9]+)\/p(\d{10})(\d{6})/)
    if (slackPermalink) {
        const channel = allDesks.value.find((candidate) => candidate.slack_id === slackPermalink[1])
        if (channel) {
            await jumpToSlackMessage(channel.id, `${slackPermalink[2]}.${slackPermalink[3]}`)
            return
        }
    }

    if (/\/vx\/calls/.test(parsed.pathname)) {
        verba.section = "calls"
        return
    }

    void invoke("report_problem", { message: `Activity link not understood, opened in the browser: ${url}` }).catch(() => undefined)
    await openUrl(url)
}
