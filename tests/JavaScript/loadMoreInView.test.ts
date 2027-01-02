import assert from "node:assert/strict"
import test from "node:test"
import { createRenderer, h, nextTick, ref } from "vue"
import { useLoadMoreInView } from "../../resources/js/Composables/useLoadMoreInView.ts"

const observers: FakeObserver[] = []

class FakeObserver {
    isActive = false
    callback: (entries: { isIntersecting: boolean }[]) => void
    constructor(callback: FakeObserver["callback"]) {
        this.callback = callback
        observers.push(this)
    }
    observe() {
        this.isActive = true
    }
    disconnect() {
        this.isActive = false
    }
}

Object.assign(globalThis, { IntersectionObserver: FakeObserver })

const activeObservers = () => observers.filter((observer) => observer.isActive)
const markerInView = (isIntersecting = true) => activeObservers().forEach((observer) => observer.callback([{ isIntersecting }]))

const mountList = () => {
    observers.length = 0
    const links = ref<{ next: string | null } | null>(null)
    const loaded: string[] = []
    const { createApp } = createRenderer<any, any>({
        createElement: (tag) => ({ tag }),
        createText: () => ({}),
        createComment: () => ({}),
        insert: () => {},
        remove: () => {},
        patchProp: () => {},
        setText: () => {},
        setElementText: () => {},
        parentNode: () => null,
        nextSibling: () => null,
    })
    const app = createApp({
        setup() {
            const marker = ref(null)
            useLoadMoreInView(marker, links, (url) => loaded.push(url))

            return () => h("div", { ref: marker })
        },
    })
    app.mount({})

    return { app, links, loaded }
}

test("nothing is watched before the first page or after the last one", async () => {
    const { links } = mountList()
    await nextTick()
    assert.equal(activeObservers().length, 0)

    links.value = { next: null }
    await nextTick()
    assert.equal(activeObservers().length, 0)
})

test("the next page is loaded only when the marker comes into view", async () => {
    const { links, loaded } = mountList()
    links.value = { next: "/products?page=2" }
    await nextTick()

    markerInView(false)
    assert.deepEqual(loaded, [])

    markerInView()
    assert.deepEqual(loaded, ["/products?page=2"])
})

test("a new answer watches again, with its own next page", async () => {
    const { links, loaded } = mountList()
    links.value = { next: "/products?page=2" }
    await nextTick()
    markerInView()
    links.value = { next: "/products?page=3" }
    await nextTick()
    markerInView()

    assert.deepEqual(loaded, ["/products?page=2", "/products?page=3"])
    assert.equal(activeObservers().length, 1)
})

test("a refresh with the same next page still watches again", async () => {
    const { links } = mountList()
    links.value = { next: "/products?page=2" }
    await nextTick()
    links.value = { next: "/products?page=2" }
    await nextTick()

    assert.equal(observers.length, 2)
    assert.equal(activeObservers().length, 1)
})

test("nothing is watched after the list is closed", async () => {
    const { app, links } = mountList()
    links.value = { next: "/products?page=2" }
    await nextTick()
    app.unmount()

    assert.equal(activeObservers().length, 0)
})
