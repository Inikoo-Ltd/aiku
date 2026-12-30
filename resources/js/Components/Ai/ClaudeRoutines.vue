<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 00:20:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faKey, faPencil, faPlus, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { span } from "@/Components/Ai/ClaudeAccountUsage.vue"
import { ctrans } from "@/Composables/useTrans"

library.add(faCheck, faKey, faPencil, faPlus, faTimes)

export interface ClaudeRoutine {
    job: string
    account: string
    is_on: boolean
    helps_on_mondays: boolean
    is_stopped: boolean
    retry_after_at: string | null
    last_started_at: string | null
    last_error: string | null
    last_session_url: string | null
    trigger_id: string | null
}

export interface ClaudeRoutinesData {
    can_edit: boolean
    accounts: string[]
    jobs: Record<string, string>
    routines: ClaudeRoutine[]
}

const props = defineProps<{ data: ClaudeRoutinesData }>()

const routines = computed(() => Object.fromEntries(props.data.routines.map((routine) => [`${routine.job}|${routine.account}`, routine])))
const find = (job: string, account: string): ClaudeRoutine | undefined => routines.value[`${job}|${account}`]
const isUsed = (routine: ClaudeRoutine) => routine.is_on || (routine.helps_on_mondays && isJobOn(routine.job))
const isJobOn = (job: string) => props.data.routines.some((routine) => routine.job === job && routine.is_on)
const problems = computed(() => props.data.routines.filter((routine) => isUsed(routine) && routine.last_error))
const accountName = (account: string) => account.split(" · ")[0]
const ago = (iso: string) => ctrans("started :age ago", { age: span((Date.now() - Date.parse(iso)) / 1000) })
const dotClass = (routine: ClaudeRoutine) => (!isUsed(routine) ? "bg-gray-300" : routine.is_stopped ? "bg-red-500" : routine.last_error ? "bg-amber-500" : "bg-green-500")

const isEditing = ref(false)
const saving = ref("")
const switchVersion = ref(0)
const switchError = ref<{ job: string; message: string } | null>(null)

const saveChoice = (routine: ClaudeRoutine, choice: { is_on: boolean } | { helps_on_mondays: boolean }) => {
    switchError.value = null
    router.post(route("grp.ai.claude.routines.save"), { job: routine.job, account: routine.account, ...choice }, {
        preserveScroll: true,
        preserveState: true,
        only: ["claudeRoutines", "errors"],
        onStart: () => (saving.value = `${routine.job}|${routine.account}`),
        onFinish: () => {
            saving.value = ""
            switchVersion.value++
        },
        onError: (errors) => (switchError.value = { job: routine.job, message: Object.values(errors)[0] }),
    })
}

const isOpen = ref(false)
const isSaving = ref(false)
const job = ref("")
const account = ref("")
const triggerId = ref("")
const apiKey = ref("")
const errors = ref<Record<string, string>>({})

const open = (forJob: string, forAccount: string) => {
    job.value = forJob
    account.value = forAccount
    triggerId.value = find(forJob, forAccount)?.trigger_id ?? ""
    apiKey.value = ""
    errors.value = {}
    isOpen.value = true
}

const save = () => {
    router.post(route("grp.ai.claude.routines.save"), {
        job: job.value,
        account: account.value,
        trigger_id: triggerId.value.trim(),
        api_key: apiKey.value.trim(),
    }, {
        preserveScroll: true,
        preserveState: true,
        only: ["claudeRoutines", "errors"],
        onStart: () => (isSaving.value = true),
        onFinish: () => (isSaving.value = false),
        onError: (formErrors) => (errors.value = formErrors),
        onSuccess: () => {
            apiKey.value = ""
            isOpen.value = false
        },
    })
}
</script>

