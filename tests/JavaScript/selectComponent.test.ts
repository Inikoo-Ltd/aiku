import assert from "node:assert/strict"
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { tmpdir } from "node:os"
import { join } from "node:path"
import test from "node:test"
import { pathToFileURL } from "node:url"

const require = createRequire(import.meta.url)
const compiler = require("@vue/compiler-sfc")
const runtimeUrl = pathToFileURL(require.resolve("@vue/runtime-core/dist/runtime-core.cjs.js")).href
const { createRenderer, h, nextTick, ref } = await import(runtimeUrl).then((module) => module.default)

const folder = mkdtempSync(join(tmpdir(), "select-"))
const vueUrl = pathToFileURL(join(folder, "vue.mjs")).href
const domHelpersUrl = pathToFileURL(require.resolve("@vue/runtime-dom")).href
writeFileSync(join(folder, "vue.mjs"), `import runtime from ${JSON.stringify(runtimeUrl)}\nimport domHelpers from ${JSON.stringify(domHelpersUrl)}\nexport const { ${Object.keys(require("@vue/runtime-core")).filter((name) => /^[A-Za-z_$][\w$]*$/.test(name)).join(", ")} } = runtime\nexport const { withKeys, withModifiers } = domHelpers\n`)

const replaceImports = (code: string, stubs: Record<string, string>, modules: Record<string, string>) => {
    for (const [source, stub] of Object.entries(stubs)) {
        code = code.replace(new RegExp(`^import .*["']${source}["'];?$`, "m"), stub)
    }
    for (const [source, url] of Object.entries({ vue: vueUrl, ...modules })) {
        code = code.replace(new RegExp(`(from\\s*)["']${source}["']`, "g"), `$1${JSON.stringify(url)}`)
    }

    return code
}

const compileModule = (path: string, name: string, stubs: Record<string, string>, modules: Record<string, string> = {}) => {
    writeFileSync(join(folder, name), replaceImports(readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), "utf8"), stubs, modules))

    return pathToFileURL(join(folder, name)).href
}

const compileComponent = async (path: string, name: string, stubs: Record<string, string>, modules: Record<string, string>) => {
    const { descriptor } = compiler.parse(readFileSync(new URL(`../../resources/js/${path}`, import.meta.url), "utf8"))
    writeFileSync(join(folder, name), replaceImports(compiler.compileScript(descriptor, { id: name, inlineTemplate: true }).content, stubs, modules))

    return (await import(pathToFileURL(join(folder, name)).href)).default
}

const sharedStubs = {
    "@fortawesome/vue-fontawesome": "const FontAwesomeIcon = () => null",
    "@far": "const faCheck = 1, faChevronDown = 2, faSearch = 3, faTimes = 4, faTimesCircle = 5",
    "@/Components/Utils/LoadingIcon.vue": "const LoadingIcon = () => null",
    "@/Composables/useTrans": "const ctrans = (text) => text",
}

const sharedModules = {
    "@/Composables/selectOptions": new URL("../../resources/js/Composables/selectOptions.ts", import.meta.url).href,
    "@/Composables/colorPickerValue": new URL("../../resources/js/Composables/colorPickerValue.ts", import.meta.url).href,
    "@/Composables/chipValues": new URL("../../resources/js/Composables/chipValues.ts", import.meta.url).href,
    "@/Composables/useFloatingList": compileModule("Composables/useFloatingList.ts", "useFloatingList.mts", {
        "@floating-ui/dom": "const autoUpdate = () => () => {}, computePosition = async () => ({ x: 0, y: 0, middlewareData: {} }), flip = () => ({}), hideWhenDetached = () => ({}), offset = () => ({}), shift = () => ({}), fitHeight = () => ({})",
        "@/Composables/overlayLayers": "const visibleFloatingLayers = () => [], zIndexAbove = () => 1000",
    }),
}
sharedModules["@/Composables/useSelectList"] = compileModule("Composables/useSelectList.ts", "useSelectList.mts", {}, {
    "@/Composables/useFloatingList": sharedModules["@/Composables/useFloatingList"],
    "@/Composables/selectOptions": sharedModules["@/Composables/selectOptions"],
})

