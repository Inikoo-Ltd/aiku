import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { route } from "ziggy-js"
import { isPanelOpen, toggledPanels } from "../../resources/js/Composables/accordionContext.ts"
import { pageLinksFor, pageOfLink } from "../../resources/js/Composables/pageLinks.ts"
import { focusIndexFor } from "../../resources/js/Composables/rovingFocus.ts"

const tabKeys = { next: "ArrowRight", previous: "ArrowLeft" }

test("arrow keys go round the tabs, Home and End jump, other keys and other targets are left alone", () => {
    assert.equal(focusIndexFor("ArrowRight", 0, 3, tabKeys), 1)
    assert.equal(focusIndexFor("ArrowRight", 2, 3, tabKeys), 0)
    assert.equal(focusIndexFor("ArrowLeft", 0, 3, tabKeys), 2)
    assert.equal(focusIndexFor("Home", 2, 3, tabKeys), 0)
    assert.equal(focusIndexFor("End", 0, 3, tabKeys), 2)
    assert.equal(focusIndexFor("ArrowDown", 0, 3, tabKeys), null)
    assert.equal(focusIndexFor(" ", 0, 3, tabKeys), null)
    assert.equal(focusIndexFor("ArrowRight", -1, 3, tabKeys), null)
})

test("a single accordion keeps one panel open and closes it again", () => {
    assert.equal(toggledPanels(null, 0, false), 0)
    assert.equal(toggledPanels(0, 1, false), 1)
    assert.equal(toggledPanels(1, 1, false), null)
    assert.equal(isPanelOpen(null, 0), false)
    assert.equal(isPanelOpen(0, 0), true)
})

test("a multiple accordion adds and removes panels without changing the list it was given", () => {
    const open = ["0"]
    assert.deepEqual(toggledPanels(open, "1", true), ["0", "1"])
    assert.deepEqual(toggledPanels(open, "0", true), [])
    assert.deepEqual(toggledPanels(undefined, "0", true), ["0"])
    assert.deepEqual(open, ["0"])
})

test("the page is read from a server link and from our own link, and a dead link gives none", () => {
    assert.equal(pageOfLink("https://app.aiku.test/org/aw/agent-invoices?filter=unpaid&page=3"), 3)
    assert.equal(pageOfLink("https://app.aiku.test/org/aw/agent-invoices?per_page=50"), null)
    assert.equal(pageOfLink(pageLinksFor(1, 25, 60).next_page_url), 2)
    assert.equal(pageOfLink(null), null)
})

test("page links know the first and last page and the rows shown", () => {
    const first = pageLinksFor(1, 25, 60)
    assert.deepEqual([first.from, first.to, first.prev_page_url, first.links.length], [1, 25, null, 3])
    const last = pageLinksFor(3, 25, 60)
    assert.deepEqual([last.from, last.to, last.next_page_url], [51, 60, null])
    assert.deepEqual(last.links.map((link) => link.active), [false, false, true])
})

test("a search or a filter starts at page 1, and a cleared one leaves the address", () => {
    const pages = ["AgentInvoices", "AgentBarcodes", "StockDeliveryServiceInvoices"]
    const ziggy = {
        url: "https://aiku.test",
        port: null,
        defaults: {},
        routes: { invoices: { uri: "org/{organisation}/invoices", methods: ["GET"] } },
        location: { host: "aiku.test", pathname: "/org/aw/invoices", search: "?page=2&search=old" },
    }
    const router = route(undefined, undefined, undefined, ziggy as never)

    assert.equal(route("invoices", router.routeParams as never, true, ziggy as never), "https://aiku.test/org/aw/invoices")

    for (const page of pages) {
        const source = readFileSync(new URL(`../../resources/js/Pages/Grp/Org/Procurement/${page}.vue`, import.meta.url), "utf8")

        assert.match(source, /router\.get\(route\(route\(\)\.current\(\) as string, route\(\)\.routeParams\)/, page)
        assert.doesNotMatch(source, /route\(\)\.params/, page)
    }
})