<template>
    <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div class="font-semibold text-gray-800">{{ ctrans("Claude jobs: which account runs them") }}</div>
            <Button v-if="data.can_edit" type="tertiary" size="xs" :label="isEditing ? ctrans('Done') : ctrans('Edit')" :disabled="saving !== ''" @click="isEditing = !isEditing">
                <template #icon>
                    <FontAwesomeIcon :icon="isEditing ? 'fal fa-check' : 'fal fa-pencil'" :class="isEditing ? 'text-green-600' : 'text-gray-500'" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </div>
        <p class="mt-0.5 text-xs text-gray-500">{{ ctrans("aiku starts a job only when there is work for it. A job that is off on every account uses nothing. With two accounts on, they take turns.") }}</p>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full">
                <thead class="whitespace-nowrap">
                    <tr class="border-b border-gray-200 text-left text-xs text-gray-500">
                        <th class="py-1.5 pr-4 font-medium">{{ ctrans("Job") }}</th>
                        <th v-for="name in data.accounts" :key="name" class="px-3 py-1.5 font-medium"><Link :href="route('grp.ai.claude.accounts.show', { account: name })" class="hover:text-gray-700 hover:underline">{{ accountName(name) }}</Link></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(label, jobKey) in data.jobs" :key="jobKey" class="border-b border-gray-100 align-top last:border-0">
                        <td class="whitespace-nowrap py-2.5 pr-4">
                            <Link :href="route('grp.ai.claude.jobs.show', { job: jobKey })" class="text-gray-800 hover:underline">{{ label }}</Link>
                            <div v-if="!isJobOn(jobKey)" class="text-xs text-gray-400">{{ ctrans("Not started by aiku") }}</div>
                            <div v-if="switchError?.job === jobKey" class="whitespace-normal text-xs text-red-600" role="alert">{{ switchError.message }}</div>
                        </td>
                        <td v-for="name in data.accounts" :key="name" class="whitespace-nowrap px-3 py-2.5">
                            <template v-for="routine in [find(jobKey, name)]" :key="name">
                                <template v-if="routine">
                                    <div class="flex items-center gap-2">
                                        <ToggleSwitch
                                            v-if="isEditing"
                                            :key="switchVersion"
                                            :model-value="routine.is_on"
                                            :disabled="saving !== ''"
                                            :aria-label="`${label}, ${name}`"
                                            class="routine-switch"
                                            @update:model-value="(isOn: boolean) => saveChoice(routine, { is_on: isOn })"
                                        />
                                        <span v-else class="text-gray-700">{{ routine.is_on ? ctrans("On") : ctrans("Off") }}</span>
                                        <span class="h-2 w-2 rounded-full" :class="dotClass(routine)" aria-hidden="true" />
                                        <button v-if="isEditing" type="button" class="text-gray-400 hover:text-gray-600" v-tooltip="ctrans('Change the routine or its key')" :aria-label="ctrans('Change the routine or its key')" @click="open(jobKey, name)">
                                            <FontAwesomeIcon icon="fal fa-key" fixed-width aria-hidden="true" />
                                        </button>
                                    </div>
                                    <div class="mt-1 text-xs text-gray-400">
                                        <span v-if="isUsed(routine) && routine.is_stopped" class="text-red-600">{{ ctrans("Stopped") }}</span>
                                        <span v-else-if="isUsed(routine) && routine.retry_after_at" class="text-amber-600">{{ ctrans("Waiting to try again") }}</span>
                                        <a v-else-if="routine.last_started_at && routine.last_session_url" :href="routine.last_session_url" target="_blank" rel="noopener noreferrer" class="hover:text-gray-600 hover:underline">{{ ago(routine.last_started_at) }}</a>
                                        <span v-else-if="routine.last_started_at">{{ ago(routine.last_started_at) }}</span>
                                        <span v-else>{{ ctrans("Never started") }}</span>
                                    </div>
                                    <template v-if="jobKey === 'normal' && !routine.is_on">
                                        <label v-if="isEditing" class="mt-1.5 flex cursor-pointer items-center gap-1.5 text-xs text-gray-600" v-tooltip="ctrans('Joins on Mondays until 08:00 UTC for the weekend messages, only while Aura CS is on for another account')">
                                            <Checkbox
                                                :key="switchVersion"
                                                :model-value="routine.helps_on_mondays"
                                                binary
                                                size="small"
                                                :disabled="saving !== ''"
                                                @update:model-value="(helps: boolean) => saveChoice(routine, { helps_on_mondays: helps })"
                                            />
                                            {{ ctrans("Helps on Mondays") }}
                                        </label>
                                        <div v-else-if="routine.helps_on_mondays" class="mt-1 text-xs text-gray-500">{{ ctrans("Helps on Mondays") }}</div>
                                    </template>
                                </template>
                                <Button v-else-if="isEditing" type="tertiary" size="xs" :label="ctrans('Set up')" @click="open(jobKey, name)">
                                    <template #icon>
                                        <FontAwesomeIcon icon="fal fa-plus" class="text-green-600" fixed-width aria-hidden="true" />
                                    </template>
                                </Button>
                                <span v-else class="text-xs text-gray-400">{{ ctrans("Not set up") }}</span>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul v-if="problems.length" class="mt-3 space-y-1 border-t border-gray-100 pt-3 text-xs">
            <li v-for="routine in problems" :key="`${routine.job}|${routine.account}`" :class="routine.is_stopped ? 'text-red-700' : 'text-amber-700'">
                {{ data.jobs[routine.job] }}, {{ accountName(routine.account) }}: {{ routine.last_error }}
            </li>
        </ul>
        <p v-if="isEditing" class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-500">
            {{ ctrans("Before you switch a job on here, turn off its scheduled routines on claude.ai, or it runs twice. After an error that stopped it, switch it off and on again, or enter a new key.") }}
        </p>

        <Dialog v-model:visible="isOpen" modal :header="`${data.jobs[job]}, ${account}`" :style="{ width: '28rem' }">
            <form id="claude-routine-form" class="space-y-4 text-sm" autocomplete="off" @submit.prevent="save">
                <p class="text-xs text-gray-500">{{ ctrans("On claude.ai, open this routine, add an API trigger and generate its key. Claude shows the key once. aiku keeps it encrypted and never shows it again.") }}</p>
                <label class="block">
                    <span class="mb-1 block text-gray-700">{{ ctrans("Routine ID") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="triggerId" class="w-full" placeholder="trig_…" autocomplete="off" />
                    <span v-if="errors.trigger_id" class="mt-1 block text-xs text-red-600">{{ errors.trigger_id }}</span>
                </label>
                <label class="block">
                    <span class="mb-1 block text-gray-700">{{ ctrans("Key") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="apiKey" type="password" class="w-full" placeholder="sk-ant-…" autocomplete="new-password" />
                    <span v-if="errors.api_key" class="mt-1 block text-xs text-red-600">{{ errors.api_key }}</span>
                </label>
                <p v-if="errors.account || errors.job" class="text-xs text-red-600" role="alert">{{ errors.account ?? errors.job }}</p>
            </form>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Save')" :loading="isSaving" :disabled="!triggerId.trim() || !apiKey.trim()" @click="save">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.routine-switch {
    --p-toggleswitch-width: 1.75rem;
    --p-toggleswitch-height: 1rem;
    --p-toggleswitch-handle-size: 0.625rem;
    --p-toggleswitch-gap: 0.1875rem;
}

.routine-switch :deep(.p-toggleswitch-slider) {
    transition: background-color 150ms;
}

.routine-switch.p-toggleswitch-checked :deep(.p-toggleswitch-slider) {
    background: var(--app-accent);
}
</style>
