import { reactive } from "vue"
import { useAcceptLanguage, useBearerToken, whenSessionEnds } from "../api/http"
import { locale } from "../i18n"
import { followAccountLanguage as useAccountLanguage } from "../i18n/account"
import { loadProfile, signIn as requestSignIn, signOut as requestSignOut, type SignInResult } from "../api/verba"
import type { SignedInUser } from "../api/types"
import { forgetSecret, readSecret, storeSecret } from "./keychain"
import { forgetRememberedSidebarTheme } from "../theme/themes"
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
        await storeSecret("session-token", result.token)
        await keepEncrypted("user", result.user)
        useBearerToken(result.token)
        session.user = result.user
        session.endedByServer = false
        session.status = "signed-in"
        void followAccountLanguage()
    }
    return result
}

async function clearSession() {
    useBearerToken(null)
    await forgetSecret("session-token")
    await emptyVault()
    forgetRememberedSidebarTheme()
    session.user = null
    session.status = "signed-out"
}

export async function signOut() {
    await requestSignOut().catch(() => undefined)
    await clearSession()
}

whenSessionEnds(() => {
    session.endedByServer = true
    void clearSession()
})
