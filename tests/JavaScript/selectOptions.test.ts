import assert from "node:assert/strict"
import test from "node:test"
import {
    allOptionsOf,
    areAllSelected,
    autoCompleteInputText,
    deepEquals,
    isCompletableQuery,
    isMultipleOptionDisabled,
    labelOfValue,
    matchingSuggestion,
    multipleSelectionLabel,
    selectableOptionsOf,
    selectedItemsLabelOf,
    toggleOptionValue,
    withoutValue,
    firstSelectableIndex,
    isOptionSelected,
    lastSelectableIndex,
    nextSelectableIndex,
    optionLabelOf,
    optionValueOf,
    previousSelectableIndex,
    resolveField,
    selectedIndexOf,
    selectedOptionOf,
    typeAheadIndex,
    virtualWindow,
    visibleOptionsOf,
} from "../../resources/js/Composables/selectOptions.ts"

const suppliers = [
    { id: 1, code: "ACE", company_name: "Ace Trading", product_codes: "ACEBL-01 ACEBL-02" },
    { id: 2, code: "BRO", company_name: "Brøndby Crafts", product_codes: "BRO-77" },
    { id: 3, code: "CÉL", company_name: "Céleste", product_codes: "" },
]

test("an option's label and value come from a field, a dotted path or a function", () => {
    const option = { id: 7, name: "Seven", owner: { name: "Ana" } }
    assert.equal(optionLabelOf(option, { optionLabel: "name" }), "Seven")
    assert.equal(optionLabelOf(option, { optionLabel: "owner.name" }), "Ana")
    assert.equal(optionLabelOf(option, { optionLabel: (item: typeof option) => `${item.id} ${item.name}` }), "7 Seven")
    assert.equal(optionValueOf(option, { optionValue: "id" }), 7)
})

test("without optionValue the whole option is the value, and plain options are their own label", () => {
    const option = { id: 7, name: "Seven" }
    assert.equal(optionValueOf(option, {}), option)
    assert.equal(optionLabelOf("Daily", {}), "Daily")
    assert.equal(optionValueOf(30, {}), 30)
    assert.equal(resolveField(null, "name"), null)
})

test("a kept option object is still selected after the server sends a new copy of it", () => {
    const kept = { id: 2, name: "Two", tags: ["a"] }
    const fresh = { id: 2, name: "Two", tags: ["a"] }
    assert.equal(isOptionSelected(fresh, kept, {}), true)
    assert.equal(isOptionSelected({ ...fresh, name: "Renamed" }, kept, {}), false)
    assert.equal(isOptionSelected({ ...fresh, name: "Renamed" }, kept, { dataKey: "id" }), true)
    assert.equal(deepEquals(new Date(5), new Date(5)), true)
    assert.equal(deepEquals([1, 2], [1, 2, 3]), false)
})

test("a plain or optionValue model matches its option and a null model matches nothing", () => {
    assert.equal(isOptionSelected({ id: 2 }, 2, { optionValue: "id" }), true)
    assert.equal(isOptionSelected({ id: 2 }, "2", { optionValue: "id" }), false)
    assert.equal(isOptionSelected({ id: 2 }, null, { optionValue: "id" }), false)
    assert.equal(isOptionSelected("weekly", "weekly", {}), true)
    assert.equal(isOptionSelected({ value: null, label: "All" }, null, { optionValue: "value" }), true)
})

test("filtering searches every filter field, ignores case and accents, and keeps plain options", () => {
    const fields = { optionLabel: "code", filterFields: ["code", "company_name", "product_codes"] }
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "acebl-02", ...fields }).map(({ id }) => id), [1])
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "brondby", ...fields }).map(({ id }) => id), [2])
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "CELESTE", ...fields }).map(({ id }) => id), [3])
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "", ...fields }), suppliers)
    assert.deepEqual(visibleOptionsOf({ options: ["Daily", "Weekly", "Monthly"], filter: "ly" }), ["Daily", "Weekly", "Monthly"])
    assert.deepEqual(visibleOptionsOf({ options: [7, 14, 30], filter: "3" }), [30])
})

test("without filter fields the search uses the label, and the match mode can be changed", () => {
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "ce", optionLabel: "code" }).map(({ id }) => id), [1, 3])
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "ce", optionLabel: "code", filterMatchMode: "startsWith" }).map(({ id }) => id), [3])
    assert.deepEqual(visibleOptionsOf({ options: suppliers, filter: "co", optionLabel: (supplier: { company_name: string }) => supplier.company_name }).map(({ id }) => id), [])
})

test("groups become a header row followed by their options, and filtering drops empty groups", () => {
    const groups = [
        { label: "Warehouse", items: [{ id: 1, name: "Picker" }, { id: 2, name: "Packer" }] },
        { label: "Office", items: [{ id: 3, name: "Buyer" }] },
    ]
    const fields = { optionLabel: "name", optionValue: "id", optionGroupLabel: "label", optionGroupChildren: "items" }
    const rows = visibleOptionsOf({ options: groups, ...fields })
    assert.equal(rows.length, 5)
    assert.equal(rows[0].group, true)
    assert.equal(rows[0].optionGroup.label, "Warehouse")
    const filtered = visibleOptionsOf({ options: groups, filter: "buy", ...fields })
    assert.equal(filtered.length, 2)
    assert.equal(filtered[0].optionGroup.label, "Office")
    assert.deepEqual(allOptionsOf(groups, fields).map(({ id }) => id), [1, 2, 3])
    assert.equal(selectedOptionOf(allOptionsOf(groups, fields), 3, fields).name, "Buyer")
})

