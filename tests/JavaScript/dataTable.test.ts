import assert from "node:assert/strict"
import test from "node:test"
import { columnsFrom, isOn, isSameRow, nextSortRules, pagedAbove, pageStart, sortRows, toggledSelection } from "../../resources/js/Composables/dataTable.ts"

const codes = (rows: { code: string }[]) => rows.map((row) => row.code).join("")

test("columns are found inside loops and conditions, in order, and anything else is left out", () => {
    const Column = {}
    const body = () => null
    const columns = columnsFrom(
        [
            { type: Column, props: { field: "code", sortable: "" }, children: null },
            { type: "comment", children: "v-if" },
            { type: "fragment", children: [{ type: Column, props: { field: "net", "header-class": "w-8" }, children: { body } }, { type: "div", children: "text" }] },
        ],
        Column,
    )

    assert.deepEqual(columns.map((column) => column.key), ["code", "net"])
    assert.equal(isOn(columns[0].props.sortable), true)
    assert.equal(isOn(columns[1].props.sortable), false)
    assert.equal(columns[1].props.headerClass, "w-8")
    assert.equal(columns[1].slots.body, body)
})

test("a column keeps its key when another one appears, and the same field twice gets two keys", () => {
    const Column = {}
    const column = (props: Record<string, unknown>) => ({ type: Column, props })
    const keys = (list: Record<string, unknown>[]) => columnsFrom(list.map(column), Column).map(({ key }) => key)

    assert.deepEqual(keys([{ field: "quantity" }, { field: "quantity" }, {}, { header: "Action" }]), ["quantity", "quantity-1", "column", "Action"])
    assert.deepEqual(keys([{ field: "image" }, { field: "code" }]).at(-1), keys([{ field: "code" }]).at(-1))
})

test("rows sort by number, by text with numbers in it and by nested field, and empty values stay last", () => {
    const rows = [
        { code: "b", stock: 10, name: "SKU 10", totals: { net: 1 } },
        { code: "a", stock: null, name: "SKU 2", totals: { net: 3 } },
        { code: "c", stock: 9, name: "", totals: { net: 2 } },
    ]

    assert.equal(codes(sortRows(rows, [{ field: "stock", order: 1 }])), "cba")
    assert.equal(codes(sortRows(rows, [{ field: "stock", order: -1 }])), "bca")
    assert.equal(codes(sortRows(rows, [{ field: "name", order: 1 }])), "abc")
    assert.equal(codes(sortRows(rows, [{ field: "name", order: -1 }])), "bac")
    assert.equal(codes(sortRows(rows, [{ field: "totals.net", order: -1 }])), "acb")
    assert.equal(codes(rows), "bac")
    assert.equal(sortRows(rows, []), rows)
})

test("zero is a value, not an empty one", () => {
    const rows = [{ code: "a", stock: 5 }, { code: "b", stock: 0 }, { code: "c", stock: null }]

    assert.equal(codes(sortRows(rows, [{ field: "stock", order: 1 }])), "bac")
    assert.equal(codes(sortRows(rows, [{ field: "stock", order: -1 }])), "abc")
})

test("a second rule decides between equal rows", () => {
    const rows = [{ code: "a", shop: "x", net: 1 }, { code: "b", shop: "w", net: 2 }, { code: "c", shop: "x", net: 3 }]

    assert.equal(codes(sortRows(rows, [{ field: "shop", order: 1 }, { field: "net", order: -1 }])), "bca")
})

test("clicking a header goes up, down and, when it can be removed, back to no sorting", () => {
    const up = nextSortRules([], "net", true)
    const down = nextSortRules(up, "net", true)

    assert.deepEqual(up, [{ field: "net", order: 1 }])
    assert.deepEqual(down, [{ field: "net", order: -1 }])
    assert.deepEqual(nextSortRules(down, "net", true), [])
    assert.deepEqual(nextSortRules(down, "net", false), up)
    assert.deepEqual(nextSortRules(down, "code", true), [{ field: "code", order: 1 }])
    assert.deepEqual(nextSortRules(down, "code", true, true), [{ field: "net", order: -1 }, { field: "code", order: 1 }])
})

test("the page stays inside the rows there are", () => {
    assert.equal(pageStart(20, 10, 25), 20)
    assert.equal(pageStart(20, 10, 11), 10)
    assert.equal(pageStart(20, 10, 0), 0)
    assert.equal(pageStart(25, 50, 200), 0)
})

test("rows are picked by their key, so a reloaded row is still picked", () => {
    const first = { id: 1, price: 2 }
    const second = { id: 2, price: 2 }

    assert.equal(isSameRow(first, { id: 1, price: 9 }, "id"), true)
    assert.equal(isSameRow(first, { id: 1, price: 9 }), false)
    assert.deepEqual(toggledSelection([first], second, "id"), [first, second])
    assert.deepEqual(toggledSelection([first, second], { id: 1, price: 9 }, "id"), [second])
})

test("choosing a page size that fits every row keeps the page size choice on screen", () => {
    const rows = 12

    assert.equal(rows > pagedAbove(10, [5, 10, 15]), true)
    assert.equal(rows > pagedAbove(15, [5, 10, 15]), true)
    assert.equal(rows > pagedAbove(20, []), false)
})