const Select = await compileComponent("Components/Pure/Select.vue", "Select.mts", sharedStubs, sharedModules)
const MultiSelect = await compileComponent("Components/Pure/MultiSelect.vue", "MultiSelect.mts", sharedStubs, sharedModules)
const AutoComplete = await compileComponent("Components/Pure/AutoComplete.vue", "AutoComplete.mts", sharedStubs, sharedModules)
const ColorPicker = await compileComponent("Components/Pure/ColorPicker.vue", "ColorPicker.mts", sharedStubs, sharedModules)
const Listbox = await compileComponent("Components/Pure/Listbox.vue", "Listbox.mts", sharedStubs, sharedModules)
const InputChips = await compileComponent("Components/Pure/InputChips.vue", "InputChips.mts", sharedStubs, sharedModules)
rmSync(folder, { recursive: true, force: true })

type Node = Record<string, any>

const documentListeners: Record<string, ((event: unknown) => void)[]> = {}
const fakeDocument = {
    activeElement: null as Node | null,
    addEventListener: (type: string, listener: (event: unknown) => void) => { (documentListeners[type] ??= []).push(listener) },
    removeEventListener: (type: string, listener: (event: unknown) => void) => { documentListeners[type] = (documentListeners[type] ?? []).filter((each) => each !== listener) },
    querySelector: () => null,
}
Object.assign(globalThis, { document: fakeDocument })

const element = (tag: string): Node => ({
    __v_skip: true, tag, props: {}, children: [], parent: null, style: {}, offsetWidth: 200, clientHeight: 224, scrollTop: 0, isConnected: true,
    focus() { if (fakeDocument.activeElement !== this) { fakeDocument.activeElement?.props.onBlur?.({ type: "blur" }); fakeDocument.activeElement = this; this.props.onFocus?.({ type: "focus" }) } },
    contains(other: Node | null): boolean { return other === this || this.children.some((child: Node) => child.contains?.(other)) },
    closest(selector: string) { const name = /^\[([\w-]+)\]$/.exec(selector)?.[1]; let node: Node | null = this; while (node && name) { if (node.props?.[name] !== undefined) { return node } node = node.parent } return null },
    getAttribute(name: string) { return this.props?.[name] === undefined ? null : String(this.props[name]) },
    querySelector: () => null,
    setPointerCapture: () => undefined,
    getBoundingClientRect: () => ({ left: 0, top: 0, width: 150, height: 150 }),
})

const body = element("body")

const { createApp } = createRenderer({
    createElement: element,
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
    querySelector: () => body,
    patchProp: (target: Node, key: string, previous: unknown, next: unknown) => { target.props[key] = next },
})

const findAll = (node: Node, matches: (node: Node) => boolean, found: Node[] = []): Node[] => {
    if (node.props && matches(node)) {
        found.push(node)
    }
    (node.children ?? []).forEach((child: Node) => findAll(child, matches, found))

    return found
}

const textOf = (node: Node): string => node.text ?? (node.children ?? []).map(textOf).join("")

const event = (extra: Record<string, unknown> = {}) => {
    const shape = { stopped: false, prevented: false, ...extra }

    return Object.assign(shape, { stopPropagation: () => { shape.stopped = true }, preventDefault: () => { shape.prevented = true } })
}

const key = (name: string, extra: Record<string, unknown> = {}) => event({ key: name, ...extra })

const bubble = (target: Node, handler: string, fired: Record<string, any>) => {
    fired.target ??= target
    let node: Node | null = target
    while (node && !fired.stopped) {
        node.props?.[handler]?.(fired)
        node = node.parent
    }

    return fired
}

const click = (target: Node) => bubble(target, "onClick", event({ target }))

