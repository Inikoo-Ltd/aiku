/*
    * Author: Vika Aqordi
    * Created on: 2026-12-29 09:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test from "node:test"

const root = join(import.meta.dirname, "../../resources/js")

test("nothing takes Drawer from PrimeVue", () => {
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/drawer["']/.test(source) || /import\s*\{[^}]*\bDrawer\b[^}]*\}\s*from\s*["']primevue["']/.test(source) || source.includes("p-drawer")
		})
	assert.deepEqual(offenders, [])
})

test("a drawer is our Dialog that closes on a press outside and is never dragged by its header", () => {
	const source = readFileSync(join(root, "Components/Utils/Drawer.vue"), "utf8")
	assert.match(source, /import Dialog from "@\/Components\/Utils\/Dialog\.vue"/)
	assert.match(source, /dismissable: true,/)
	assert.match(source, /:draggable="false"/)
})
