import { router } from "@inertiajs/vue3"
import { ref } from "vue"

type QueuedVisit = (finished: (failed?: boolean) => void) => void

const SECONDS_TO_ANSWER = 20

export const isBasketSaving = ref(false)

let lastVisit: Promise<void> = Promise.resolve()
let unfinishedVisits = 0
let failures = 0
let isSending = false
let latestPageChange: unknown = null
let isHoldingOtherVisits = false

const holdOtherVisits = () => {
	isHoldingOtherVisits = true

	router.on("before", (event) => {
		const visit = event.detail.visit

		if (!unfinishedVisits || isSending || visit.async || visit.prefetch) {
			return
		}

		event.preventDefault()

		const isPageChange = visit.method === "get" && !visit.only.length && !visit.except.length
		const failuresBefore = failures

		if (isPageChange) {
			latestPageChange = visit
		}

		enqueue((finished) => {
			if (isPageChange && (latestPageChange !== visit || failures !== failuresBefore)) {
				finished()
				return
			}

			let hasStarted = false
			router.visit(visit.url, {
				...visit,
				onBefore: undefined,
				onStart: (pendingVisit) => {
					hasStarted = true
					visit.onStart?.(pendingVisit)
				},
				onFinish: (finishedVisit) => {
					try {
						visit.onFinish?.(finishedVisit)
					} finally {
						finished()
					}
				},
			})

			if (!hasStarted) {
				finished()
			}
		}, false)
	})
}

const waitUntilReady = async (millisecondsLeft: () => number) => {
	while (millisecondsLeft() > 0) {
		await new Promise((resolve) => setTimeout(resolve, millisecondsLeft()))
	}
}

const send = (visit: QueuedVisit, isBasketChange: boolean) => new Promise<void>((resolve, reject) => {
	let isCancelled = false

	const withoutAnswer = setInterval(() => {
		if (isBasketChange && !isCancelled) {
			isCancelled = true
			router.cancelAll({ async: false, prefetch: false })
			return
		}

		finished(isBasketChange)
	}, SECONDS_TO_ANSWER * 1000)

	const finished = (failed = false) => {
		clearInterval(withoutAnswer)
		failures += failed ? 1 : 0
		resolve()
	}

	isSending = true

	try {
		visit(finished)
	} catch (error) {
		clearInterval(withoutAnswer)
		reject(error)
	} finally {
		isSending = false
	}
})

const enqueue = (visit: QueuedVisit, isBasketChange: boolean, millisecondsLeft: () => number = () => 0): void => {
	unfinishedVisits++
	isBasketSaving.value = true
	lastVisit = lastVisit
		.then(() => waitUntilReady(millisecondsLeft))
		.then(() => send(visit, isBasketChange))
		.catch((error) => console.error(error))
		.finally(() => {
			unfinishedVisits--
			isBasketSaving.value = unfinishedVisits > 0
		})
}

export const queueBasketVisit = (visit: QueuedVisit, millisecondsLeft?: () => number): void => {
	if (!isHoldingOtherVisits) {
		holdOtherVisits()
	}

	enqueue(visit, true, millisecondsLeft)
}
