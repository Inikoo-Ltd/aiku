<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 04 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import axios from "axios"
import { Link } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faCheckCircle, faExclamationTriangle, faUndo } from "@fal"

type RowAction = {
    action: string
    button: string
    label: string
    description: string | null
    url: string | null
    done: { by_name: string; at: string } | null
    refusal: string | null
}

const props = defineProps<{
    reference: string
    rows: RowAction[]
}>()

const rows = ref<RowAction[]>([])
watch(() => props.rows, (list) => (rows.value = list), { immediate: true })

const runningIndex = ref<number | null>(null)
const confirmingIndex = ref<number | null>(null)
const errors = ref<Record<number, string>>({})

const run = async (index: number) => {
    confirmingIndex.value = null
    runningIndex.value = index
    errors.value = { ...errors.value, [index]: "" }
    try {
        const response = await axios.post(route("grp.tasks.row_actions.run", [props.reference, index]))
        rows.value = response.data.data.row_actions
    } catch (error: any) {
        errors.value = { ...errors.value, [index]: error.response?.data?.errors?.row?.[0] ?? error.response?.data?.message ?? ctrans("Could not do it, try again") }
    } finally {
        runningIndex.value = null
    }
}
</script>

<template>
    <div v-if="rows.length" class="mt-4 overflow-x-auto rounded-md border border-gray-200">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <tbody class="divide-y divide-gray-100">
                <tr v-for="(row, index) in rows" :key="index">
                    <td class="whitespace-nowrap px-3 py-2 font-medium">
                        <Link v-if="row.url" :href="row.url" class="text-[var(--app-accent-strong)] hover:underline">{{ row.label }}</Link>
                        <span v-else class="text-gray-700">{{ row.label }}</span>
                    </td>
                    <td class="px-3 py-2 text-gray-600">{{ row.description }}</td>
                    <td class="px-3 py-2 text-right">
                        <span v-if="row.done" class="inline-flex items-center gap-1 whitespace-nowrap text-xs text-green-700">
                            <FontAwesomeIcon :icon="faCheckCircle" fixed-width aria-hidden="true" />
                            {{ row.done.by_name }} · {{ useFormatTime(row.done.at) }}
                        </span>
                        <span v-else-if="row.refusal" class="text-xs text-gray-400">{{ row.refusal }}</span>
                        <span v-else-if="confirmingIndex === index" class="inline-flex items-center gap-2 whitespace-nowrap">
                            <Button type="tertiary" size="xs" :label="ctrans('Keep it')" @click="confirmingIndex = null">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faUndo" class="text-gray-500" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                            <Button type="tertiary" size="xs" :label="ctrans('Yes, :action', { action: row.button.toLowerCase() })" @click="run(index)">
                                <template #icon>
                                    <FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </span>
                        <Button v-else type="tertiary" size="xs" :label="row.button" :loading="runningIndex === index" :disabled="runningIndex !== null" @click="confirmingIndex = index">
                            <template #icon>
                                <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <p v-if="errors[index]" class="mt-1 text-xs text-red-600">{{ errors[index] }}</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