const mount = (props: Record<string, any>, slots: Record<string, (scope: any) => unknown> = {}, component: unknown = Select) => {
    const model = ref(props.modelValue ?? null)
    const events: [string, any][] = []
    const app = createApp({
        render: () => h(component, {
            ...props,
            modelValue: model.value,
            "onUpdate:modelValue": (value: unknown) => { events.push(["update", value]); model.value = value },
            onChange: (change: unknown) => events.push(["change", change]),
            onFilter: (filter: unknown) => events.push(["filter", filter]),
            onShow: () => events.push(["show", null]),
            onHide: () => events.push(["hide", null]),
            onComplete: (complete: unknown) => events.push(["complete", complete]),
            onOptionSelect: (selected: unknown) => events.push(["option-select", selected]),
            onOptionUnselect: (unselected: unknown) => events.push(["option-unselect", unselected]),
            onClear: () => events.push(["clear", null]),
            onAdd: (added: unknown) => events.push(["add", added]),
            onRemove: (removed: unknown) => events.push(["remove", removed]),
        }, slots),
    })
    const host = element("host")
    app.mount(host)
    const root = host.children.find((child: Node) => child.tag === "div")
    const trigger = findAll(root, (node) => node.props.role === "combobox")[0]
    const options = () => findAll(body, (node) => node.props.role === "option" && node.props["aria-selected"] !== undefined)
    const filterInput = () => findAll(body, (node) => node.props.role === "searchbox")[0]
    const isOpen = () => trigger.props["aria-expanded"] === true
    const open = async () => {
        root.props.onClick(event({ target: root }))
        await nextTick()
        await nextTick()
    }
    const pick = async (label: string) => {
        const option = options().find((each) => textOf(each).trim() === label)
        assert.ok(option, `no option ${label}`)
        click(option)
        await nextTick()
    }
    const press = async (target: Node, name: string, extra: Record<string, unknown> = {}) => {
        const pressed = key(name, extra)
        bubble(target, "onKeydown", pressed)
        await nextTick()
        await nextTick()

        return pressed
    }

    const exposed = () => (app._instance?.subTree.component?.exposed ?? {}) as { show: () => void, hide: () => void }
    const type = async (text: string) => {
        trigger.props.onInput(event({ target: { value: text } }))
        await new Promise((resolve) => setTimeout(resolve, 5))
        await nextTick()
    }

    return { model, events, root, trigger, options, filterInput, isOpen, open, pick, press, exposed, type, unmount: () => app.unmount() }
}

const warehouses = [{ id: 1, name: "Sheffield" }, { id: 2, name: "Bratislava" }, { id: 3, name: "Málaga" }]

test("with optionValue the model is the option's value and change sends it with the event", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id", placeholder: "Pick a warehouse" })
    assert.equal(textOf(select.trigger), "Pick a warehouse")
    await select.open()
    assert.equal(select.isOpen(), true)
    await select.pick("Bratislava")
    assert.equal(select.model.value, 2)
    assert.deepEqual(select.events.filter(([name]) => name === "update"), [["update", 2]])
    const [, change] = select.events.find(([name]) => name === "change")!
    assert.equal(change.value, 2)
    assert.ok(change.originalEvent)
    assert.equal(select.isOpen(), false)
    assert.equal(textOf(select.trigger), "Bratislava")
    select.unmount()
})

test("without optionValue the model is the whole option, and a new copy of the options still shows it", async () => {
    const select = mount({ options: warehouses, optionLabel: "name" })
    await select.open()
    await select.pick("Málaga")
    assert.deepEqual(select.model.value, { id: 3, name: "Málaga" })
    assert.equal(select.events.find(([name]) => name === "update")![1], warehouses[2])
    select.unmount()

    const kept = mount({ options: warehouses.map((warehouse) => ({ ...warehouse })), optionLabel: "name", modelValue: { id: 3, name: "Málaga" } })
    assert.equal(textOf(kept.trigger), "Málaga")
    kept.unmount()
})

test("plain string and number options are their own label and value", async () => {
    const select = mount({ options: [7, 14, 30], modelValue: 14 })
    assert.equal(textOf(select.trigger), "14")
    await select.open()
    await select.pick("30")
    assert.equal(select.model.value, 30)
    select.unmount()
})

test("the clear button sets the model to null without opening the list", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id", showClear: true, modelValue: 1 })
    const clear = findAll(select.root, (node) => node.props["data-select-clear"] !== undefined)[0]
    const pressed = event({ target: clear })
    clear.props.onClick(pressed)
    select.root.props.onClick(event({ target: clear }))
    await nextTick()
    assert.equal(select.model.value, null)
    assert.equal(select.events.find(([name]) => name === "change")![1].value, null)
    assert.equal(select.isOpen(), false)
    assert.equal(findAll(select.root, (node) => node.props["data-select-clear"] !== undefined).length, 0)
    select.unmount()
})

test("a disabled or loading select does not open", async () => {
    for (const state of [{ disabled: true }, { loading: true }]) {
        const select = mount({ options: warehouses, optionLabel: "name", ...state })
        await select.open()
        assert.equal(select.isOpen(), false)
        select.unmount()
    }
})

