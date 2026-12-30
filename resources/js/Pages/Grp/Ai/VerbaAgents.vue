<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 17 Dec 2026 22:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import MultiSelect from "@/Components/Pure/MultiSelect.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faPencil, faPlus, faRobot, faTimes } from "@fal"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faCheck, faPencil, faPlus, faRobot, faTimes)

interface Agent {
    id: number
    handle: string
    name: string
    instructions: string | null
    is_on: boolean
    lookups: string[]
    staff_conversation_ids: number[]
    desks: string[]
    asked: number
    answered: number
    last_asked_at: string | null
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    data: object
    lookupOptions: { value: string; label: string }[]
    deskOptions: { value: number; label: string; is_team: boolean }[]
    routineIsOn: boolean
}>()

const isOpen = ref(false)
const isSaving = ref(false)
const editing = ref<Agent | null>(null)
const errors = ref<Record<string, string>>({})
const form = ref({ handle: "", name: "", instructions: "", is_on: false, lookups: [] as string[], staff_conversation_ids: [] as number[] })

const lookupLabel = (value: string) => props.lookupOptions.find((option) => option.value === value)?.label ?? value

const open = (agent: Agent | null) => {
    editing.value = agent
    errors.value = {}
    form.value = agent
        ? { handle: agent.handle, name: agent.name, instructions: agent.instructions ?? "", is_on: agent.is_on, lookups: [...agent.lookups], staff_conversation_ids: [...agent.staff_conversation_ids] }
        : { handle: "", name: "", instructions: "", is_on: false, lookups: props.lookupOptions.map((option) => option.value), staff_conversation_ids: [] }
    isOpen.value = true
}

const canSave = computed(() => form.value.handle.trim() !== "" && form.value.name.trim() !== "")

