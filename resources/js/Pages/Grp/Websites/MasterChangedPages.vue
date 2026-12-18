<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { ref } from "vue"
import axios from "axios"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFlag, faHistory, faUndo, faCheck } from "@fal"

library.add(faFlag, faHistory, faUndo, faCheck)

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: {}
    canEdit: boolean
    checkRoute: routeType
}>()

const checkingKey = ref<string | null>(null)
const error = ref<string | null>(null)

const rowKey = (row: { model_type: string; model_id: number }) => `${row.model_type}-${row.model_id}`

const markChecked = async (row: { model_type: string; model_id: number }) => {
    checkingKey.value = rowKey(row)
    error.value = null
    try {
        await axios.post(route(props.checkRoute.name, props.checkRoute.parameters), { model_type: row.model_type, model_id: row.model_id })
        checkingKey.value = null
        router.reload()
    } catch (e: any) {
        error.value = e.response?.data?.message || ctrans("Could not mark this page as checked.")
        checkingKey.value = null
    }
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <p v-if="error" class="mt-3 text-xs text-red-500">{{ error }}</p>

    <Table :resource="data" class="mt-5">
        <template #cell(code)="{ item: row }">
            <Link v-if="row.edit_route" :href="route(row.edit_route.name, row.edit_route.parameters)" class="primaryLink whitespace-nowrap">
                {{ row.code }}
            </Link>
            <span v-else class="whitespace-nowrap">{{ row.code }}</span>
        </template>

        <template #cell(fields)="{ item: row }">
            <span>{{ row.fields.join(", ") }}</span>
        </template>

        <template #cell(review_reason)="{ item: row }">
            <span v-if="row.review_reason" class="inline-flex whitespace-nowrap rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">
                {{ row.review_reason }}
            </span>
        </template>

        <template #cell(changed_at)="{ item: row }">
            <span class="whitespace-nowrap">{{ useFormatTime(row.changed_at) }}</span>
        </template>

        <template #cell(actions)="{ item: row }">
            <Button v-if="canEdit" type="tertiary" icon="fal fa-check" :label="ctrans('Mark as checked')" size="xs" :loading="checkingKey === rowKey(row)" @click="markChecked(row)" />
        </template>
    </Table>
</template>
