<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, ref } from "vue"
import { AikuUnreachable } from "../api/http"
import { apiBaseUrl, appKey } from "../config"
import { LANGUAGES, locale, t, type LanguageCode } from "../i18n"
import { pickLanguageBeforeSignIn } from "../i18n/account"
import SelectMenu from "./SelectMenu.vue"

const languageOptions = LANGUAGES.map((language) => ({ value: language.code, label: language.name }))
import { session, signIn } from "../session/session"
import { faShieldCheck } from "../icons"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

type Step = "credentials" | "code"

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
</script>

<template>
    <main class="sign-in" data-tauri-drag-region>
        <form v-if="step === 'credentials'" class="card" @submit.prevent="sendCredentials">
            <VerbaLogo :has-unread="true" class="logo" />
            <h1>{{ t("Sign in to Verba") }}</h1>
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
        </form>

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

.link {
    border: 0;
    background: transparent;
    color: var(--link);
    font-size: 13px;
}
</style>
