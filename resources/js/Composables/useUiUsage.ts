import { router } from "@inertiajs/vue3"

const IDLE_CAP_MS = 60_000
const FLUSH_ON_NAVIGATE_AFTER_MS = 60_000
const FLUSH_WHILE_WORKING_AFTER_MS = 120_000
const VALID_ROUTE = /^[A-Za-z0-9_.\-]{1,150}$/
const VALID_ELEMENT = /^[A-Za-z0-9_.:\-]{1,160}$/

export const actionTrack = (action?: { route?: { name?: string }; key?: string }): string | undefined => {
	const key = action?.route?.name ?? action?.key
	return key ? `action:${key}` : undefined
}

let isStarted = false
let currentRoute = ""
let currentPath = ""
let activeMs = 0
let lastInteractionAt = 0
let lastFlushAt = Date.now()
const pages = new Map<string, { views: number; ms: number }>()
const clicks = new Map<string, number>()
const appearances = new Map<string, number>()

const pageOf = (routeName: string) => {
	let page = pages.get(routeName)
	if (!page) {
		page = { views: 0, ms: 0 }
		pages.set(routeName, page)
	}
	return page
}

const stamp = () => {
	const now = Date.now()
	if (lastInteractionAt) {
		const ms = Math.min(now - lastInteractionAt, IDLE_CAP_MS)
		activeMs += ms
		const { dataset, classList } = document.documentElement
		if (dataset.appearance) {
			const key = `${dataset.appearance} ${classList.contains("dark") ? "dark" : "light"}`
			appearances.set(key, (appearances.get(key) ?? 0) + ms)
		}
	}
	lastInteractionAt = now
	if (now - lastFlushAt > FLUSH_WHILE_WORKING_AFTER_MS) {
		flush()
	}
}

const settle = () => {
	if (activeMs && VALID_ROUTE.test(currentRoute)) {
		pageOf(currentRoute).ms += activeMs
	}
	activeMs = 0
}

const elementKey = (target: Element): string | undefined => {
	const track = target.closest<HTMLElement>("[data-track]")?.dataset.track
	if (track) {
		return track
	}
	const rail = target.closest<HTMLElement>("[data-rail]")?.dataset.rail
	if (rail) {
		return `rail:${rail}`
	}
	const aura = target.closest<HTMLElement>("[data-aura]")?.dataset.aura
	return aura ? `aura:${aura}` : undefined
}

const onClick = (event: MouseEvent) => {
	stamp()
	if (!(event.target instanceof Element) || !VALID_ROUTE.test(currentRoute)) {
		return
	}
	const element = elementKey(event.target)
	if (element && VALID_ELEMENT.test(element)) {
		const key = `${currentRoute}\u0000${element}`
		clicks.set(key, (clicks.get(key) ?? 0) + 1)
	}
}

const countView = () => {
	currentRoute = route().current() || ""
	currentPath = location.pathname
	if (VALID_ROUTE.test(currentRoute)) {
		pageOf(currentRoute).views++
	}
}

function flush() {
	settle()
	lastFlushAt = Date.now()
	if (!pages.size && !clicks.size) {
		return
	}

	// ponytail: 50 pages and 200 clicks per send, the server's ceiling; beyond that a send drops the rest
	const body = {
		pages: [...pages]
			.map(([routeName, page]) => ({ route: routeName, views: Math.min(page.views, 500), seconds: Math.min(Math.round(page.ms / 1000), 7200) }))
			.filter((page) => page.views || page.seconds)
			.slice(0, 50),
		clicks: [...clicks].slice(0, 200).map(([key, count]) => {
			const [routeName, element] = key.split("\u0000")
			return { route: routeName, element, clicks: Math.min(count, 2000) }
		}),
		appearances: [...appearances]
			.map(([key, ms]) => {
				const [choice, shown] = key.split(" ")
				return { choice, shown, seconds: Math.min(Math.round(ms / 1000), 7200) }
			})
			.filter(({ seconds }) => seconds),
	}
	pages.clear()
	clicks.clear()
	appearances.clear()

	const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? "")
	fetch(route("grp.models.profile.ui-usage"), {
		method: "POST",
		keepalive: true,
		headers: { "Content-Type": "application/json", Accept: "application/json", "X-XSRF-TOKEN": token, "X-Background-Request": "1" },
		body: JSON.stringify(body),
	}).catch(() => {})
}

/** Active seconds per page, clicks per named element and active seconds in light and dark, kept in memory and sent when the tab is hidden or left. */
export const startUiUsage = () => {
	if (isStarted || typeof window === "undefined") {
		return
	}
	isStarted = true

	countView()
	lastInteractionAt = document.visibilityState === "visible" ? Date.now() : 0

	const listening = { capture: true, passive: true }
	document.addEventListener("click", onClick, listening)
	document.addEventListener("keydown", stamp, listening)
	document.addEventListener("wheel", stamp, listening)
	document.addEventListener("touchmove", stamp, listening)

	document.addEventListener("visibilitychange", () => {
		if (document.visibilityState === "hidden") {
			stamp()
			lastInteractionAt = 0
			flush()
		} else {
			lastInteractionAt = Date.now()
		}
	})
	addEventListener("pagehide", flush)

	router.on("before", (event) => {
		if (event.detail.visit.url.href === route("grp.logout")) {
			flush()
		}
	})

	router.on("navigate", () => {
		if (location.pathname === currentPath) {
			return
		}
		settle()
		countView()
		if (Date.now() - lastFlushAt > FLUSH_ON_NAVIGATE_AFTER_MS) {
			flush()
		}
	})
}
