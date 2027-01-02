import assert from "node:assert/strict"
import test from "node:test"
import { replaceDeniedLocalStorage } from "../../resources/js/Composables/storageFallback.ts"

const worksAsStorage = (storage: Storage) => {
	assert.equal(storage.getItem("iris"), null)
	storage.setItem("iris", "{}")
	assert.equal(storage.getItem("iris"), "{}")
	assert.equal(storage.length, 1)
	assert.equal(storage.key(0), "iris")
	storage.removeItem("iris")
	assert.equal(storage.getItem("iris"), null)
	storage.setItem("iris", "{}")
	storage.clear()
	assert.equal(storage.length, 0)
}

const denied = { configurable: true, get: () => { throw new Error("Access is denied for this document.") } }

test("local storage the browser refuses or does not have is kept in memory for the page", () => {
	for (const unusable of [denied, { configurable: true, value: null }]) {
		const pageWindow = Object.defineProperty({}, "localStorage", unusable) as Window
		replaceDeniedLocalStorage(pageWindow)
		worksAsStorage(pageWindow.localStorage)
	}
})

test("session storage stays refused, because the checks that reload a page only once stop when it throws", () => {
	const pageWindow = Object.defineProperties({}, { localStorage: denied, sessionStorage: denied }) as Window
	replaceDeniedLocalStorage(pageWindow)
	assert.throws(() => pageWindow.sessionStorage)
})

test("local storage that works is left alone", () => {
	const localStorage = { getItem: () => "kept" } as unknown as Storage
	const pageWindow = { localStorage }
	replaceDeniedLocalStorage(pageWindow)
	assert.equal(pageWindow.localStorage, localStorage)
})