test("the filter searches every filter field, sends the typed text and keeps it after closing unless asked", async () => {
    const suppliers = [
        { id: 1, code: "ACE", product_codes: "ACEBL-01 ACEBL-02" },
        { id: 2, code: "BRO", product_codes: "BRO-77" },
    ]
    const select = mount({ options: suppliers, optionLabel: "code", optionValue: "id", filter: true, filterFields: ["code", "product_codes"] })
    await select.open()
    const input = select.filterInput()
    input.props.onInput(event({ target: { value: "bro-77" } }))
    await nextTick()
    assert.deepEqual(select.options().map(textOf).map((text) => text.trim()), ["BRO"])
    assert.equal(select.events.find(([name]) => name === "filter")![1].value, "bro-77")
    await select.press(select.filterInput(), "Escape")
    assert.equal(select.isOpen(), false)
    assert.ok(select.events.some(([name]) => name === "hide"))
    await select.open()
    assert.equal(select.filterInput().props.value, "bro-77")
    select.unmount()

    const resetting = mount({ options: suppliers, optionLabel: "code", optionValue: "id", filter: true, resetFilterOnHide: true })
    await resetting.open()
    resetting.filterInput().props.onInput(event({ target: { value: "ace" } }))
    await nextTick()
    await resetting.press(resetting.filterInput(), "Escape")
    await resetting.open()
    assert.equal(resetting.filterInput().props.value, "")
    resetting.unmount()
})

test("the keyboard opens the list, moves past disabled options and picks with Enter", async () => {
    const select = mount({ options: [...warehouses, { id: 4, name: "Closed", off: true }], optionLabel: "name", optionValue: "id", optionDisabled: "off" })
    await select.press(select.trigger, "ArrowDown")
    assert.equal(select.isOpen(), true)
    await select.press(select.trigger, "ArrowDown")
    await select.press(select.trigger, "ArrowDown")
    await select.press(select.trigger, "ArrowDown")
    await select.press(select.trigger, "ArrowDown")
    await select.press(select.trigger, "Enter")
    assert.equal(select.model.value, 3)
    assert.equal(select.isOpen(), false)
    select.unmount()
})

test("typing a letter jumps to the option, and Escape only stops the event while the list is open", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id" })
    const closedEscape = await select.press(select.trigger, "Escape")
    assert.equal(closedEscape.stopped, false)
    await select.press(select.trigger, "b")
    assert.equal(select.isOpen(), true)
    await select.press(select.trigger, "Enter")
    assert.equal(select.model.value, 2)
    await select.press(select.trigger, "ArrowDown")
    const openEscape = await select.press(select.trigger, "Escape")
    assert.equal(openEscape.stopped, true)
    assert.equal(select.isOpen(), false)
    select.unmount()
})

test("typing on a select with a filter opens it and starts the search with that letter", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id", filter: true })
    await select.press(select.trigger, "m")
    assert.equal(select.isOpen(), true)
    assert.equal(select.filterInput().props.value, "m")
    assert.deepEqual(select.options().map(textOf).map((text) => text.trim()), ["Málaga"])
    select.unmount()
})

test("a disabled option cannot be picked with the mouse", async () => {
    const select = mount({ options: [{ id: 1, name: "Closed", off: true }], optionLabel: "name", optionValue: "id", optionDisabled: "off" })
    await select.open()
    await select.pick("Closed")
    assert.equal(select.model.value, null)
    select.unmount()
})

test("the value slot gets the model and the placeholder, and the option slot each option", async () => {
    const select = mount(
        { options: warehouses, optionLabel: "name", optionValue: "id", modelValue: 1, placeholder: "Pick" },
        {
            value: ({ value, placeholder }) => h("b", `${value ?? placeholder}!`),
            option: ({ option, selected }) => h("i", `${option.name}${selected ? " ✓" : ""}`),
        },
    )
    assert.equal(textOf(select.trigger), "1!")
    await select.open()
    assert.deepEqual(select.options().map(textOf), ["Sheffield ✓", "Bratislava", "Málaga"])
    select.unmount()
})

test("a press outside the select and its list closes it", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id" })
    await select.open()
    documentListeners.pointerdown.forEach((listener) => listener({ composedPath: () => [element("elsewhere")] }))
    await nextTick()
    assert.equal(select.isOpen(), false)
    select.unmount()
})