test("keyboard moves skip group headers and disabled options and stop at the ends", () => {
    const fields = { optionLabel: "name", optionValue: "id", optionDisabled: "off", optionGroupLabel: "label", optionGroupChildren: "items" }
    const rows = visibleOptionsOf({
        options: [
            { label: "A", items: [{ id: 1, name: "One", off: true }, { id: 2, name: "Two" }] },
            { label: "B", items: [{ id: 3, name: "Three" }] },
        ],
        ...fields,
    })
    assert.equal(firstSelectableIndex(rows, fields), 2)
    assert.equal(lastSelectableIndex(rows, fields), 4)
    assert.equal(nextSelectableIndex(rows, 2, fields), 4)
    assert.equal(nextSelectableIndex(rows, 4, fields), 4)
    assert.equal(previousSelectableIndex(rows, 4, fields), 2)
    assert.equal(previousSelectableIndex(rows, 2, fields), 2)
    assert.equal(selectedIndexOf(rows, 3, fields), 4)
    assert.equal(selectedIndexOf(rows, 1, fields), -1)
})

test("a disabled option can come from a function", () => {
    const fields = { optionLabel: "name", optionDisabled: (option: { stock: number }) => option.stock === 0 }
    const rows = [{ name: "Empty", stock: 0 }, { name: "Full", stock: 4 }]
    assert.equal(firstSelectableIndex(rows, fields), 1)
})

test("typing jumps to the exact label first, then to the first label that starts with it", () => {
    const fields = { optionLabel: "name" }
    const rows = [{ name: "Paris" }, { name: "Par" }, { name: "Prague" }]
    assert.equal(typeAheadIndex(rows, "par", fields), 1)
    assert.equal(typeAheadIndex(rows, "pr", fields), 2)
    assert.equal(typeAheadIndex(rows, "x", fields), -1)
    assert.equal(typeAheadIndex(rows, "", fields), -1)
})

test("a long list draws only the rows in view plus a few around them", () => {
    assert.deepEqual(virtualWindow(1000, 36, 0, 224), { first: 0, last: 12, offset: 0, total: 36000 })
    assert.deepEqual(virtualWindow(1000, 36, 3600, 224), { first: 95, last: 112, offset: 3420, total: 36000 })
    assert.deepEqual(virtualWindow(3, 36, 0, 224), { first: 0, last: 3, offset: 0, total: 108 })
})

test("a multiple selection toggles values, compares objects by dataKey and respects the selection limit", () => {
    const byId = { optionLabel: "code", optionValue: "id" }
    assert.deepEqual(toggleOptionValue([1], suppliers[1], byId), [1, 2])
    assert.deepEqual(toggleOptionValue([1, 2], suppliers[0], byId), [2])
    assert.deepEqual(toggleOptionValue(null, suppliers[2], byId), [3])
    const whole = { optionLabel: "code", dataKey: "id" }
    assert.deepEqual(toggleOptionValue([{ id: 1, code: "old copy" }], suppliers[0], whole), [])
    assert.deepEqual(withoutValue([{ id: 1 }, { id: 2 }], { id: 2, code: "x" }, whole), [{ id: 1 }])
    assert.equal(isMultipleOptionDisabled(suppliers[2], [1, 2], byId, 2), true)
    assert.equal(isMultipleOptionDisabled(suppliers[1], [1, 2], byId, 2), false)
    assert.deepEqual(selectableOptionsOf(suppliers, [1], byId, 2).map((supplier) => supplier.id), [1, 2, 3])
    assert.equal(areAllSelected(suppliers, [1, 2, 3], byId), true)
    assert.equal(areAllSelected([], [], byId), false)
})

test("a multiple selection label lists the option labels, or counts past maxSelectedLabels", () => {
    const byId = { optionLabel: "code", optionValue: "id" }
    assert.equal(multipleSelectionLabel([3, 1], suppliers, byId), "CÉL, ACE")
    assert.equal(multipleSelectionLabel([1, 2, 3], suppliers, byId, 2, "{0} suppliers"), "3 suppliers")
    assert.equal(selectedItemsLabelOf(null, 4), "4 items selected")
    assert.equal(selectedItemsLabelOf("Several chosen", 4), "Several chosen")
    assert.equal(selectedItemsLabelOf("Vybraté: {count} z {total}", 4), "Vybraté: 4 z {total}")
    assert.equal(selectedItemsLabelOf("{}", 2), "2")
    assert.equal(selectedItemsLabelOf("Open { only", 3), "Open { only")
    assert.equal(selectedItemsLabelOf("{\n} then {n} chosen", 5), "{\n} then 5 chosen")
    assert.equal(labelOfValue(99, suppliers, byId), "99")
    assert.equal(labelOfValue({ id: 9, code: "NEW" }, suppliers, { optionLabel: "code", dataKey: "id" }), "NEW")
})

test("an autocomplete searches only past minLength, matches typed text to a suggestion and shows an option's label", () => {
    assert.equal(isCompletableQuery("ab", 3), false)
    assert.equal(isCompletableQuery("   ", 1), false)
    assert.equal(isCompletableQuery("abc", 3), true)
    assert.equal(matchingSuggestion(suppliers, "ace", { optionLabel: "code" }), suppliers[0])
    assert.equal(matchingSuggestion(suppliers, "AC", { optionLabel: "code" }), undefined)
    assert.equal(matchingSuggestion(suppliers, "ace", { optionLabel: "code", optionDisabled: () => true }), undefined)
    assert.equal(autoCompleteInputText(suppliers[1], { optionLabel: "company_name" }), "Brøndby Crafts")
    assert.equal(autoCompleteInputText("typed", { optionLabel: "company_name" }), "typed")
    assert.equal(autoCompleteInputText(null, { optionLabel: "company_name" }), "")
})
