/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import assert from "node:assert/strict"
import { readdirSync, readFileSync } from "node:fs"
import { join } from "node:path"
import test, { afterEach } from "node:test"
import { anchorOf } from "../../resources/js/Composables/floatingAnchor.ts"
import { createConfirmationHost, useConfirm } from "../../resources/js/Composables/useConfirm.ts"

const confirm = useConfirm()
const mounted: ReturnType<typeof createConfirmationHost>[] = []

const mount = (kind: "dialog" | "popup", group?: string) => {
	const host = createConfirmationHost(kind, () => group)
	host.register()
	mounted.push(host)
	return host
}

afterEach(() => mounted.splice(0).forEach((host) => host.unregister()))

test("a request opens only the box of its group", () => {
	const orders = mount("dialog", "orders")
	const ungrouped = mount("dialog")
	confirm.require({ group: "orders", message: "Sure?" })
	assert.equal(orders.isVisible.value, true)
	assert.equal(orders.options.value.message, "Sure?")
	assert.equal(ungrouped.isVisible.value, false)
})

test("with a dialog and a popup in the same group, a target asks for the popup", () => {
	const popup = mount("popup")
	const dialog = mount("dialog")
	confirm.require({ target: {} as EventTarget })
	assert.deepEqual([popup.isVisible.value, dialog.isVisible.value], [true, false])
	confirm.close()
	confirm.require({})
	assert.deepEqual([popup.isVisible.value, dialog.isVisible.value], [false, true])
})

test("a dialog answers a request with a target when its group has no popup", () => {
	const dialog = mount("dialog", "confirm-delete")
	confirm.require({ group: "confirm-delete", target: {} as EventTarget })
	assert.equal(dialog.isVisible.value, true)
})

test("a popup in every table row opens once, and an unmounted one never", () => {
	const rows = [mount("popup", "row"), mount("popup", "row"), mount("popup", "row")]
	const opened = () => rows.map(({ isVisible }) => isVisible.value)
	confirm.require({ group: "row" })
	assert.deepEqual(opened(), [false, false, true])
	confirm.close()
	rows[2].unregister()
	confirm.require({ group: "row" })
	assert.deepEqual(opened(), [false, true, false])
})

test("each way out runs its own callback, once", () => {
	const host = mount("dialog")
	const calls: string[] = []
	const ask = () => confirm.require({
		accept: () => calls.push("accept"),
		reject: () => calls.push("reject"),
		onHide: () => calls.push("onHide"),
	})
	for (const leave of [host.accept, host.reject, host.dismiss]) {
		ask()
		leave()
		leave()
		assert.equal(host.isVisible.value, false)
	}
	ask()
	confirm.close()
	assert.deepEqual(calls, ["accept", "reject", "onHide"])
})

test("accepting may ask a second question in the same box", () => {
	const host = mount("dialog")
	confirm.require({ message: "first", accept: () => confirm.require({ message: "second" }) })
	host.accept()
	assert.equal(host.isVisible.value, true)
	assert.equal(host.options.value.message, "second")
})

test("a popup stays where its button was when the button is gone", () => {
	class FakeElement {
		isConnected = true
		box = { left: 10, top: 20 }
		getClientRects() { return this.isConnected ? [{}] : [] }
		getBoundingClientRect() { return this.box }
	}
	Object.assign(globalThis, { HTMLElement: FakeElement, DOMRect: class { left: number; constructor(left: number) { this.left = left } }, window: { innerWidth: 1000, innerHeight: 600 } })
	const button = new FakeElement()
	const anchor = anchorOf(button as any)
	button.box = { left: 30, top: 40 }
	assert.deepEqual(anchor.getBoundingClientRect(), { left: 30, top: 40 })
	button.isConnected = false
	button.box = { left: 0, top: 0 }
	assert.deepEqual(anchor.getBoundingClientRect(), { left: 30, top: 40 })
	assert.equal(anchorOf(null).getBoundingClientRect().left, 500)
})

test("nothing takes confirmations from PrimeVue", () => {
	const root = join(import.meta.dirname, "../../resources/js")
	const offenders = readdirSync(root, { recursive: true, encoding: "utf8" })
		.filter((file) => /\.(vue|ts|js)$/.test(file))
		.filter((file) => {
			const source = readFileSync(join(root, file), "utf8")
			return /["']primevue\/(useconfirm|confirm\w+)["']/.test(source)
				|| /import\s*\{[^}]*\b(useConfirm|ConfirmDialog|ConfirmPopup|ConfirmationService)\b[^}]*\}\s*from\s*["']primevue["']/.test(source)
		})
	assert.deepEqual(offenders, [])
})

test("a popup clears right, which the right-to-left stylesheet sets from left: 0", () => {
	const popup = readFileSync(join(import.meta.dirname, "../../resources/js/Components/Utils/ConfirmPopup.vue"), "utf8")
	assert.match(popup, /Object\.assign\(panel\.value\.style,.*right: "auto"/)
})
