<script setup lang="ts">
import { getVersion } from "@tauri-apps/api/app"
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue"
import { AikuUnreachable } from "../api/http"
import { apiBaseUrl, appKey } from "../config"
import { LANGUAGES, locale, t, type LanguageCode } from "../i18n"
import { pickLanguageBeforeSignIn } from "../i18n/account"
import SelectMenu from "./SelectMenu.vue"

const languageOptions = LANGUAGES.map((language) => ({ value: language.code, label: language.name }))
import { checkBrowserSignIn, session, signIn, startBrowserSignIn } from "../session/session"
import { faKey, faShieldCheck } from "../icons"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

type Step = "credentials" | "code" | "browser"

const CODE_LENGTH = 6

const step = ref<Step>("credentials")
const username = ref("")
const password = ref("")
const code = ref("")
const isBusy = ref(false)
const problem = ref<string | null>(session.endedByServer ? t("You were signed out. Sign in again to carry on.") : null)
const codeInput = ref<HTMLInputElement | null>(null)

const canSendCredentials = computed(() => !!username.value.trim() && !!password.value && !isBusy.value)
const canSendCode = computed(() => code.value.length === CODE_LENGTH && !isBusy.value)

async function attemptSignIn(oneTimePassword?: string) {
    if (!appKey) {
        problem.value = t("This copy of Verba has no app key. Add VITE_AIKU_APP_KEY to .env.local and start it again.")
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        const result = await signIn(username.value.trim(), password.value, oneTimePassword)
        if (result.kind === "code-needed") {
            if (step.value === "code") {
                problem.value = t("That code did not work. Try the newest one.")
                code.value = ""
            } else {
                step.value = "code"
            }
        } else if (result.kind === "two-factor-setup-needed") {
            problem.value = t("Your account needs two-step sign-in set up first. Set it up in aiku, then sign in here.")
        } else if (result.kind === "app-key-rejected") {
            problem.value = t("aiku does not accept this copy of Verba. Ask for the current desktop app.")
        } else if (result.kind === "rejected") {
            problem.value = result.message
            if (step.value === "code") {
                code.value = ""
            }
        }
    } catch (error) {
        problem.value = error instanceof AikuUnreachable ? t("aiku could not be reached. Check your connection.") : t("Something went wrong. Try again.")
    } finally {
        isBusy.value = false
        if (step.value === "code") {
            await nextTick()
            codeInput.value?.focus()
        }
    }
}

function sendCredentials() {
    if (canSendCredentials.value) {
        void attemptSignIn()
    }
}

function sendCode() {
    if (canSendCode.value) {
        void attemptSignIn(code.value)
    }
}

function onCodeInput() {
    code.value = code.value.replace(/\D/g, "").slice(0, CODE_LENGTH)
    if (code.value.length === CODE_LENGTH) {
        sendCode()
    }
}

function useAnotherAccount() {
    step.value = "credentials"
    password.value = ""
    code.value = ""
    problem.value = null
}

const openPasswordReset = () => openUrl(apiBaseUrl)

const BROWSER_CHECK_MS = 3000

const browserSignIn = ref<{ requestId: string, pollSecret: string, code: string, approveUrl: string } | null>(null)
let browserCheckTimer: ReturnType<typeof setTimeout> | undefined

async function signInWithPasskey() {
    if (!appKey) {
        problem.value = t("This copy of Verba has no app key. Add VITE_AIKU_APP_KEY to .env.local and start it again.")
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        const started = await startBrowserSignIn()
        browserSignIn.value = { requestId: started.request_id, pollSecret: started.poll_secret, code: started.code, approveUrl: started.approve_url }
        step.value = "browser"
        scheduleBrowserCheck()
        await openUrl(started.approve_url).catch(() => {
            problem.value = t("Your browser did not open. Click Open the browser again.")
        })
    } catch (error) {
        problem.value = error instanceof AikuUnreachable ? t("aiku could not be reached. Check your connection.") : t("Something went wrong. Try again.")
    } finally {
        isBusy.value = false
    }
}

function scheduleBrowserCheck() {
    clearTimeout(browserCheckTimer)
    browserCheckTimer = setTimeout(() => void checkBrowser(), BROWSER_CHECK_MS)
}

async function checkBrowser() {
    const waiting = browserSignIn.value
    if (!waiting || step.value !== "browser") {
        return
    }
    try {
        const result = await checkBrowserSignIn(waiting.requestId, waiting.pollSecret)
        if (result.kind === "expired") {
            stopBrowserSignIn()
            problem.value = t("That sign-in expired. Start again.")
            return
        }
        if (result.kind === "pending" && browserSignIn.value === waiting) {
            scheduleBrowserCheck()
        }
    } catch {
        if (browserSignIn.value === waiting) {
            scheduleBrowserCheck()
        }
    }
}

function stopBrowserSignIn() {
    clearTimeout(browserCheckTimer)
    problem.value = null
    browserSignIn.value = null
    step.value = "credentials"
}

const openBrowserAgain = () => browserSignIn.value && openUrl(browserSignIn.value.approveUrl)

onBeforeUnmount(() => clearTimeout(browserCheckTimer))

const appVersion = ref("")
onMounted(async () => {
    appVersion.value = await getVersion().catch(() => "")
})
</script>

