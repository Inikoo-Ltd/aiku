interface ThemeBase {
    background: string
    accent: string
    isDark: boolean
}

const themes: Record<string, ThemeBase> = {
    classic: { background: "#3f0e40", accent: "#ffffff", isDark: true },
    light: { background: "#ffffff", accent: "#4f46e5", isDark: false },
    sky: { background: "#eef6fb", accent: "#2563eb", isDark: false },
    blush: { background: "#fdf2f6", accent: "#db2777", isDark: false },
    sand: { background: "#faf6ee", accent: "#b45309", isDark: false },
    mint: { background: "#effaf4", accent: "#059669", isDark: false },
    dracula: { background: "#282a36", accent: "#bd93f9", isDark: true },
    nord: { background: "#2e3440", accent: "#88c0d0", isDark: true },
    gruvbox: { background: "#282828", accent: "#d3869b", isDark: true },
    monokai: { background: "#272822", accent: "#ae81ff", isDark: true },
    onedark: { background: "#282c34", accent: "#c678dd", isDark: true },
    solarized: { background: "#002b36", accent: "#6c71c4", isDark: true },
    midnight: { background: "#000000", accent: "#4a90e2", isDark: true },
}

const REMEMBERED_THEME = "verba.sidebar-theme"

export function applyRememberedSidebarTheme() {
    const remembered = localStorage.getItem(REMEMBERED_THEME)
    if (remembered) {
        applySidebarTheme(remembered)
    }
}

export const forgetRememberedSidebarTheme = () => localStorage.removeItem(REMEMBERED_THEME)

export function applySidebarTheme(themeName: string) {
    localStorage.setItem(REMEMBERED_THEME, themeName)
    const isClassic = !themes[themeName] || themeName === "classic"
    const { background, accent, isDark } = themes[themeName] ?? themes.classic
    const variables: Record<string, string> = {
        "--desk-rail": isClassic ? "#2b0a2c" : isDark ? background : `color-mix(in srgb, ${background} 88%, #111827)`,
        "--desk-sidebar": isClassic ? "#3f0e40" : isDark ? `color-mix(in srgb, ${background} 92%, #ffffff)` : `color-mix(in srgb, ${background} 96%, #111827)`,
        "--desk-text": isDark ? "rgba(255, 255, 255, 0.72)" : "#4b5563",
        "--desk-strong": isDark ? "#ffffff" : "#111827",
        "--desk-chip": isDark ? "rgba(255, 255, 255, 0.1)" : "rgba(17, 24, 39, 0.06)",
        "--desk-chip-strong": isDark ? "rgba(255, 255, 255, 0.22)" : "rgba(17, 24, 39, 0.18)",
        "--desk-hover":isDark ? "rgba(255, 255, 255, 0.08)" : "rgba(17, 24, 39, 0.05)",
        "--desk-border": isDark ? "rgba(255, 255, 255, 0.12)" : "#e5e7eb",
        "--desk-active": isClassic ? "rgba(255, 255, 255, 0.92)" : accent,
        "--desk-active-text": isClassic ? "#39063a" : isDark ? background : "#ffffff",
        "--desk-accent": isClassic ? "#7c5cff" : accent,
        "--desk-own-bubble": isClassic ? "color-mix(in srgb, #ffffff 86%, #3f0e40)" : `color-mix(in srgb, #ffffff 80%, ${accent})`,
    }
    Object.entries(variables).forEach(([name, value]) => document.documentElement.style.setProperty(name, value))
}
