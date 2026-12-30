import { useConfirm } from "@/Composables/useConfirm"
import { ctrans } from "@/Composables/useTrans"

export const SEO_WEBMASTER_CONFIRM_GROUP = "seo-review-webmaster"

export const useSeoWebmasterConfirm = () => {
    const confirm = useConfirm()

    return (needsWebmaster: boolean, send: () => void) => {
        if (!needsWebmaster) {
            send()

            return
        }

        confirm.require({
            group: SEO_WEBMASTER_CONFIRM_GROUP,
            header: ctrans("No webmaster assigned"),
            message: ctrans("Nobody is picked in Assign to, so the task waits in the webmaster department until someone takes it. It is better to assign it to a webmaster. Send it anyway?"),
            rejectProps: { label: ctrans("Choose a webmaster"), severity: "secondary", outlined: true },
            acceptProps: { label: ctrans("Send without webmaster") },
            accept: send,
        })
    }
}
