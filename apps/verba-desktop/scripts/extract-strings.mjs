import { readdirSync, readFileSync, statSync, writeFileSync } from "node:fs"
import { join } from "node:path"

const root = new URL("../", import.meta.url)
const source = new URL("src/", root).pathname.replace(/^\/([A-Za-z]:)/, "$1")
const localesDir = new URL("src/i18n/locales/", root)

const STRING = String.raw`(?:"((?:[^"\\]|\\.)*)"|'((?:[^'\\]|\\.)*)')`
const SINGLE = new RegExp(String.raw`(?<![\w.$])(?:t|phrase)\(\s*${STRING}`, "g")
const PLURAL = new RegExp(String.raw`(?<![\w.$])tp\(\s*${STRING}\s*,\s*${STRING}`, "g")

const files = []
const walk = (dir) => {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name)
        if (statSync(path).isDirectory()) {
            walk(path)
        } else if (/\.(ts|vue)$/.test(name)) {
            files.push(path)
        }
    }
}
walk(source)

const unescape = (double, single) => (double !== undefined ? JSON.parse(`"${double}"`) : single.replace(/\\'/g, "'").replace(/\\\\/g, "\\"))
const singles = new Set()
const plurals = new Map()

for (const file of files) {
    const code = readFileSync(file, "utf8")
    for (const match of code.matchAll(PLURAL)) {
        const one = unescape(match[1], match[2])
        const other = unescape(match[3], match[4])
        plurals.set(other, { one, other })
    }
    for (const match of code.matchAll(SINGLE)) {
        singles.add(unescape(match[1], match[2]))
    }
}
for (const key of plurals.keys()) {
    singles.delete(key)
}

const english = {}
for (const key of [...singles].sort((a, b) => a.localeCompare(b))) {
    english[key] = key
}
for (const [key, forms] of [...plurals].sort(([a], [b]) => a.localeCompare(b))) {
    english[key] = forms
}

writeFileSync(new URL("en.json", localesDir), JSON.stringify(english, null, 4) + "\n")

const report = []
for (const name of readdirSync(localesDir)) {
    if (!name.endsWith(".json") || name === "en.json") {
        continue
    }
    const translated = JSON.parse(readFileSync(new URL(name, localesDir), "utf8"))
    const missing = Object.keys(english).filter((key) => !(key in translated))
    const unused = Object.keys(translated).filter((key) => !(key in english))
    report.push(`${name}: ${missing.length} missing, ${unused.length} unused`)
}

console.log(`${singles.size} texts and ${plurals.size} plurals in ${files.length} files.`)
if (report.length) {
    console.log(report.join("\n"))
}