const save = () => {
    if (!canSave.value || isSaving.value) return
    isSaving.value = true
    errors.value = {}
    router.post(editing.value ? route("grp.ai.verba_agents.update", editing.value.id) : route("grp.ai.verba_agents.store"), form.value, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
        onError: (formErrors) => (errors.value = formErrors),
        onFinish: () => (isSaving.value = false),
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #otherBefore>
            <Button type="tertiary" :label="ctrans('New agent')" data-track="action:grp.ai.verba_agents.store" @click="open(null)">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-plus" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </PageHeading>

    <p v-if="!routineIsOn" class="mx-4 mt-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
        {{ ctrans("The Verba agents routine is off, so no agent answers. Switch it on in Claude accounts.") }}
    </p>

    <Table :resource="data" class="mt-5">
        <template #cell(handle)="{ item }">
            <span class="whitespace-nowrap font-medium text-gray-800">@{{ item.handle }}</span>
        </template>

        <template #cell(is_on)="{ item }">
            <span v-if="item.is_on" class="whitespace-nowrap text-green-600">{{ ctrans("On") }}</span>
            <span v-else class="whitespace-nowrap text-gray-400">{{ ctrans("Off") }}</span>
        </template>

        <template #cell(instructions)="{ item }">
            <p v-if="item.instructions" class="line-clamp-3 max-w-md whitespace-pre-line text-gray-700">{{ item.instructions }}</p>
            <span v-else class="text-xs text-gray-400">{{ ctrans("None") }}</span>
        </template>

        <template #cell(lookups)="{ item }">
            <span v-if="!item.lookups.length" class="text-xs text-gray-400">{{ ctrans("Only the chat") }}</span>
            <span v-for="lookup in item.lookups" :key="lookup" class="mb-1 mr-1 inline-block whitespace-nowrap rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600">{{ lookupLabel(lookup) }}</span>
        </template>

        <template #cell(desks)="{ item }">
            <span v-if="!item.desks.length" class="whitespace-nowrap text-gray-500">{{ ctrans("Every chat") }}</span>
            <span v-for="desk in item.desks" :key="desk" class="mb-1 mr-1 inline-block whitespace-nowrap rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600">{{ desk }}</span>
        </template>

        <template #cell(asked)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.asked }}</span>
            <span v-if="item.asked" class="ml-1 whitespace-nowrap text-xs text-gray-400">{{ ctrans(":count answered", { count: item.answered }) }}</span>
        </template>

        <template #cell(last_asked_at)="{ item }">
            <span v-if="item.last_asked_at" class="whitespace-nowrap">{{ useFormatTime(item.last_asked_at, { formatTime: "short-datetime" }) }}</span>
            <span v-else class="text-xs text-gray-400">{{ ctrans("Never") }}</span>
        </template>

        <template #cell(actions)="{ item }">
            <Button type="tertiary" size="xs" :label="ctrans('Edit')" data-track="action:grp.ai.verba_agents.update" @click="open(item)">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </Table>

    <Dialog v-model:visible="isOpen" modal :header="editing ? ctrans('Edit @:handle', { handle: editing.handle }) : ctrans('New agent')" :style="{ width: '36rem' }">
        <form class="space-y-4 text-sm" autocomplete="off" @submit.prevent="save">
            <div class="grid grid-cols-2 gap-3">
                <label class="block">
                    <span class="mb-1 block text-gray-700">{{ ctrans("Handle") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.handle" class="w-full" :placeholder="ctrans('e.g. stocky')" autocomplete="off" />
                    <span class="mt-1 block text-xs text-gray-500">{{ ctrans("People write @:handle", { handle: form.handle.trim().toLowerCase() || "…" }) }}</span>
                    <span v-if="errors.handle" class="mt-1 block text-xs text-red-600">{{ errors.handle }}</span>
                </label>
                <label class="block">
                    <span class="mb-1 block text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.name" class="w-full" :placeholder="ctrans('e.g. Stocky')" autocomplete="off" />
                    <span class="mt-1 block text-xs text-gray-500">{{ ctrans("Shown on its answers") }}</span>
                    <span v-if="errors.name" class="mt-1 block text-xs text-red-600">{{ errors.name }}</span>
                </label>
            </div>

            <label class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Instructions") }}</span>
                <Textarea v-model="form.instructions" class="w-full" rows="6" auto-resize :placeholder="ctrans('What it answers, how, and what it says when asked anything else')" />
                <span v-if="errors.instructions" class="mt-1 block text-xs text-red-600">{{ errors.instructions }}</span>
            </label>

            <fieldset>
                <legend class="mb-1 text-gray-700">{{ ctrans("Look-ups it may use") }}</legend>
                <p class="mb-2 text-xs text-gray-500">{{ ctrans("Each runs with the permissions of the person who asked.") }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <label v-for="option in lookupOptions" :key="option.value" class="flex items-center gap-2">
                        <Checkbox v-model="form.lookups" :value="option.value" />
                        <span>{{ option.label }}</span>
                    </label>
                </div>
                <span v-if="errors.lookups" class="mt-1 block text-xs text-red-600">{{ errors.lookups }}</span>
            </fieldset>

            <label class="block">
                <span class="mb-1 block text-gray-700">{{ ctrans("Answers in") }}</span>
                <MultiSelect v-model="form.staff_conversation_ids" :options="deskOptions" option-label="label" option-value="value" filter display="chip" class="w-full" :placeholder="ctrans('Every chat')" />
                <span class="mt-1 block text-xs text-gray-500">{{ ctrans("Leave empty to answer in every chat. Elsewhere a mention is an ordinary message.") }}</span>
                <span v-if="errors.staff_conversation_ids" class="mt-1 block text-xs text-red-600">{{ errors.staff_conversation_ids }}</span>
            </label>

            <label class="flex items-center gap-2">
                <ToggleSwitch v-model="form.is_on" />
                <span class="text-gray-700">{{ ctrans("On") }}</span>
            </label>
        </form>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSaving" :disabled="!canSave" @click="save">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
