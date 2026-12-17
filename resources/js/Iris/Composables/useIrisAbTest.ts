/*
 * HELP-5338: a page in an A/B test carries ab_test = { id, variant } in its props.
 */

export interface IrisAbTest {
	id: number
	variant: string
}

const COOKIE_DAYS = 120

let trackedTestId: number | null = null

/**
 * The edge picks a random arm for a browser it has not seen; this cookie makes every later request
 * of the tested page ask Cloudflare for the arm the visitor actually saw.
 */
export const rememberAbTestArm = (abTest: IrisAbTest) => {
	document.cookie = `iris_ab_${abTest.id}=${abTest.variant}; path=/; max-age=${COOKIE_DAYS * 86400}; samesite=lax${location.protocol === "https:" ? "; secure" : ""}`
}

/**
 * Counts clicks on links and buttons of each block of the tested page, sent once when the page is
 * hidden or left, so nothing runs on the click itself but a counter.
 */
export const trackAbTestClicks = (abTest: IrisAbTest) => {
	if (trackedTestId === abTest.id) {
		return
	}

	trackedTestId = abTest.id

	const clicks: Record<string, number> = {}
	let isPending = false

	document.addEventListener(
		"click",
		(event) => {
			const target = event.target as Element | null
			if (!target?.closest("a, button, [role='button']")) {
				return
			}

			const block = target.closest("[data-ab-block]")?.getAttribute("data-ab-block")
			if (!block) {
				return
			}

			clicks[block] = (clicks[block] ?? 0) + 1
			isPending = true
		},
		{ capture: true, passive: true }
	)

	const send = () => {
		if (!isPending || document.visibilityState !== "hidden") {
			return
		}

		isPending = false
		const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? "")

		fetch("/analytics/ab-clicks", {
			method: "POST",
			keepalive: true,
			headers: { "Content-Type": "application/json", Accept: "application/json", "X-XSRF-TOKEN": token },
			body: JSON.stringify({ test_id: abTest.id, clicks: { ...clicks } }),
		}).catch(() => {})

		for (const key of Object.keys(clicks)) {
			delete clicks[key]
		}
	}

	addEventListener("visibilitychange", send)
}
