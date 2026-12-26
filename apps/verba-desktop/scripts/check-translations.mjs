import { readdirSync, readFileSync } from "node:fs"

const localesDir = new URL("../src/i18n/locales/", import.meta.url)
const english = JSON.parse(readFileSync(new URL("en.json", localesDir), "utf8"))
const only = process.argv.slice(2)
const placeholdersOf = (text) => [...String(text).matchAll(/:[a-zA-Z_]+/g)].map((match) => match[0]).sort().join(" ")
const SAME_ALLOWED = /^(:[a-zA-Z_]+(?![a-zA-Z_])|:(?![a-zA-Z_])|[\s·.,()%#+×→←↑↓-]|Verba|aiku|V·Ops|V·Desks?|V·Home|V·Teams|Verbs|GIF|PDF|OK|Ctrl|Alt|Shift|Enter|Esc|Tab|Cmd|\d)+$/u
let failed = false

for (const name of readdirSync(localesDir).sort()) {
    const code = name.replace(/\.json$/, "")
    if (!name.endsWith(".json") || code === "en" || (only.length && !only.includes(code))) {
        continue
    }
    const translated = JSON.parse(readFileSync(new URL(name, localesDir), "utf8"))
    const categories = new Intl.PluralRules(code).resolvedOptions().pluralCategories
    const problems = []
    let untranslated = 0
    for (const [key, source] of Object.entries(english)) {
        const value = translated[key]
        if (value === undefined || value === "") {
            problems.push(`missing: ${key}`)
            continue
        }
        if (typeof source === "object") {
            if (typeof value !== "object") {
                problems.push(`plural needs an object with ${categories.join(", ")}: ${key}`)
                continue
            }
            for (const category of categories) {
                if (!value[category]) {
                    problems.push(`plural "${key}" has no "${category}" form`)
                }
            }
            for (const [category, form] of Object.entries(value)) {
                if (!categories.includes(category)) {
                    problems.push(`plural "${key}" has "${category}", which ${code} does not use`)
                }
                const needsCount = Object.values(source).some((englishForm) => englishForm.includes(":count"))
                if (needsCount && !form.includes(":count") && category !== "one" && category !== "zero" && category !== "two") {
                    problems.push(`plural "${key}" form "${category}" lost :count`)
                }
            }
            continue
        }
        if (typeof value !== "string") {
            problems.push(`should be text: ${key}`)
            continue
        }
        if (placeholdersOf(value) !== placeholdersOf(source)) {
            problems.push(`placeholders differ in "${key}": "${value}"`)
        }
        if (value === source && !SAME_ALLOWED.test(source) && /[a-z]{3}/i.test(source)) {
            untranslated += 1
        }
    }
    for (const key of Object.keys(translated)) {
        if (!(key in english)) {
            problems.push(`not in en.json: ${key}`)
        }
    }
    const total = Object.keys(english).length
    console.log(`${code}: ${total - problems.filter((problem) => problem.startsWith("missing")).length}/${total} present, ${problems.length} problems, ${untranslated} left identical to English`)
    if (problems.length) {
        failed = true
        console.log("  " + problems.slice(0, 40).join("\n  "))
    }
}

process.exit(failed ? 1 : 0)
