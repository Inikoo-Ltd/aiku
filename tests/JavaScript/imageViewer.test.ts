/*
    * Author: Vika Aqordi
    * Created on: 2026-12-29 11:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test from "node:test"
import { clampZoom, isSideways, steppedZoom } from "../../resources/js/Composables/imageViewerTools.ts"

test("the zoom stays between the whole picture and five times its size", () => {
	assert.equal(steppedZoom(1, 1), 1.5)
	assert.equal(steppedZoom(1.2, -1), 1)
	assert.equal(steppedZoom(4.8, 1), 5)
	assert.equal(clampZoom(0.2), 1)
})

test("a picture is on its side after a quarter turn either way", () => {
	assert.deepEqual([0, 90, 180, 270, -90, -180].map(isSideways), [false, true, false, true, true, false])
})

test("nothing takes Image from PrimeVue", () => {
	const root = join(import.meta.dirname, "../../resources/js")
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/image["']/.test(source) || /import\s*\{[^}]*\bImage\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})
