const storageKey = "stock-delivery-agent-job-warning"
const quietHours = 4

export const takeAgentJobWarning = (warning?: string | null): string | undefined => {
	if (!warning || Date.now() - Number(localStorage.getItem(storageKey) ?? 0) < quietHours * 60 * 60 * 1000) {
		return undefined
	}
	localStorage.setItem(storageKey, String(Date.now()))

	return warning
}
