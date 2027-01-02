// Errors that are not ours to fix: tag manager pixels firing before (or without) their base code,
// in-app browser bridges, browser extensions, chunks of a release that was replaced while the page
// was open, the network dropping, and the moments of a deploy when the app answers 503.
export const sentryIgnoreErrors: (string | RegExp)[] = [
    /\b(fbq|pintrk|ttq|gtag|_learnq)\b.*(is not defined|Can't find variable)|(Can't find variable|is not defined).*\b(fbq|pintrk|ttq|gtag|_learnq)\b/,
    /Java object is gone/,
    /Failed to fetch dynamically imported module/,
    /Importing a module script failed/,
    /error loading dynamically imported module/,
    /^(AxiosError: )?Network Error$/,
    /^(HttpNetworkError: )?Network error \(https?:\/\//,
    /status code:? 503$/,
]

export const sentryDenyUrls: RegExp[] = [
    /^(chrome|moz|safari|safari-web|ms-browser)-extension:\/\//,
    /^iabjs:\/\//,
]

type SentryExceptionEvent = {
    exception?: { values?: { type?: string, value?: string, stacktrace?: { frames?: { function?: string }[] } }[] }
    extra?: Record<string, unknown>
}

export const isIosChromeInjectedRecursion = (event: SentryExceptionEvent, userAgent: string): boolean =>
    /\b(CriOS|GSA)\//.test(userAgent)
    && (event.exception?.values ?? []).some((exception) => /RangeError: Maximum call stack size exceeded/.test(`${exception.type}: ${exception.value}`))

const isFromFacebookInAppBridge = (event: SentryExceptionEvent): boolean =>
    (event.exception?.values ?? []).some((exception) => exception.stacktrace?.frames?.some((frame) => frame.function === "dispatchToBridge"))

const isExtensionRejection = (event: SentryExceptionEvent): boolean =>
    /-extension:\/\/|disconnected port object/.test(JSON.stringify(event.extra?.__serialized__ ?? ""))

const isBrowserOlderThanBuildTarget = (): boolean => !("replaceAll" in String.prototype)

export const customerSentryFilters = {
    ignoreErrors: [
        ...sentryIgnoreErrors,
        /Unable to preload CSS for /,
        /Async component timed out after \d+ms/,
        /Failed to load the Google 3P Authorization JavaScript Library/,
        /window\.webkit\.messageHandlers/,
        /Invalid call to runtime\.sendMessage\(\)/,
        /feature named `pageContext` was not found/,
        /Object Not Found Matching Id:\d+, MethodName:\w+, ParamCount:\d+/,
        /ResizeObserver loop limit exceeded/,
        /Can't find variable: (EmptyRanges|sznIVA)$/,
        /\b_0x[0-9a-f]+ is not defined$/,
        /^(Error: )?(Ma|ra)$/,
        /Error is not extensible$/,
        /Cannot redefine property: message$/,
        /Cannot add property status, object is not extensible$/,
        /"app" is not valid JSON$/,
        /Event `CustomEvent` \(type=unhandledrejection\) captured as promise rejection/,
        /Junk found after end of compressed data|The compressed data was not valid/,
    ],
    denyUrls: [
        ...sentryDenyUrls,
        /^https:\/\/[^/]+\/gtg\//,
        /^https:\/\/translate\.googleapis\.com\//,
        /^https:\/\/scripts\.clarity\.ms\//,
        /^https:\/\/cdn\.cookie-script\.com\//,
        /^https:\/\/[^/]*gstatic\.com\/call-tracking\//,
    ],
    beforeSend: <T extends SentryExceptionEvent>(event: T): T | null =>
        isBrowserOlderThanBuildTarget()
        || isIosChromeInjectedRecursion(event, navigator.userAgent)
        || isFromFacebookInAppBridge(event)
        || isExtensionRejection(event)
            ? null
            : event,
}