<template>
    <main class="sign-in" data-tauri-drag-region>
        <form v-if="step === 'credentials'" class="card" @submit.prevent="sendCredentials">
            <VerbaLogo :has-unread="true" class="logo" />
            <h1>{{ t("Sign in to Verba") }}</h1>
            <button type="button" class="passkey" :disabled="isBusy" @click="signInWithPasskey">
                <Icon :icon="faKey" />{{ t("Sign in with passkey") }}
            </button>
            <p class="divider"><span>{{ t("or") }}</span></p>
            <p class="hint">{{ t("Use your aiku username and password.") }}</p>
            <label>
                <span>{{ t("Username") }} <span class="required">*</span></span>
                <input v-model="username" autocomplete="username" autofocus>
            </label>
            <label>
                <span>{{ t("Password") }} <span class="required">*</span></span>
                <input v-model="password" type="password" autocomplete="current-password">
            </label>
            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
            <button type="submit" class="primary" :disabled="!canSendCredentials">{{ isBusy ? t("Signing in…") : t("Sign in") }}</button>
            <button type="button" class="link" @click="openPasswordReset">{{ t("Forgot your password? Reset it in aiku") }}</button>
            <p class="footnote">{{ t("Verba stays signed in on this computer. The key is kept in the system keychain, and what Verba keeps on disk is encrypted.") }}</p>
            <div class="language-row">
                <SelectMenu :model-value="locale" :label="t('Language')" :options="languageOptions" searchable @update:model-value="pickLanguageBeforeSignIn($event as LanguageCode)" />
            </div>
            <p v-if="appVersion" class="version">{{ t("Version :version", { version: appVersion }) }}</p>
        </form>

        <div v-else-if="step === 'browser' && browserSignIn" class="card">
            <div class="shield" aria-hidden="true">
                <Icon :icon="faKey" />
            </div>
            <h1>{{ t("Finish in your browser") }}</h1>
            <p class="hint">{{ t("Type this code in your browser. If aiku asks you to sign in first, you can use your passkey.") }}</p>
            <p class="code shown-code" aria-live="polite">{{ browserSignIn.code }}</p>
            <p class="waiting">{{ t("Waiting for your browser…") }}</p>
            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
            <button type="button" class="link" @click="openBrowserAgain">{{ t("Open the browser again") }}</button>
            <button type="button" class="link" @click="stopBrowserSignIn">{{ t("Cancel") }}</button>
        </div>

        <form v-else class="card" @submit.prevent="sendCode">
            <div class="shield" aria-hidden="true">
                <Icon :icon="faShieldCheck" />
            </div>
            <h1>{{ t("Enter your code") }}</h1>
            <p class="hint">{{ t("Open your authenticator app and type the 6-digit code for :username.", { username: username.trim() }) }}</p>
            <label class="code-label">
                <span class="visually-hidden">{{ t("Code from your authenticator app") }}</span>
                <input
                    ref="codeInput"
                    v-model="code"
                    class="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    :maxlength="CODE_LENGTH"
                    placeholder="000000"
                    :disabled="isBusy"
                    @input="onCodeInput"
                >
            </label>
            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
            <button type="submit" class="primary" :disabled="!canSendCode">{{ isBusy ? t("Checking…") : t("Verify") }}</button>
            <button type="button" class="link" @click="useAnotherAccount">{{ t("← Use another account") }}</button>
        </form>
    </main>
</template>

<style scoped>
.sign-in {
    flex: 1;
    min-height: 0;
    display: flex;
    background: var(--surface);
    overflow-x: hidden;
    overflow-y: auto;
}

.language-row {
    display: flex;
    justify-content: center;
}

.card {
    flex: 1;
    min-width: 0;
    width: 100%;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 14px;
    padding: 40px 36px 28px;
}

.logo {
    font-size: 56px;
    align-self: center;
}

.shield {
    align-self: center;
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: #f1ecff;
    display: grid;
    place-items: center;
}

.shield {
    font-size: 30px;
    color: #7c5cff;
}

h1 {
    margin: 0;
    text-align: center;
    font-size: 24px;
    font-weight: 900;
}

.hint,
.footnote {
    margin: 0;
    text-align: center;
    color: var(--chat-muted);
    font-size: 14px;
}

.footnote {
    font-size: 12px;
}

.version {
    margin: 0;
    text-align: center;
    color: var(--chat-muted);
    font-size: 11px;
}

label {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
    font-weight: 700;
}

.required {
    color: #e01e5a;
}

input {
    width: 100%;
    min-width: 0;
    font-weight: 400;
    padding: 9px 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
}

.code {
    text-align: center;
    font-size: 28px;
    font-weight: 700;
    letter-spacing: 0.35em;
    text-indent: 0.35em;
    padding: 12px 8px;
}

.code::placeholder {
    color: #d5d3dc;
}

.visually-hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
}

.problem {
    margin: 0;
    color: #b4233f;
    font-size: 13px;
    text-align: center;
}

.primary {
    border: 0;
    background: #007a5a;
    color: #ffffff;
    border-radius: 8px;
    padding: 11px;
    font-weight: 900;
}

.primary:disabled {
    opacity: 0.55;
    cursor: default;
}

.passkey {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    color: inherit;
    border-radius: 8px;
    padding: 11px;
    font-weight: 900;
}

.passkey:disabled {
    opacity: 0.55;
    cursor: default;
}

.divider {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--chat-muted);
    font-size: 12px;
}

.divider::before,
.divider::after {
    content: "";
    flex: 1;
    border-top: 1px solid var(--chat-line-strong);
}

.shown-code {
    margin: 0;
    border: 1px dashed var(--chat-line-strong);
    border-radius: 8px;
    user-select: all;
}

.waiting {
    margin: 0;
    text-align: center;
    color: var(--chat-muted);
    font-size: 13px;
}

.link {
    border: 0;
    background: transparent;
    color: var(--link);
    font-size: 13px;
}
</style>
