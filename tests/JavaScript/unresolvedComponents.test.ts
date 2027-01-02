import assert from "node:assert/strict"
import { globSync, readFileSync } from "node:fs"
import { fileURLToPath } from "node:url"
import test from "node:test"
import { compileScript, compileTemplate, parse } from "vue/compiler-sfc"

const root = fileURLToPath(new URL("../../resources/js/", import.meta.url))
const registeredByPlugins = ["notifications", "VDropdown", "VTooltip"]

const unresolvedComponents = (source: string, filename: string): string[] => {
    const { descriptor } = parse(source, { filename, sourceMap: false })
    if (!descriptor.template) {
        return []
    }

    const usesScript = descriptor.script || descriptor.scriptSetup
    const script = usesScript ? compileScript(descriptor, { id: "test", fs: { fileExists: () => false, readFile: () => undefined } }) : undefined
    const { code, errors } = compileTemplate({
        source: descriptor.template.content,
        filename,
        id: "test",
        compilerOptions: { bindingMetadata: script?.bindings },
    })

    assert.deepEqual(errors, [], filename)

    return [...code.matchAll(/_resolveComponent\("([^"]+)"\)/g)].map(([, name]) => name).filter((name) => !registeredByPlugins.includes(name))
}

test("a component missing from the imports is found, an imported one is not", () => {
    const template = "<template><Missing /><Present /></template>"
    assert.deepEqual(unresolvedComponents(`<script setup lang="ts">import Present from "./Present.vue"</script>${template}`, "Example.vue"), ["Missing"])
})

test("every component used in a template is imported", () => {
    const unresolved = globSync("**/*.vue", { cwd: root }).flatMap((file) =>
        unresolvedComponents(readFileSync(root + file, "utf8"), root + file).map((name) => `${file}: ${name}`),
    )

    assert.deepEqual(unresolved, [])
})
