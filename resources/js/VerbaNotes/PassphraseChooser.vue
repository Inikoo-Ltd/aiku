<script setup lang="ts">
import { ref } from "vue"
import { faCheck, faRandom } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SecretField from "@/VerbaNotes/SecretField.vue"
import words from "@/VerbaNotes/words.json"
import { cleanPassphrase, PASSPHRASE_WORDS } from "@/VerbaNotes/noteCrypto"

defineProps<{ busy?: boolean }>()
const emit = defineEmits<{ chosen: [passphrase: string] }>()

const randomIndex = (size: number) => {
    const limit = Math.floor(0x100000000 / size) * size
    const draw = new Uint32Array(1)
    do {
        crypto.getRandomValues(draw)
    } while (draw[0] >= limit)

    return draw[0] % size
}
const newWords = () => Array.from({ length: PASSPHRASE_WORDS }, () => words[randomIndex(words.length)]).join(" ")

const offered = ref(newWords())
const again = ref("")
const error = ref("")

const choose = () => {
    error.value = cleanPassphrase(again.value) === offered.value ? "" : ctrans("The two do not match.")
    if (!error.value) {
        emit("chosen", offered.value)
    }
}
</script>

<template>
    <form class="flex flex-col gap-y-3" @submit.prevent="choose">
        <h2 class="text-lg font-bold text-[var(--desk-strong)]">{{ ctrans("Your notes passphrase") }}</h2>
        <p class="text-sm">{{ ctrans("You need it on every new device. aiku cannot reset it.") }}</p>
        <p class="select-all rounded-md bg-[var(--desk-chip)] p-3 font-mono text-[var(--desk-strong)]">{{ offered }}</p>
        <Button type="tertiary" size="sm" class="self-start" :icon="faRandom" :label="ctrans('New words')" @click="offered = newWords(), again = ''" />
        <SecretField v-model="again" :label="ctrans('Type it once more')" autocomplete="new-password" />
        <p v-if="error" class="text-xs text-red-500" role="alert">{{ error }}</p>
        <Button type="primary" full native-type="submit" :icon="faCheck" :label="ctrans('Continue')" :loading="busy" />
    </form>
</template>
