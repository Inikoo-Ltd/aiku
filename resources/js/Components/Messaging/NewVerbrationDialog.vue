<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 26 Nov 2026 04:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import AutoComplete from "@/Components/Pure/AutoComplete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import type { StaffConversation, StaffCoworker } from "@/Stores/staff-messaging"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faCheck } from "@fal"

const visible = defineModel<boolean>("visible", { default: false })
const emit = defineEmits<{ conversation: [conversation: StaffConversation] }>()

const name = ref("")
const purpose = ref("")
const people = ref<StaffCoworker[]>([])
const suggestions = ref<StaffCoworker[]>([])
const error = ref<string | null>(null)
const isSaving = ref(false)

const canSubmit = computed(() => name.value.trim().length > 0 && people.value.length > 0 && !isSaving.value)

watch(visible, (open) => {
    if (open) {
        name.value = ""
        purpose.value = ""
        people.value = []
        error.value = null
    }
})

const search = async (event: { query: string }) => {
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: event.query } })
    const chosen = new Set(people.value.map((person) => person.id))
    suggestions.value = (data.data as StaffCoworker[]).filter((person) => !chosen.has(person.id))
}

const submit = async () => {
    if (!canSubmit.value) return
    isSaving.value = true
    error.value = null
    try {
        const { data } = await axios.post(route("grp.chat.staff.conversations.store"), { name: name.value.trim(), purpose: purpose.value.trim() || null, user_ids: people.value.map((person) => person.id) })
        visible.value = false
        emit("conversation", data.data)
    } catch (exception: any) {
        const errors = exception?.response?.data?.errors
        error.value = (errors && (errors.name?.[0] ?? errors.user_ids?.[0])) ?? exception?.response?.data?.message ?? ctrans("The Verbation could not be created. Try again.")
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('New V·Desk')" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <p class="text-gray-500">{{ ctrans("Only the people invited can see it. Anyone in it can invite more people.") }}</p>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                <InputText v-model="name" class="w-full" maxlength="80" :placeholder="ctrans('e.g. buying-team')" autofocus @keydown.enter="submit" />
            </label>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Purpose") }}</span>
                <InputText v-model="purpose" class="w-full" maxlength="500" :placeholder="ctrans('What is it for?')" />
            </label>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("People") }} <span class="text-red-500">*</span></span>
                <AutoComplete
                    v-model="people"
                    multiple
                    fluid
                    :suggestions="suggestions"
                    optionLabel="name"
                    dataKey="id"
                    :delay="200"
                    :placeholder="people.length ? '' : ctrans('Type a name')"
                    @complete="search" />
            </label>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Create')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
