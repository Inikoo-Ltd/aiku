/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 21:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test from "node:test"
import { menuRows, rowStartingWith, stepRow } from "../../resources/js/Composables/menuRows.ts"

const model = [
	{ label: "Rename" },
	{ separator: true },
	{ label: "Move", items: [{ label: "Up" }, { label: "Down" }] },
	{ label: "Remove", disabled: true },
	{ label: "Report" },
]

test("an item with items is a heading above them, or a submenu when the menu has submenus", () => {
	assert.deepEqual(menuRows(model).map((row) => [row.kind, row.item.label]), [
		["item", "Rename"], ["separator", undefined], ["heading", "Move"], ["item", "Up"], ["item", "Down"], ["item", "Remove"], ["item", "Report"],
	])
	assert.deepEqual(menuRows(model, true).map((row) => [row.kind, row.hasSubmenu]), [
		["item", false], ["separator", false], ["item", true], ["item", false], ["item", false],
	])
})

test("the arrow keys skip headings, separators and disabled items, and go round", () => {
	const rows = menuRows(model)
	assert.equal(stepRow(rows, -1, 1), 0)
	assert.equal(stepRow(rows, 0, 1), 3)
	assert.equal(stepRow(rows, 4, 1), 6)
	assert.equal(stepRow(rows, 6, 1), 0)
	assert.equal(stepRow(rows, 0, -1), 6)
	assert.equal(stepRow(rows, -1, -1), 6)
	assert.equal(stepRow(menuRows([{ label: "Off", disabled: true }]), -1, 1), -1)
	assert.equal(stepRow([], -1, 1), -1)
})

test("a letter goes to the next usable item that starts with it", () => {
	const rows = menuRows(model)
	assert.equal(rowStartingWith(rows, -1, "r"), 0)
	assert.equal(rowStartingWith(rows, 0, "R"), 6)
	assert.equal(rowStartingWith(rows, 6, "r"), 0)
	assert.equal(rowStartingWith(rows, 0, "x"), -1)
})

test("nothing takes a menu from PrimeVue", () => {
	const root = join(import.meta.dirname, "../../resources/js")
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/(menu|contextmenu|tieredmenu|menuitem)["']/.test(source) || /import\s*\{[^}]*\b(Menu|ContextMenu|TieredMenu)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})
