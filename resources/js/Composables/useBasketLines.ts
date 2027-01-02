import { onBeforeUnmount, reactive } from "vue"
import { router } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { queueBasketVisit } from "@/Composables/queueBasketVisit"
import { routeType } from "@/types/route"

export interface BasketLine {
	id: number
	quantity_ordered: number | string
	updateRoute: routeType
	deleteRoute: routeType
}

type LineState = "loading" | "success" | "error" | "removing"

interface BasketLineHooks<Line> {
	onQuantitySaved?: (line: Line, change: number) => void
	onRemoved?: (line: Line) => void
}

export const useBasketLines = <Line extends BasketLine>(refreshedProps: string[], hooks: BasketLineHooks<Line> = {}) => {
	const states = reactive<Record<number, LineState | undefined>>({})
	const errors = reactive<Record<number, string>>({})
	const resets = reactive<Record<number, number>>({})
	const saving = new Map<number, number>()
	const waiting = new Map<number, { value: number, previous: number, sendAt: number }>()
	let hasLeft = false

	const enqueue = (visit: (finished: (failed?: boolean) => void) => void, millisecondsLeft?: () => number) => {
		queueBasketVisit((finished) => hasLeft ? finished() : visit(finished), millisecondsLeft)
	}

	const settle = (line: Line, state: LineState) => {
		states[line.id] = state
		setTimeout(() => {
			if (states[line.id] === state) {
				delete states[line.id]
			}
		}, 3000)
	}

	const showSavedQuantity = (line: Line) => {
		resets[line.id] = (resets[line.id] ?? 0) + 1
	}

	const fail = (line: Line, message: string) => {
		const change = waiting.get(line.id)

		if (change) {
			change.previous = Number(line.quantity_ordered)
		}

		errors[line.id] = message
		showSavedQuantity(line)
		settle(line, "error")
	}

	const visitOptions = (line: Line, state: LineState, fallbackMessage: string, finished: (failed?: boolean) => void) => {
		let mustRefresh = false
		let hasFailed = false

		const failAndRefresh = (message: string) => {
			hasFailed = true
			mustRefresh = true
			fail(line, message)
		}

		return {
			preserveScroll: true,
			onStart: () => {
				states[line.id] = state
				delete errors[line.id]
			},
			onError: (refusal: Record<string, string>) => {
				hasFailed = true
				fail(line, Object.values(refusal)[0] || fallbackMessage)
			},
			onNetworkError: () => {
				failAndRefresh(ctrans("Could not reach the server. Check your connection and try again."))

				return false
			},
			onHttpException: () => {
				failAndRefresh(fallbackMessage)

				return false
			},
			onCancel: () => failAndRefresh(ctrans("Could not reach the server. Check your connection and try again.")),
			onFinish: () => {
				saving.delete(line.id)

				if (!mustRefresh || hasLeft) {
					finished(hasFailed)
					return
				}

				router.reload({ only: refreshedProps, onNetworkError: () => false, onHttpException: () => false, onFinish: () => finished(hasFailed) })
			},
		}
	}

	const save = (line: Line, finished: (failed?: boolean) => void) => {
		const change = waiting.get(line.id)
		waiting.delete(line.id)

		if (!change || change.value === change.previous) {
			finished()
			return
		}

		const { value, previous } = change
		saving.set(line.id, value)
		router.patch(route(line.updateRoute.name, line.updateRoute.parameters), { quantity_ordered: value }, {
			...visitOptions(line, "loading", ctrans("Failed to update product quantity in basket"), finished),
			only: refreshedProps,
			onSuccess: () => {
				settle(line, "success")
				hooks.onQuantitySaved?.(line, value - previous)
			},
		})
	}

	const changeQuantity = (line: Line, value: number) => {
		const saved = Number(line.quantity_ordered)

		if (value === saving.get(line.id) && value === saved) {
			return
		}

		const previous = saving.get(line.id) ?? saved

		if (!Number.isFinite(value) || value < 0 || value === previous) {
			waiting.delete(line.id)
			return
		}

		const isQueued = waiting.has(line.id)
		waiting.set(line.id, { value, previous, sendAt: Date.now() + 500 })

		if (!isQueued) {
			enqueue((finished) => save(line, finished), () => hasLeft ? 0 : (waiting.get(line.id)?.sendAt ?? 0) - Date.now())
		}
	}

	const removeLine = (line: Line) => {
		waiting.delete(line.id)
		states[line.id] = "removing"
		enqueue((finished) => {
			router.delete(route(line.deleteRoute.name, line.deleteRoute.parameters), {
				...visitOptions(line, "removing", ctrans("Failed to remove item"), finished),
				onSuccess: () => {
					delete states[line.id]
					hooks.onRemoved?.(line)
				},
			})
		})
	}

	onBeforeUnmount(() => {
		hasLeft = true
	})

	return {
		changeQuantity,
		removeLine,
		errorOf: (line: Line): string | undefined => errors[line.id],
		stateOf: (line: Line): LineState | undefined => states[line.id],
		isSaving: (line: Line): boolean => states[line.id] === "loading",
		isRemoving: (line: Line): boolean => states[line.id] === "removing",
		quantityFieldKey: (line: Line): string => `${line.id}-${resets[line.id] ?? 0}`,
	}
}
