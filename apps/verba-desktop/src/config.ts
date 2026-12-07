export const apiBaseUrl = (import.meta.env.VITE_AIKU_API_BASE_URL || "https://app.aiku.io").replace(/\/+$/, "")
export const mobileApiUrl = `${apiBaseUrl}/app/api/mobile`
export const appKey: string = import.meta.env.VITE_AIKU_APP_KEY ?? ""
export const appVersion = "0.1.0"