test("the list is marked as a floating list so dialogs and shortcuts treat it as above them", async () => {
    const select = mount({ options: warehouses, optionLabel: "name", optionValue: "id" })
    await select.open()
    const [list] = findAll(body, (node) => node.props["data-overlay"] === "list")
    assert.ok(list)
    assert.equal(findAll(list, (node) => node.props.role === "listbox").length, 1)
    assert.equal(list.props.style.some?.((style: Record<string, unknown>) => style?.zIndex === 1001) ?? list.props.style.zIndex === 1001, true)
    select.unmount()
})

const tags = [{ id: 1, name: "Fragile" }, { id: 2, name: "Heavy" }, { id: 3, name: "Cold", locked: true }, { id: 4, name: "Gift" }]

test("a multiselect adds and removes values on each pick, keeps its list open and sends change with the event", async () => {
    const select = mount({ options: tags, optionLabel: "name", optionValue: "id", placeholder: "Tags", modelValue: [] }, {}, MultiSelect)
    assert.equal(textOf(select.trigger).trim(), "Tags")
    await select.open()
    await select.pick("Heavy")
    await select.pick("Fragile")
    assert.deepEqual(select.model.value, [2, 1])
    assert.equal(select.isOpen(), true)
    await select.pick("Heavy")
    assert.deepEqual(select.model.value, [1])
    const [, change] = select.events.filter(([name]) => name === "change").at(-1)!
    assert.deepEqual(change.value, [1])
    assert.ok(change.originalEvent)
    assert.equal(textOf(select.trigger).trim(), "Fragile")
    select.unmount()
})

test("a multiselect shows a count past maxSelectedLabels, and chips with a remove button otherwise", async () => {
    const counted = mount({ options: tags, optionLabel: "name", optionValue: "id", modelValue: [1, 2, 4], maxSelectedLabels: 2, selectedItemsLabel: "{0} tags" }, {}, MultiSelect)
    assert.equal(textOf(counted.trigger).trim(), "3 tags")
    counted.unmount()

    const listed = mount({ options: tags, optionLabel: "name", optionValue: "id", modelValue: [1, 4] }, {}, MultiSelect)
    assert.equal(textOf(listed.trigger).trim(), "Fragile, Gift")
    listed.unmount()

    const chips = mount({ options: tags, optionLabel: "name", optionValue: "id", modelValue: [1, 4], display: "chip" }, {}, MultiSelect)
    assert.equal(textOf(chips.trigger), "FragileGift")
    const [remove] = findAll(chips.trigger, (node) => node.props["data-chip-remove"] !== undefined)
    remove.props.onClick(event({ target: remove }))
    await nextTick()
    assert.deepEqual(chips.model.value, [4])
    assert.equal(chips.isOpen(), false)
    chips.unmount()
})

test("select all picks every enabled visible option and clears them again, and clear sets an empty list", async () => {
    const select = mount({ options: tags, optionLabel: "name", optionValue: "id", optionDisabled: "locked", filter: true, showClear: true, modelValue: [] }, {}, MultiSelect)
    await select.open()
    const toggleAll = () => findAll(body, (node) => node.props.role === "checkbox")[0]
    toggleAll().props.onClick(event())
    await nextTick()
    assert.deepEqual(select.model.value, [1, 2, 4])
    assert.equal(toggleAll().props["aria-checked"], true)
    toggleAll().props.onClick(event())
    await nextTick()
    assert.deepEqual(select.model.value, [])
    select.filterInput().props.onInput(event({ target: { value: "gif" } }))
    await nextTick()
    toggleAll().props.onClick(event())
    await nextTick()
    assert.deepEqual(select.model.value, [4])
    const [clear] = findAll(select.root, (node) => node.props["data-select-clear"] !== undefined)
    clear.props.onClick(event({ target: clear }))
    await nextTick()
    assert.deepEqual(select.model.value, [])
    select.unmount()
})

test("a multiselect selection limit disables the options not yet picked and hides select all", async () => {
    const select = mount({ options: tags, optionLabel: "name", optionValue: "id", selectionLimit: 2, modelValue: [1, 2] }, {}, MultiSelect)
    await select.open()
    assert.equal(findAll(body, (node) => node.props.role === "checkbox").length, 0)
    await select.pick("Gift")
    assert.deepEqual(select.model.value, [1, 2])
    await select.pick("Fragile")
    assert.deepEqual(select.model.value, [2])
    select.unmount()
})

