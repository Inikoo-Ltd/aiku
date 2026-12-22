/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

const UNATTENDED_AFTER_MS = 30_000

let lastUserInputAt = 0

export const noteUserInput = (): void => {
	lastUserInputAt = Date.now()
}

/**
 * A request with no hand on the mouse or keyboard for this long came from a timer, a live event or a tab closing
 * or reloading itself, not a person: this header tells the server not to count it as the person being there. A page
 * that has just loaded has seen no input yet. axios and Inertia get it from app-grp.js; a raw fetch spreads it into
 * its own headers, and sendBeacon cannot carry a header, so a request sent on leaving is a fetch with keepalive.
 */
export const unattendedHeaders = (): Record<string, string> =>
	Date.now() - lastUserInputAt > UNATTENDED_AFTER_MS ? { "X-Background-Request": "1" } : {}
