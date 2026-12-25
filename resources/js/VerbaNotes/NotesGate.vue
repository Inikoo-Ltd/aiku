<script setup lang="ts">
import { ref, watch } from "vue"
import { faCheck, faLockOpen, faPlus } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SecretField from "@/VerbaNotes/SecretField.vue"
import { errorText, startAgain, startSetup, state, unlock } from "@/VerbaNotes/notesStore"

const secret = ref("")
const withRecoveryKey = ref(false)
const error = ref("")
const busy = ref(false)

watch(withRecoveryKey, () => {
    secret.value = ""
    error.value = ""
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

const open = () => {
    if (secret.value) {
        run(() => unlock(withRecoveryKey.value ? { recoveryKey: secret.value } : { passphrase: secret.value }))
    }
}
</script>

<template>
    <h1 class="text-2xl font-bold text-[var(--desk-strong)]">{{ ctrans("Hidden") }}</h1>
    <p v-if="state.toHide" class="text-sm">{{ ctrans("Open the Hidden folder to put your note in it.") }}</p>
    <p v-if="state.keyChanged" class="rounded-md border border-amber-500 p-3 text-sm text-amber-600" role="alert">
        {{ ctrans("Your notes key changed. If you did not do this, tell the engineers.") }}
    </p>

    <template v-if="!state.info?.exists">
        <Button v-if="state.keyChanged" type="tertiary" full :icon="faCheck" :label="ctrans('I did this myself')" :loading="busy" @click="run(startAgain)" />
        <p v-if="!state.keyChanged">{{ ctrans("A locked folder for passwords and other secrets. Its notes are encrypted on your device, so nobody at work can open them, not even the engineers.") }}</p>
        <Button v-if="!state.keyChanged" type="primary" full :icon="faPlus" :label="ctrans('Set up')" :loading="busy" @click="run(startSetup)" />
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
    </template>

    <form v-else class="flex flex-col gap-y-3" @submit.prevent="open">
        <p>{{ ctrans("Did you set up Hidden on your phone? Open it there and tap Save my 7 words.") }}</p>
        <SecretField
            :key="String(withRecoveryKey)"
            v-model="secret"
            :label="withRecoveryKey ? ctrans('Recovery key') : ctrans('Passphrase')"
            :plain="withRecoveryKey" />
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
        <Button type="primary" full native-type="submit" :icon="faLockOpen" :label="ctrans('Unlock')" :loading="busy" />
        <button type="button" class="text-sm text-[var(--app-accent)] underline" @click="withRecoveryKey = !withRecoveryKey">
            {{ withRecoveryKey ? ctrans("Use the passphrase") : ctrans("Use the recovery key") }}
        </button>
        <button type="button" class="text-sm underline" @click="state.flow = 'startover'">{{ ctrans("I lost both") }}</button>
    </form>
</template>
