import { readFileSync } from "node:fs"

const root = new URL("../", import.meta.url)
const version = JSON.parse(readFileSync(new URL("src-tauri/tauri.conf.json", root), "utf8")).version
const entries = JSON.parse(readFileSync(new URL("whats-new.json", root), "utf8"))
const TONES = ["accent", "green", "amber", "sky", "pink", "red"]
const EMOJI = /[\p{Extended_Pictographic}\u{1F1E6}-\u{1F1FF}\u{FE0F}\u{200D}]/u
const problems = []

if (!Array.isArray(entries) || entries.length === 0) {
    problems.push("whats-new.json must be a list with at least one entry.")
}

const list = Array.isArray(entries) ? entries : []
const versions = list.map((entry) => entry?.version)

if (versions[0] !== version) {
    problems.push(`The first entry in whats-new.json must be for version ${version} (tauri.conf.json). Write what changed in this release before building it.`)
}

if (new Set(versions).size !== versions.length) {
    problems.push("Each version may appear only once in whats-new.json.")
}

list.forEach((entry, index) => {
    const where = `Entry ${index + 1} (${entry?.version ?? "no version"})`
    if (!/^\d+\.\d+\.\d+$/.test(entry?.version ?? "")) {
        problems.push(`${where}: version must look like 1.2.3.`)
    }
    if (!/^\d{4}-\d{2}-\d{2}$/.test(entry?.date ?? "")) {
        problems.push(`${where}: date must look like 2026-12-07.`)
    }
    if (!entry?.title?.trim()) {
        problems.push(`${where}: needs a title.`)
    }
    if (!Array.isArray(entry?.sections) || entry.sections.length === 0) {
        problems.push(`${where}: needs at least one section.`)
    }
    for (const section of entry?.sections ?? []) {
        if (!section?.heading?.trim()) {
            problems.push(`${where}: every section needs a heading.`)
        }
        if (section?.tone && !TONES.includes(section.tone)) {
            problems.push(`${where}: tone "${section.tone}" is not one of ${TONES.join(", ")}.`)
        }
        if (!Array.isArray(section?.items) || section.items.length === 0) {
            problems.push(`${where}: section "${section?.heading}" needs at least one item.`)
        }
        for (const item of section?.items ?? []) {
            if (!item?.lead?.trim() && !item?.text?.trim()) {
                problems.push(`${where}: an item in "${section?.heading}" is empty.`)
            }
        }
    }
    const text = JSON.stringify(entry)
    if (EMOJI.test(text)) {
        problems.push(`${where}: What's new never uses emoji. Remove: ${[...text.matchAll(new RegExp(EMOJI.source, "gu"))].map((match) => match[0]).join(" ")}`)
    }
})

if (problems.length) {
    console.error("What's new is not ready:\n- " + problems.join("\n- "))
    process.exit(1)
}

console.log(`What's new is ready for Verba ${version}.`)
