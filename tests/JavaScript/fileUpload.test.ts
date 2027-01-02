import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"
import { addFiles, isAcceptedFile } from "../../resources/js/Composables/fileSelection.ts"

const require = createRequire(import.meta.url)
const compiler = require("@vue/compiler-sfc")
const runtimeUrl = pathToFileURL(require.resolve("@vue/runtime-core/dist/runtime-core.cjs.js")).href
const { createRenderer, h, nextTick } = await import(runtimeUrl).then((module) => module.default)

const compileFileUpload = async () => {
    const folder = mkdtempSync(join(tmpdir(), "file-upload-"))
    const vueUrl = pathToFileURL(join(folder, "vue.mjs")).href
    const domHelpersUrl = pathToFileURL(require.resolve("@vue/runtime-dom")).href
    const names = Object.keys(require("@vue/runtime-core")).filter((name) => /^[A-Za-z_$][\w$]*$/.test(name)).join(", ")
    writeFileSync(join(folder, "vue.mjs"), `import runtime from ${JSON.stringify(runtimeUrl)}\nimport domHelpers from ${JSON.stringify(domHelpersUrl)}\nexport const { ${names} } = runtime\nexport const { withModifiers } = domHelpers\n`)
    const replacements: Record<string, string> = {
        "@fortawesome/vue-fontawesome": "const FontAwesomeIcon = () => null",
        "@fal": "const faPlus = 1",
        "@/Components/Elements/Buttons/Button.vue": "const Button = (props) => _h('button', props, props.label)",
        "@/Composables/useTrans": "const ctrans = (text, values = {}) => Object.entries(values).reduce((result, [name, value]) => result.replace(`:${name}`, value), text)",
        "@/Composables/useUploadLimits": "const formatBytes = (bytes) => `${bytes}B`",
        "@/Composables/fileSelection": `import { addFiles } from ${JSON.stringify(new URL("../../resources/js/Composables/fileSelection.ts", import.meta.url).href)}`,
    }
    const { descriptor } = compiler.parse(readFileSync(new URL("../../resources/js/Components/Pure/FileUpload.vue", import.meta.url), "utf8"))
    let code = compiler.compileScript(descriptor, { id: "FileUpload", inlineTemplate: true }).content
    for (const [source, replacement] of Object.entries(replacements)) {
        code = code.replace(new RegExp(`^import .*["']${source}["'];?$`, "m"), () => replacement)
    }
    code = `import { h as _h } from "vue"\n${code}`.replace(/(from\s*)["']vue["']/g, `$1${JSON.stringify(vueUrl)}`)
    writeFileSync(join(folder, "FileUpload.mts"), code)
    const component = (await import(pathToFileURL(join(folder, "FileUpload.mts")).href)).default
    rmSync(folder, { recursive: true, force: true })

    return component
}

const FileUpload = await compileFileUpload()

type Node = Record<string, any>

const { createApp } = createRenderer({
    createElement: (tag: string): Node => ({ __v_skip: true, tag, props: {}, children: [], clicks: 0, click() { this.clicks++ }, contains: () => false }),
    createText: (text: string) => ({ text }),
    createComment: (comment: string) => ({ comment }),
    insert: (child: Node, parent: Node, anchor?: Node) => {
        child.parent = parent
        const index = anchor ? parent.children.indexOf(anchor) : -1
        parent.children.splice(index < 0 ? parent.children.length : index, 0, child)
    },
    remove: (child: Node) => child.parent?.children.splice(child.parent.children.indexOf(child), 1),
    setElementText: (node: Node, text: string) => { node.children = text ? [{ text, parent: node }] : [] },
    setText: (node: Node, text: string) => { node.text = text },
    parentNode: (node: Node) => node.parent,
    nextSibling: (node: Node) => node.parent?.children[node.parent.children.indexOf(node) + 1] ?? null,
    patchProp: (target: Node, key: string, previous: unknown, next: unknown) => { target.props[key] = next },
})

const findAll = (node: Node, matches: (node: Node) => boolean): Node[] => [
    ...(node.props && matches(node) ? [node] : []),
    ...(node.children ?? []).flatMap((child: Node) => findAll(child, matches)),
]

const textOf = (node: Node): string => node.text ?? (node.children ?? []).map(textOf).join("")

const fileOf = (name: string, type = "", size = 10): File => ({ name, type, size }) as File

const namesOf = (files: File[]) => files.map((file) => file.name)

const mount = (props: Record<string, any>, slots: Record<string, (scope: any) => unknown> = {}) => {
    const events: [string, any][] = []
    let instance: any = null
    const app = createApp({
        render: () => h(FileUpload, {
            onSelect: (event: any) => events.push(["select", event]),
            onRemove: (event: any) => events.push(["remove", event]),
            onUploader: (event: any) => events.push(["uploader", event]),
            ...props,
            ref: (component: any) => { instance = component },
        }, slots),
    })
    const host: Node = { props: {}, children: [] }
    app.mount(host)
    const root = host.children.find((child: Node) => child.tag === "div")
    const input = findAll(root, (node) => node.tag === "input")[0]
    const choose = async (...files: File[]) => {
        const target = { files, value: "chosen" }
        input.props.onChange({ target })
        await nextTick()

        return target
    }
    const drop = async (...files: File[]) => {
        root.props.onDrop({ dataTransfer: { files }, preventDefault: () => undefined, stopPropagation: () => undefined })
        await nextTick()
    }
    const errors = () => findAll(root, (node) => node.props.role === "alert").map(textOf)

    return { events, root, input, choose, drop, errors, exposed: () => instance }
}

test("a file is accepted by extension, by type and by type group, in any case", () => {
    assert.equal(isAcceptedFile(fileOf("INVOICE.PDF"), ".pdf, image/*"), true)
    assert.equal(isAcceptedFile(fileOf("photo.heic", "image/heic"), ".pdf,image/*"), true)
    assert.equal(isAcceptedFile(fileOf("photo.webp", "image/webp"), "image/png,image/webp"), true)
    assert.equal(isAcceptedFile(fileOf("photo.gif", "image/gif"), "image/png,image/webp"), false)
    assert.equal(isAcceptedFile(fileOf("notes.txt", "text/plain"), ".pdf,image/*"), false)
    assert.equal(isAcceptedFile(fileOf("anything.exe"), null), true)
})

test("files are added up to the limit, a repeated file once, and each refusal says why", () => {
    const { files, rejections } = addFiles(
        [fileOf("a.pdf")],
        [fileOf("a.pdf"), fileOf("b.pdf"), fileOf("c.txt"), fileOf("d.pdf", "", 99), fileOf("e.pdf"), fileOf("f.pdf")],
        { accept: ".pdf", maxFileSize: 50, fileLimit: 2 },
    )
    assert.deepEqual(namesOf(files), ["a.pdf", "b.pdf"])
    assert.deepEqual(rejections, [{ reason: "type", name: "c.txt" }, { reason: "size", name: "d.pdf" }, { reason: "limit" }])
})

test("the button opens the file chooser, and a new choice replaces the one before", async () => {
    const upload = mount({ mode: "basic", multiple: true, chooseLabel: "Add photos" })
    const button = findAll(upload.root, (node) => node.tag === "button")[0]
    assert.equal(textOf(button), "Add photos")
    button.props.onClick()
    assert.equal(upload.input.clicks, 1)
    assert.match(textOf(upload.root), /No file chosen/)
    const target = await upload.choose(fileOf("a.jpg"), fileOf("b.jpg"))
    assert.equal(target.value, "")
    assert.match(textOf(upload.root), /2 files/)
    await upload.choose(fileOf("c.jpg"))
    assert.match(textOf(upload.root), /c\.jpg/)
    assert.deepEqual(upload.events.map(([name, event]) => [name, namesOf(event.files)]), [["select", ["a.jpg", "b.jpg"]], ["select", ["c.jpg"]]])
})

test("closing the file chooser without a file keeps the choice", async () => {
    const upload = mount({ mode: "basic" })
    await upload.choose(fileOf("a.jpg"))
    await upload.choose()
    assert.equal(upload.events.length, 1)
    assert.match(textOf(upload.root), /a\.jpg/)
})

test("a refused file is not sent and its error shows, also when the page clears the control on select", async () => {
    const upload: ReturnType<typeof mount> = mount({ mode: "basic", multiple: true, accept: "image/*", maxFileSize: 50, onSelect: () => upload.exposed().clear() })
    await upload.choose(fileOf("a.jpg", "image/jpeg", 99), fileOf("b.txt", "text/plain"))
    assert.deepEqual(upload.errors(), ["a.jpg is too big, the limit is 50B.", "b.txt is not an accepted file type (image/*)."])
    await upload.choose(fileOf("c.jpg", "image/jpeg"))
    assert.deepEqual(upload.errors(), [])
})

test("auto hands the files over at once, and never without a file", async () => {
    const upload = mount({ mode: "basic", auto: true, accept: ".pdf" })
    await upload.choose(fileOf("a.txt"))
    await upload.choose(fileOf("a.pdf"))
    assert.deepEqual(upload.events.filter(([name]) => name === "uploader").map(([, event]) => namesOf(event.files)), [["a.pdf"]])
})

test("dropped files join the ones already there, and a removed file is reported", async () => {
    let scope: any = null
    const upload = mount({ multiple: true, fileLimit: 2 }, { content: (given) => { scope = given; return [] }, empty: () => h("p", "Drop files here") })
    assert.match(textOf(upload.root), /Drop files here/)
    await upload.drop(fileOf("a.pdf"))
    await upload.drop(fileOf("b.pdf"), fileOf("c.pdf"))
    assert.deepEqual(namesOf(scope.files), ["a.pdf", "b.pdf"])
    assert.deepEqual(upload.errors(), ["Only 2 files can be added, the rest were left out."])
    scope.removeFileCallback(0)
    await nextTick()
    const [name, removed] = upload.events.at(-1)!
    assert.deepEqual([name, removed.file.name, namesOf(removed.files)], ["remove", "a.pdf", ["b.pdf"]])
    assert.deepEqual(upload.errors(), [])
    upload.exposed().clear()
    await nextTick()
    assert.match(textOf(upload.root), /Drop files here/)
})

test("a disabled control takes no dropped files, and a single one takes only the first", async () => {
    const disabled = mount({ multiple: true, disabled: true })
    await disabled.drop(fileOf("a.pdf"))
    assert.equal(disabled.events.length, 0)
    const single = mount({})
    await single.drop(fileOf("a.pdf"), fileOf("b.pdf"))
    assert.deepEqual(namesOf(single.events[0][1].files), ["a.pdf"])
})

test("the gallery only calls what its upload tab exposes, so a failed upload clears the chosen file", () => {
    const gallery = (name: string) => readFileSync(new URL(`../../resources/js/Components/Utils/GalleryManagement/${name}.vue`, import.meta.url), "utf8")
    const exposed = /defineExpose\(\{([^}]*)\}\)/.exec(gallery("GalleryUpload"))?.[1].split(",").map((name) => name.trim())
    const called = [...gallery("GalleryManagement").matchAll(/galleryUploadRef\.value\??\.(\w+)/g)].map(([, name]) => name)

    assert.deepEqual(called, ["showUploaded", "clearChosen"])
    assert.deepEqual(called.filter((name) => !exposed?.includes(name)), [])
})
