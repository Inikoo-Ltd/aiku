/*
 * Author: Louis Perez (https://github.com/louis-perez)
 * Created: Wed, 30 Dec 2026
 * Copyright (c) 2026
 */

import { addMinutes, format } from "date-fns"
import { formatInTimeZone, fromZonedTime, toZonedTime } from "date-fns-tz"
import { useFormatTime } from "@/Composables/useFormatTime"

const ISO_WITH_OFFSET = "yyyy-MM-dd'T'HH:mm:ssXXX"

export const workplaceClock = (moment: string | null | undefined, timezone?: string | null, pattern = "HH:mm"): string =>
	moment ? useFormatTime(new Date(moment), { formatTime: pattern, timeZone: timezone || undefined }) : "-"

export const toWorkplaceDate = (moment: string | Date, timezone?: string | null): Date =>
	timezone ? toZonedTime(new Date(moment), timezone) : new Date(moment)

export const workplaceIso = (workplaceDate: Date, timezone?: string | null, minutesLater = 0): string => {
	if (isNaN(workplaceDate.getTime())) return ""

	return timezone
		? formatInTimeZone(addMinutes(fromZonedTime(workplaceDate, timezone), minutesLater), timezone, ISO_WITH_OFFSET)
		: format(addMinutes(workplaceDate, minutesLater), ISO_WITH_OFFSET)
}
