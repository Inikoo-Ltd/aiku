import { inject, provide, ref, type Ref } from "vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"

export type PageMessage = {
	id: number
	severity: "error" | "warn"
	title?: string | null
	text: string
}

const PAGE_MESSAGES = Symbol("pageMessages")
const MAX_MESSAGES = 3
let lastId = 0

const reporterFor = (messages: Ref<PageMessage[]> | null) => {
	const report = (severity: PageMessage["severity"], text?: unknown, title?: string | null) => {
		const body = typeof text === "string" && text.trim() ? text : ctrans("Please try again or contact administrator")

		if (!messages) {
			notify({ title: title ?? ctrans("Something went wrong"), text: body, type: severity })

			return
		}

		messages.value = [
			...messages.value.filter((message) => message.text !== body || message.title !== title),
			{ id: ++lastId, severity, title, text: body },
		].slice(-MAX_MESSAGES)
	}

	return {
		messages,
		reportError: (text?: unknown, title?: string | null) => report("error", text, title),
		reportWarning: (text?: unknown, title?: string | null) => report("warn", text, title),
		dismiss: (id: number) => {
			if (messages) {
				messages.value = messages.value.filter((message) => message.id !== id)
			}
		},
	}
}

export const providePageMessages = () => {
	const messages = ref<PageMessage[]>([])
	provide(PAGE_MESSAGES, messages)

	return reporterFor(messages)
}

export const usePageMessages = () => reporterFor(inject<Ref<PageMessage[]> | null>(PAGE_MESSAGES, null))