test("a multiselect keeps whole objects without optionValue, toggles with Enter and closes from its exposed hide", async () => {
    const select = mount({ options: tags, optionLabel: "name", dataKey: "id", modelValue: [{ id: 2, name: "Heavy" }] }, {}, MultiSelect)
    await select.press(select.trigger, "ArrowDown")
    assert.equal(select.isOpen(), true)
    await select.press(select.trigger, "Enter")
    assert.deepEqual(select.model.value, [])
    assert.equal(select.isOpen(), true)
    await select.press(select.trigger, "ArrowUp")
    await select.press(select.trigger, " ")
    assert.deepEqual(select.model.value, [tags[0]])
    select.exposed().hide()
    await nextTick()
    assert.equal(select.isOpen(), false)
    assert.ok(select.events.some(([name]) => name === "hide"))
    const escape = await select.press(select.trigger, "Escape")
    assert.equal(escape.stopped, false)
    select.unmount()
})

test("a multiselect list is a floating multi-choice listbox", async () => {
    const select = mount({ options: tags, optionLabel: "name", optionValue: "id", modelValue: [1] }, {}, MultiSelect)
    await select.open()
    const [list] = findAll(body, (node) => node.props["data-overlay"] === "list")
    const [listbox] = findAll(list, (node) => node.props.role === "listbox")
    assert.equal(listbox.props["aria-multiselectable"], "true")
    assert.deepEqual(select.options().map((option) => option.props["aria-selected"]), [true, false, false, false])
    select.unmount()
})

const customers = [{ id: 7, name: "Ana Novak" }, { id: 8, name: "Anders Berg" }]

test("an autocomplete asks for suggestions after the delay, keeps the typed text as its model and picks the whole option", async () => {
    const suggestions = ref<any[]>([])
    const box = mount({ get suggestions() { return suggestions.value }, optionLabel: "name", delay: 0 }, {}, AutoComplete)
    await box.type("an")
    const [, complete] = box.events.find(([name]) => name === "complete")!
    assert.equal(complete.query, "an")
    assert.ok(complete.originalEvent)
    assert.equal(box.model.value, "an")
    suggestions.value = customers
    await nextTick()
    await nextTick()
    assert.equal(box.isOpen(), true)
    await box.pick("Anders Berg")
    assert.deepEqual(box.model.value, customers[1])
    assert.deepEqual(box.events.find(([name]) => name === "option-select")![1].value, customers[1])
    assert.equal(box.isOpen(), false)
    assert.equal(box.trigger.props.value, "Anders Berg")
    box.unmount()
})

test("an autocomplete waits for minLength, does not search blank text and clears when emptied", async () => {
    const box = mount({ suggestions: [], optionLabel: "name", delay: 0, minLength: 3 }, {}, AutoComplete)
    await box.type("an")
    await box.type("   ")
    assert.equal(box.events.filter(([name]) => name === "complete").length, 0)
    await box.type("ana")
    assert.equal(box.events.filter(([name]) => name === "complete").length, 1)
    await box.type("")
    assert.ok(box.events.some(([name]) => name === "clear"))
    assert.equal(box.model.value, "")
    box.unmount()
})

test("forceSelection keeps an exact match and empties anything else", async () => {
    const box = mount({ suggestions: customers, optionLabel: "name", forceSelection: true }, {}, AutoComplete)
    box.trigger.props.onChange(event({ target: { value: "ana novak" } }))
    await nextTick()
    assert.deepEqual(box.model.value, customers[0])
    box.trigger.props.onChange(event({ target: { value: "Someone" } }))
    await nextTick()
    assert.equal(box.model.value, null)
    box.unmount()
})

test("the dropdown button asks for every suggestion with an empty query", async () => {
    const box = mount({ suggestions: [], dropdown: true }, {}, AutoComplete)
    const [button] = findAll(box.root, (node) => node.props["data-autocomplete-dropdown"] !== undefined)
    button.props.onClick(event({ target: button }))
    assert.equal(box.events.find(([name]) => name === "complete")![1].query, "")
    box.unmount()
})

