import assert from "node:assert/strict"
import test from "node:test"
import { eventFiltersIntegration } from "@sentry/vue"
import { customerSentryFilters, isIosChromeInjectedRecursion, sentryIgnoreErrors } from "../../resources/js/Composables/sentryNoise.ts"

const ignored = (message: string) => sentryIgnoreErrors.some((pattern) => (typeof pattern === "string" ? message.includes(pattern) : pattern.test(message)))

test("third party and deploy noise is dropped", () => {
	for (const message of [
		"ReferenceError: fbq is not defined",
		"ReferenceError: Can't find variable: pintrk",
		"Error: Error invoking postMessage: Java object is gone",
		"TypeError: Failed to fetch dynamically imported module: https://www.ancientwisdom.biz/iris/assets/ProductSoundButton-DP8H_2We.js",
		"Network Error",
		"Network error (https://www.example.com/app/dashboard)",
		"HttpNetworkError: Network error (https://www.example.com/app/models/transaction/1)",
		"HTTP Client Error with status code: 503",
		"Request failed with status code 503",
	]) {
		assert.ok(ignored(message), message)
	}
})

test("our own errors still reach sentry", () => {
	for (const message of [
		"TypeError: Cannot read properties of null (reading 'text')",
		"ReferenceError: product is not defined",
		"Request failed with status code 500",
		"ReferenceError: richSnippetReviewsWidgets is not defined",
	]) {
		assert.ok(!ignored(message), message)
	}
})

const recursion = { exception: { values: [{ type: "RangeError", value: "Maximum call stack size exceeded." }] } }

test("the recursion iOS Chrome and the Google app inject is dropped, ours still reports", () => {
	assert.ok(isIosChromeInjectedRecursion(recursion, "Mozilla/5.0 (iPhone; CPU iPhone OS 26_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/141.0 Mobile/15E148 Safari/604.1"))
	assert.ok(isIosChromeInjectedRecursion(recursion, "Mozilla/5.0 (iPhone; CPU iPhone OS 26_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) GSA/443.5.997327796 Mobile/15E148 Safari/604.1"))
	assert.ok(!isIosChromeInjectedRecursion(recursion, "Mozilla/5.0 (iPhone; CPU iPhone OS 26_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Mobile/15E148 Safari/604.1"))
	assert.ok(!isIosChromeInjectedRecursion({ exception: { values: [{ type: "TypeError", value: "x is undefined" }] } }, "CriOS/141.0"))
	assert.ok(isIosChromeInjectedRecursion({ exception: { values: [{ type: "Error", value: "RangeError: Maximum call stack size exceeded." }] } }, "CriOS/137.0"))
})

const shop = "https://www.ancientwisdom.biz"
const ourChunk = `${shop}/iris/assets/app-iris-BVoJOMY7.js`

const customerEvent = (type: string, value: string, files: string[] = [], functionName?: string, serialized?: object) => ({
	exception: { values: [{ type, value, stacktrace: files.length ? { frames: files.map((filename) => ({ filename, function: functionName })) } : undefined }] },
	...(serialized ? { extra: { __serialized__: serialized } } : {}),
})

const reachesSentry = (event: any): boolean => {
	const client = { getOptions: () => customerSentryFilters } as any
	const filters = eventFiltersIntegration()
	filters.setup?.(client)
	return filters.processEvent!(event, {}, client) !== null && customerSentryFilters.beforeSend(event) !== null
}

