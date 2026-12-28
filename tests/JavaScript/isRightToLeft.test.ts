import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { test } from "node:test"
import { isRightToLeft, leftToRightBlockStyle, leftToRightText } from "../../resources/js/Composables/isRightToLeft.ts"

test("the browser and the server agree on which languages are right to left", () => {
    const list = readFileSync("app/Helpers/WebsiteLanguage.php", "utf8").match(/RIGHT_TO_LEFT_LOCALES = \[([^\]]*)\]/)?.[1] ?? ""
    const serverLocales = [...list.matchAll(/'([^']+)'/g)].map(([, code]) => code)
    const activeCodes = ["en", "es", "fr", "zh-Hant", "ar", "he", "ur", "hi", "bn"]

    assert.ok(serverLocales.length > 0)
    assert.ok(serverLocales.every(isRightToLeft))
    assert.deepEqual(activeCodes.filter(isRightToLeft).sort(), [...serverLocales].sort())
})

test("the reading-order helpers change nothing on a left-to-right page and keep Latin data in order on a right-to-left one", () => {
    const page = (dir: string | undefined) => {
        if (dir === undefined) {
            delete (globalThis as Record<string, unknown>).document
        } else {
            (globalThis as Record<string, unknown>).document = { documentElement: { dir } }
        }
    }

    for (const dir of [undefined, "", "ltr"]) {
        page(dir)
        assert.equal(leftToRightText("1 Sample Street"), "1 Sample Street")
        assert.equal(leftToRightText(""), "")
        assert.equal(leftToRightBlockStyle(), undefined)
    }

    page("rtl")
    assert.equal(leftToRightText("1 Sample Street"), "\u200E1 Sample Street\u200E")
    assert.equal(leftToRightText(""), "")
    assert.deepEqual(leftToRightBlockStyle(), { direction: "ltr", textAlign: "right" })

    page(undefined)
})

test("the side panel reserves its room on the side the panel is on", () => {
    const source = readFileSync("resources/js/Iris/Composables/useSidePanel.ts", "utf8")

    assert.match(source, /document\.body\.style\.paddingInlineEnd = /)
    assert.doesNotMatch(source, /document\.body\.style\.padding(Right|Left)/)
})

test("a customer page block that writes saved left and right styles into its own stylesheet reads them as saved", () => {
    const customerPageBlocks = (folder: string): string[] => readdirSync(folder, { withFileTypes: true }).flatMap((entry) => {
        const path = `${folder}/${entry.name}`

        return entry.isDirectory() ? customerPageBlocks(path) : path.endsWith(".vue") ? [path] : []
    })

    const mirroredByTheBuild = customerPageBlocks("resources/js/Iris").flatMap((path) => {
        const source = readFileSync(path, "utf8")
        const names = [...source.matchAll(/v-bind\(\s*['"]([A-Za-z_]+)\?*\.[A-Za-z]*(?:Left|Right)/g)].map(([, name]) => name)

        return [...new Set(names)].map((name) => ({ path, name, source }))
    })

    assert.ok(mirroredByTheBuild.length >= 4)

    for (const { path, name, source } of mirroredByTheBuild) {
        const assignments = [...source.matchAll(new RegExp(`${name}(?:\\.value)? = (?:ref\\()?\\s*(\\w+)\\(`, "g"))].map(([, call]) => call)

        assert.ok(assignments.length > 0, `${path}: ${name} is never assigned`)
        assert.deepEqual([...new Set(assignments)], ["getStoredStyles"], `${path}: ${name} would be mirrored twice on a right-to-left page`)
    }
})

test("only the web shop and customer area apps switch the mirroring of saved block styles on, from the language of the page", () => {
    for (const entry of ["app-iris.js", "ssr-iris.js", "app-retina.js", "ssr-retina.js"]) {
        assert.match(readFileSync(`resources/js/${entry}`, "utf8"), /mirrorBlockStylesFor\(app, props\.initialPage\.props\.iris\?\.locale\)/, entry)
    }
    for (const entry of ["app-grp.js", "app-pupil.js", "app-aiku-public.js", "chat-widget.ts"]) {
        assert.doesNotMatch(readFileSync(`resources/js/${entry}`, "utf8"), /mirrorBlockStylesFor/, entry)
    }
})