test("a multiple autocomplete adds chips once by dataKey, and Backspace on empty text removes the last", async () => {
    const suggestions = ref<any[]>([])
    const box = mount({ get suggestions() { return suggestions.value }, optionLabel: "name", dataKey: "id", multiple: true, delay: 0, modelValue: [] }, {}, AutoComplete)
    await box.type("an")
    suggestions.value = customers
    await nextTick()
    await nextTick()
    await box.press(box.trigger, "ArrowDown")
    await box.press(box.trigger, "Enter")
    assert.deepEqual(box.model.value, [customers[0]])
    assert.equal(box.trigger.props.value, "")
    await box.type("an")
    suggestions.value = [{ id: 7, name: "Ana Novak" }]
    await nextTick()
    await nextTick()
    await box.pick("Ana Novak")
    assert.equal(box.model.value.length, 1)
    await box.press(box.trigger, "Backspace")
    assert.deepEqual(box.model.value, [])
    assert.deepEqual(box.events.find(([name]) => name === "option-unselect")![1].value, customers[0])
    box.unmount()
})

test("Escape closes the autocomplete list first and only stops the event while it is open", async () => {
    const suggestions = ref<any[]>([])
    const box = mount({ get suggestions() { return suggestions.value }, optionLabel: "name", delay: 0 }, {}, AutoComplete)
    await box.type("an")
    suggestions.value = customers
    await nextTick()
    await nextTick()
    const [list] = findAll(body, (node) => node.props["data-overlay"] === "list")
    assert.equal(findAll(list, (node) => node.props.role === "listbox").length, 1)
    const first = await box.press(box.trigger, "Escape")
    assert.equal(first.stopped, true)
    assert.equal(box.isOpen(), false)
    const second = await box.press(box.trigger, "Escape")
    assert.equal(second.stopped, false)
    box.unmount()
})

const buttonOf = (root: Node) => findAll(root, (node) => node.tag === "button")[0]

test("a colour picker opens from its swatch, picks on the square and the hue bar, and sends hex without a hash", async () => {
    const picker = mount({ modelValue: "ff0000", format: "hex", ariaLabel: "Colour" }, {}, ColorPicker)
    const swatch = buttonOf(picker.root)
    assert.equal(swatch.props.style.backgroundColor, "#ff0000")
    swatch.props.onClick(event())
    await nextTick()
    await nextTick()
    const [panel] = findAll(body, (node) => node.props["data-overlay"] === "popover")
    assert.ok(panel)
    const [square] = findAll(panel, (node) => String(node.props.class ?? "").includes("app-colorpicker-color-selector"))
    square.props.onPointerdown(event({ button: 0, clientX: 150, clientY: 75, pointerId: 1, currentTarget: square }))
    await nextTick()
    assert.equal(picker.model.value, "800000")
    const [, change] = picker.events.find(([name]) => name === "change")!
    assert.equal(change.value, "800000")
    assert.ok(change.originalEvent)
    const [hue] = findAll(panel, (node) => String(node.props.class ?? "").includes("app-colorpicker-hue "))
    hue.props.onPointerdown(event({ button: 0, clientX: 5, clientY: 100, pointerId: 1, currentTarget: hue }))
    await nextTick()
    assert.equal(picker.model.value, "008000")
    hue.props.onPointermove(event({ clientX: 5, clientY: 50 }))
    await nextTick()
    assert.equal(picker.model.value, "000080")
    hue.props.onPointerup(event())
    hue.props.onPointermove(event({ clientX: 5, clientY: 10 }))
    assert.equal(picker.model.value, "000080")
    const escape = key("Escape")
    panel.props.onKeydown(escape)
    await nextTick()
    assert.equal(escape.stopped, true)
    assert.equal(findAll(body, (node) => node.props["data-overlay"] === "popover").length, 0)
    picker.unmount()
})

test("an inline colour picker shows its panel in place, and a disabled one does not open", async () => {
    const inline = mount({ modelValue: "00ff00", inline: true }, {}, ColorPicker)
    assert.equal(buttonOf(inline.root), undefined)
    assert.equal(findAll(inline.root, (node) => String(node.props.class ?? "").includes("app-colorpicker-panel-inline")).length, 1)
    inline.unmount()

    const disabled = mount({ modelValue: null, disabled: true }, {}, ColorPicker)
    assert.equal(buttonOf(disabled.root).props.style.backgroundColor, "#ff0000")
    buttonOf(disabled.root).props.onClick(event())
    await nextTick()
    assert.equal(findAll(body, (node) => node.props["data-overlay"] === "popover").length, 0)
    disabled.unmount()
})

const priorities = [{ value: "low", label: "Low" }, { value: "high", label: "High" }, { value: "urgent", label: "Urgent", off: true }]

