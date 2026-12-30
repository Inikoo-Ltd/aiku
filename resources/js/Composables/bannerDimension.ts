export const fixedBannerHeight = (height?: string | null): string | null => {
	const trimmed = String(height ?? "").trim()

	return trimmed === "" || trimmed.endsWith("%") ? null : trimmed
}

export const limitPercentHeight = (value: number | null, unit?: string | null, maxPercent?: number): number | null => {
	if (value === null || maxPercent === undefined || (unit ?? "%") !== "%") {
		return value
	}

	return Math.min(value, maxPercent)
}