test("noise from extensions, in-app browsers and third party scripts is dropped in the customer apps", () => {
	for (const event of [
		customerEvent("TypeError", "x is undefined", [ourChunk, "chrome-extension://abcdef/content.js"]),
		customerEvent("TypeError", "c.isActive is not a function", [ourChunk, `${shop}/gtg/IMIbIa_xS3CA7`]),
		customerEvent("TypeError", "null is not an object (evaluating 'a[Vd]')", ["https://translate.googleapis.com/_/translate_http/_/js/m=el_main"]),
		customerEvent("TypeError", "null is not an object (evaluating 'tn.sequence')", ["https://scripts.clarity.ms/0.8.78/clarity.js"]),
		customerEvent("TypeError", "null is not an object (evaluating 't.parentNode.removeChild')", [ourChunk, "https://cdn.cookie-script.com/s/d689.js"]),
		customerEvent("InvalidAccessError", "The object does not support the operation or argument.", [`${shop}/app/login`, "[native code]"], "dispatchToBridge"),
		customerEvent("UnhandledRejection", "Object captured as promise rejection with keys: message, stack", [], undefined, { stack: "Error\n at chrome-extension://hklh/content.js:2:1" }),
		customerEvent("UnhandledRejection", "Object captured as promise rejection with keys: code, data, message", [], undefined, { code: -32603, message: "Attempting to use a disconnected port object" }),
		customerEvent("Error", `Unable to preload CSS for ${shop}/iris/assets/Drawer-JIdIgVlZ.css`, [ourChunk]),
		customerEvent("Error", "Async component timed out after 30000ms.", [ourChunk]),
		customerEvent("Error", "Failed to load the Google 3P Authorization JavaScript Library."),
		customerEvent("UnhandledRejection", "Non-Error promise rejection captured with value: Object Not Found Matching Id:5, MethodName:update, ParamCount:4"),
		customerEvent("TypeError", "undefined is not an object (evaluating 'window.webkit.messageHandlers')", [`${shop}/`]),
		customerEvent("ReferenceError", "Can't find variable: EmptyRanges", ["undefined"]),
		customerEvent("ReferenceError", "_0x560c6c is not defined", ["<anonymous>"]),
		customerEvent("Error", "Ma", [`${shop}/app/basket`]),
		customerEvent("Error", "Error: ra", [`${shop}/`]),
		customerEvent("CustomEvent", "Event `CustomEvent` (type=unhandledrejection) captured as promise rejection"),
	]) {
		assert.ok(!reachesSentry(event), event.exception.values[0].value)
	}
})

test("errors of our own bundle, of page content and of the card form still reach sentry", () => {
	for (const event of [
		customerEvent("TypeError", "Cannot read properties of null (reading 'style')", [ourChunk]),
		customerEvent("TypeError", "Cannot read properties of null (reading 'style')", [`${shop}/gtg/IMIbIa_xS3CA7`, ourChunk]),
		customerEvent("TypeError", "Cannot read properties of undefined (reading 'color')", [`${shop}/retina/assets/start-up-DLgjCSG0.js`]),
		customerEvent("TypeError", "r.encodeInto is not a function", [ourChunk]),
		customerEvent("TypeError", "Object.hasOwn is not a function", [ourChunk]),
		customerEvent("SyntaxError", "Failed to execute 'appendChild' on 'Node': Identifier 'ZONES' has already been declared", [ourChunk]),
		customerEvent("TypeError", "Cannot read properties of null (reading 'style')", ["<anonymous>"]),
		customerEvent("InvalidAccessError", "The object does not support the operation or argument.", [ourChunk], "abort"),
		customerEvent("CheckoutLoaderError", "[Integration]: CheckoutWebComponents did not load due to script failing [script_failed]", [ourChunk]),
		customerEvent("Error", "Material not found", [ourChunk]),
		customerEvent("UnhandledRejection", "Object captured as promise rejection with keys: message, stack", [], undefined, { message: "save failed", stack: `Error\n at ${ourChunk}:1:1` }),
	]) {
		assert.ok(reachesSentry(event), event.exception.values[0].value)
	}
})

test("browsers older than the build target do not report", () => {
	const event = customerEvent("TypeError", "t.replaceAll is not a function", [ourChunk])
	const replaceAll = Object.getOwnPropertyDescriptor(String.prototype, "replaceAll")!
	assert.ok(reachesSentry(event))
	delete (String.prototype as any).replaceAll
	try {
		assert.ok(!reachesSentry(event))
	} finally {
		Object.defineProperty(String.prototype, "replaceAll", replaceAll)
	}
})
