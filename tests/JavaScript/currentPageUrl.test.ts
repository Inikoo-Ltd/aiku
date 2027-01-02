import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import test from "node:test"
import { route as npmRoute } from "ziggy-js"
import { currentPageUrl } from "../../resources/js/Composables/currentPageUrl.ts"

const routesScript = { exports: {} as any }
new Function("module", "exports", readFileSync(new URL("../../vendor/tightenco/ziggy/dist/route.umd.js", import.meta.url), "utf8"))(routesScript, routesScript.exports)

const location = { host: "aiku.test", pathname: "/org/aw/invoices", search: "?page=2&search=old&organisation=sk" }
const Ziggy = {
    url: "https://aiku.test",
    port: null,
    defaults: {},
    routes: { invoices: { uri: "org/{organisation}/invoices", methods: ["GET", "HEAD"] } },
}
Object.assign(globalThis, { window: { location }, Ziggy })

for (const [name, route] of [["the @routes script", routesScript.exports], ["the npm package", npmRoute]] as const) {
    test(`with ${name} the address of the page has its path and nothing of its query`, () => {
        Object.assign(globalThis, { route })

        assert.equal(currentPageUrl(), "https://aiku.test/org/aw/invoices")
    })
}

for (const page of ["AgentInvoices", "AgentBarcodes", "StockDeliveryServiceInvoices"]) {
    test(`${page} reloads from the address without its query`, () => {
        const source = readFileSync(new URL(`../../resources/js/Pages/Grp/Org/Procurement/${page}.vue`, import.meta.url), "utf8")

        assert.match(source, /router\.get\(currentPageUrl\(\), parameters/)
    })
}
