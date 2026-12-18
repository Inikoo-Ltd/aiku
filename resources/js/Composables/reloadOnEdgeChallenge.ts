import type { Router } from "@inertiajs/core"

/**
 * Cloudflare answers some requests (the login page) with a browser check. When that answer comes to
 * an Inertia request, for example the redirect to the login page after logging out, Inertia shows it
 * in its error window, where the check cannot run and the window stays white. A full page load lets
 * the browser pass the check and land where the request was going.
 */
export function reloadOnEdgeChallenge(router: Router): void {
	router.on("httpException", (event) => {
		if (event.detail.response.headers?.["cf-mitigated"] !== "challenge") {
			return
		}

		event.preventDefault()
		window.location.reload()
	})
}