test("a listbox picks an option's value, sets null when the picked one is clicked again, and skips disabled options", async () => {
    const list = mount({ options: priorities, optionLabel: "label", optionValue: "value", optionDisabled: "off", modelValue: "low" }, {}, Listbox)
    const options = () => findAll(list.root, (node) => node.props.role === "option" && node.props["aria-selected"] !== undefined)
    assert.deepEqual(options().map((option) => option.props["aria-selected"]), [true, false, false])
    click(options()[1])
    await nextTick()
    assert.equal(list.model.value, "high")
    assert.equal(list.events.find(([name]) => name === "change")![1].value, "high")
    click(options()[1])
    await nextTick()
    assert.equal(list.model.value, null)
    click(options()[2])
    await nextTick()
    assert.equal(list.model.value, null)
    list.unmount()
})

test("a listbox filters by label and is driven by the keyboard from the list or the filter", async () => {
    const list = mount({ options: priorities, optionLabel: "label", optionValue: "value", filter: true }, {}, Listbox)
    const [listbox] = findAll(list.root, (node) => node.props.role === "listbox")
    listbox.props.onFocus({ type: "focus" })
    await list.press(listbox, "ArrowDown")
    await list.press(listbox, "Enter")
    assert.equal(list.model.value, "high")
    const [filter] = findAll(list.root, (node) => node.props.role === "searchbox")
    filter.props.onInput(event({ target: { value: "urg" } }))
    await nextTick()
    assert.equal(findAll(list.root, (node) => node.props.role === "option" && node.props["aria-selected"] !== undefined).length, 1)
    assert.deepEqual(list.events.find(([name]) => name === "filter")![1].value, "urg")
    filter.props.onInput(event({ target: { value: "zzz" } }))
    await nextTick()
    assert.equal(textOf(listbox).trim(), "No results found")
    list.unmount()
})

test("input chips add on Enter, refuse duplicates and blanks, stop at the maximum and remove with Backspace", async () => {
    const chips = mount({ modelValue: ["alpha"], allowDuplicate: false, max: 3 }, {}, InputChips)
    const input = () => findAll(chips.root, (node) => node.tag === "input")[0]
    const enter = (text: string) => { const pressed = key("Enter", { target: { value: text } }); input().props.onKeydown(pressed); return pressed }
    const pressed = enter("beta")
    await nextTick()
    assert.deepEqual(chips.model.value, ["alpha", "beta"])
    assert.equal(pressed.prevented, true)
    assert.deepEqual(chips.events.find(([name]) => name === "add")![1].value, ["alpha", "beta"])
    enter("alpha")
    enter("   ")
    await nextTick()
    assert.deepEqual(chips.model.value, ["alpha", "beta"])
    enter("gamma")
    await nextTick()
    assert.deepEqual(chips.model.value, ["alpha", "beta", "gamma"])
    assert.equal(input().props.disabled, true)
    input().props.onKeydown(key("Backspace", { target: { value: "" } }))
    await nextTick()
    assert.deepEqual(chips.model.value, ["alpha", "beta"])
    assert.deepEqual(chips.events.find(([name]) => name === "remove")![1].value, ["gamma"])
    const [remove] = findAll(chips.root, (node) => String(node.props.class ?? "").includes("app-inputchips-chip-icon"))
    remove.props.onClick(event())
    await nextTick()
    assert.deepEqual(chips.model.value, ["beta"])
    chips.unmount()
})

test("input chips take a separator for typing and pasting, and pt classes reach the outer box and the chip list", async () => {
    const chips = mount({ modelValue: [], separator: ",", pt: { root: { class: "outer-box" }, input: { class: "chip-list" } } }, {}, InputChips)
    assert.match(String(chips.root.props.class), /outer-box/)
    assert.equal(findAll(chips.root, (node) => node.tag === "ul" && String(node.props.class).includes("chip-list")).length, 1)
    const input = findAll(chips.root, (node) => node.tag === "input")[0]
    input.props.onKeydown(key(",", { target: { value: "red" } }))
    await nextTick()
    assert.deepEqual(chips.model.value, ["red"])
    input.props.onPaste(event({ clipboardData: { getData: () => "green,blue" } }))
    await nextTick()
    assert.deepEqual(chips.model.value, ["red", "green", "blue"])
    chips.unmount()
})
