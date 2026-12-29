import { reactive } from "vue"
import { useAcceptLanguage, useBearerToken, whenSessionEnds } from "../api/http"
import { locale } from "../i18n"
import { followAccountLanguage as useAccountLanguage } from "../i18n/account"
import { checkBrowserSignIn as requestBrowserSignInCheck, loadProfile, signIn as requestSignIn, signOut as requestSignOut, startBrowserSignIn as requestBrowserSignIn, type BrowserSignInCheck, type SignInResult } from "../api/verba"
import type { SignedInUser } from "../api/types"
import { closeNotes } from "../desktop/notesView"
import { forgetSecret, readSecret, storeSecret } from "./keychain"
import { forgetRememberedSidebarTheme } from "../theme/themes"
import { forgetCallBackground } from "../state/callBackground"
import { emptyVault, keepEncrypted, readEncrypted } from "./localVault"

type SessionStatus = "starting" | "signed-out" | "signed-in"

export const session = reactive({
    status: "starting" as SessionStatus,
    user: null as SignedInUser | null,
    endedByServer: false,
})

const deviceName = () => `Verba Desktop (${navigator.platform || "computer"})`

async function followAccountLanguage() {
    try {
        const profile = await loadProfile()
        await useAccountLanguage(profile.language?.code)
    } catch {
        return
    }
}

export async function resumeSession() {
    const token = await readSecret("session-token")
    const user = token ? await readEncrypted<SignedInUser>("user") : null
    if (!token || !user) {
        session.status = "signed-out"
        return
    }
    useBearerToken(token)
    useAcceptLanguage(locale.value)
    session.user = user
    session.status = "signed-in"
    void followAccountLanguage()
}

export async function signIn(username: string, password: string, oneTimePassword?: string): Promise<SignInResult> {
    const result = await requestSignIn(username, password, deviceName(), oneTimePassword)
    if (result.kind === "signed-in") {
        await keepSignedIn(result.token, result.user)
    }
    return result
}

export const startBrowserSignIn = () => requestBrowserSignIn(deviceName())

export async function checkBrowserSignIn(requestId: string, pollSecret: string): Promise<BrowserSignInCheck> {
    const result = await requestBrowserSignInCheck(requestId, pollSecret)
    if (result.kind === "signed-in") {
        await keepSignedIn(result.token, result.user)
    }
    return result
}

async function keepSignedIn(token: string, user: SignedInUser) {
    await storeSecret("session-token", token)
    await keepEncrypted("user", user)
    useBearerToken(token)
    session.user = user
    session.endedByServer = false
    session.status = "signed-in"
    void followAccountLanguage()
}

async function clearSession() {
    useBearerToken(null)
    const isClosed = closeSession().catch(() => undefined)
    await closeNotes()
    await forgetSecret("session-token")
    await isClosed
    await emptyVault()
    await forgetCallsOfThisPerson()
    forgetRememberedSidebarTheme()
    session.user = null
    session.status = "signed-out"
}

async function forgetCallsOfThisPerson() {
    localStorage.removeItem("verba.made-meetings")
    localStorage.removeItem("verba.notes.closed-categories")
    await forgetCallBackground().catch(() => undefined)
}

let closeSession = async () => undefined as void

export function whenClearingSession(task: () => Promise<void>) {
    closeSession = task
}

const beforeSignOut: Array<() => Promise<void>> = []

export function whenSigningOut(task: () => Promise<void>) {
    beforeSignOut.push(task)
}

export async function signOut() {
    for (const task of beforeSignOut) {
        await task().catch(() => undefined)
    }
    await closeNotes()
    await requestSignOut().catch(() => undefined)
    await clearSession()
}

whenSessionEnds(() => {
    session.endedByServer = true
    void clearSession()
})
