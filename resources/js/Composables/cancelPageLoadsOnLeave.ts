import type { Router } from "@inertiajs/core"

type RouterLeavingPage = { cancelAsyncRequestsFor?: (pageUrl: URL) => void }

export function cancelPageLoadsOnLeave(router: Router): void {
	router.on("before", (event) => {
		const visit = event.detail.visit

		if (visit.async || visit.prefetch || visit.only?.length || visit.except?.length || visit.method !== "get") {
			return
		}

		const pageUrl = new URL(window.location.href)

		if (visit.url.origin === pageUrl.origin && visit.url.pathname === pageUrl.pathname) {
			return
		}

		(router as unknown as RouterLeavingPage).cancelAsyncRequestsFor?.(pageUrl)
	})
}
