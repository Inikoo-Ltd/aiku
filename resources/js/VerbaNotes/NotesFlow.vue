<script setup lang="ts">
import { computed, ref } from "vue"
import { faCheck, faCopy, faTimes, faTrashAlt } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PassphraseChooser from "@/VerbaNotes/PassphraseChooser.vue"
import SecretField from "@/VerbaNotes/SecretField.vue"
import { makeKey, openKey, type Secret } from "@/VerbaNotes/noteCrypto"
import { checkSecretForReset, copyText, errorText, forgetRecoveryKey, lockedKey, newPassphrase, page, recoveryKeyJustUsed, resetKey, setUp, startOver, state } from "@/VerbaNotes/notesStore"

const flow = state.flow!
const justUsed = recoveryKeyJustUsed()

const step = ref<"secret" | "passphrase" | "recovery" | "startover">(
    flow === "setup" ? "passphrase" : flow === "startover" ? "startover" : flow === "change" && justUsed ? "passphrase" : "secret",
)
const busy = ref(false)
const error = ref("")
const typed = ref("")
const withRecoveryKey = ref(false)
const signOutDevices = ref(false)
const recoveryKey = ref("")
const isCopied = ref(false)
const isSaved = ref(false)
const confirmation = ref("")

let secret: Secret | null = justUsed ? { recoveryKey: justUsed } : null
let old: Awaited<ReturnType<typeof checkSecretForReset>> | null = null
let made: Awaited<ReturnType<typeof makeKey>> | null = null

const title = computed(() => {
    if (flow === "change") {
        return justUsed ? ctrans("Choose a new passphrase") : ctrans("Change passphrase")
    }

    return { setup: ctrans("Hidden"), reset: ctrans("Reset my notes key"), startover: ctrans("Start over") }[flow]
})

const run = async (task: () => Promise<unknown>) => {
    busy.value = true
    error.value = ""
    try {
        await task()
    } catch (caught) {
        error.value = errorText(caught)
    }
    busy.value = false
}

const close = () => {
    forgetRecoveryKey()
    state.flow = null
}

const useSecret = () => run(async () => {
    secret = withRecoveryKey.value ? { recoveryKey: typed.value } : { passphrase: typed.value }
    if (flow === "reset") {
        old = await checkSecretForReset(secret)
    } else {
        await openKey(await lockedKey(), secret, page.user_id)
    }
    step.value = "passphrase"
})

const choose = (passphrase: string) => run(async () => {
    if (flow === "change") {
        await newPassphrase(secret!, passphrase)
        close()
        return
    }
    made = await makeKey(passphrase, page.user_id)
    recoveryKey.value = made.recoveryKey
    step.value = "recovery"
})

const copy = () => run(async () => {
    await copyText(recoveryKey.value, true)
    isCopied.value = true
})

const done = () => run(async () => {
    if (flow === "setup") {
        await setUp(made!.locked, made!.open)
    } else {
        await resetKey(old!, made!.locked, made!.open, signOutDevices.value)
    }
})
</script>

<template>
    <h1 class="text-2xl font-bold text-[var(--desk-strong)]">{{ title }}</h1>

    <p v-if="flow === 'change'" class="text-sm">{{ ctrans("If somebody else may know your passphrase, use Reset my notes key instead.") }}</p>

    <form v-if="step === 'secret'" class="flex flex-col gap-y-3" @submit.prevent="useSecret">
        <template v-if="flow === 'reset'">
            <p class="text-sm">{{ ctrans("Change any passwords you kept in your hidden notes, because a thief may have read them.") }}</p>
            <label class="flex items-start gap-x-2 text-sm">
                <input v-model="signOutDevices" type="checkbox" class="notes-check mt-0.5" />
                <span>{{ ctrans("Sign out my other apps") }}<br /><span class="text-xs opacity-80">{{ ctrans("Web browsers stay signed in.") }}</span></span>
            </label>
        </template>
        <SecretField
            :key="String(withRecoveryKey)"
            v-model="typed"
            :label="withRecoveryKey ? ctrans('Recovery key') : ctrans('Current passphrase')"
            :plain="withRecoveryKey" />
        <button type="button" class="self-start text-sm text-[var(--app-accent)] underline" @click="withRecoveryKey = !withRecoveryKey, typed = ''">
            {{ withRecoveryKey ? ctrans("Use the passphrase") : ctrans("Use the recovery key") }}
        </button>
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
        <Button type="primary" full native-type="submit" :icon="faCheck" :label="ctrans('Continue')" :loading="busy" :disabled="!typed" />
    </form>

    <template v-else-if="step === 'passphrase'">
        <PassphraseChooser :busy="busy" @chosen="choose" />
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
    </template>

    <template v-else-if="step === 'recovery'">
        <h2 class="text-lg font-bold text-[var(--desk-strong)]">{{ ctrans("Your recovery key") }}</h2>
        <p class="select-all break-words rounded-md bg-[var(--desk-chip)] p-3 font-mono text-[var(--desk-strong)]">{{ recoveryKey }}</p>
        <Button type="tertiary" class="self-start" :icon="faCopy" :label="isCopied ? ctrans('Copied') : ctrans('Copy')" @click="copy" />
        <p class="text-sm">{{ ctrans("If you forget the passphrase, this key is the only way back. If you lose both, your hidden notes are gone for everyone.") }}</p>
        <label class="flex items-center gap-x-2 text-sm">
            <input v-model="isSaved" type="checkbox" class="notes-check" />{{ ctrans("I have saved it somewhere safe") }}
        </label>
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
        <Button type="primary" full :icon="faCheck" :label="ctrans('Done')" :disabled="!isSaved" :loading="busy" @click="done" />
    </template>

    <form v-else class="flex flex-col gap-y-3" @submit.prevent="confirmation === 'DELETE' && run(startOver)">
        <label class="flex flex-col gap-y-1 text-sm">
            <span>{{ ctrans("Every hidden note is deleted for good. Type DELETE to go on.") }} <span class="text-red-500">*</span></span>
            <input v-model="confirmation" type="text" autocomplete="off" spellcheck="false" class="notes-input" />
        </label>
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
        <Button type="tertiary" full native-type="submit" :icon="faTrashAlt" :label="ctrans('Delete all hidden notes')" :disabled="confirmation !== 'DELETE'" :loading="busy" />
    </form>

    <Button type="tertiary" full :icon="faTimes" :label="flow === 'change' && justUsed ? ctrans('Not now') : ctrans('Cancel')" :disabled="busy" @click="close" />
</template>
