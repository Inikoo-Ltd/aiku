<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { ref } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faExclamationTriangle, faPaperclip, faPassport } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faCheck, faExclamationTriangle, faPaperclip, faPassport)

interface ExportRow {
    id: number
    slug: string
    reference: string
    shop_slug: string
    dispatched_at: string
    customer_name: string | null
    country_code: string | null
    total_amount: string
    currency_code: string
    due_by: string | null
    can_attach: boolean
    proofs: { ulid: string, caption: string }[]
}

defineProps<{
    pageHead: PageHeadingTypes
    title: string
    intro: string
    data: object
}>()

const locale = useLocaleStore()
const today = new Date().toISOString().slice(0, 10)
const fileInput = ref<HTMLInputElement | null>(null)
const uploadingOrderId = ref<number | null>(null)
const pickedOrderId = ref<number | null>(null)
const errors = ref<Record<number, string>>({})

const pickFile = (order: ExportRow) => {
    pickedOrderId.value = order.id
    fileInput.value?.click()
}

const upload = (event: Event) => {
    const input = event.target as HTMLInputElement
    const orderId = pickedOrderId.value
    if (!input.files?.length || orderId === null) {
        return
    }
    if (Array.from(input.files).some(file => file.size > 50000 * 1024)) {
        errors.value[orderId] = ctrans("Each file must be 50 MB or smaller")
        input.value = ""
        return
    }

    router.post(
        route("grp.models.order.export_proof.attach", { order: orderId }),
        { attachments: Array.from(input.files) },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => {
                uploadingOrderId.value = orderId
                delete errors.value[orderId]
            },
            onError: (formErrors) => {
                errors.value[orderId] = Object.values(formErrors)[0] as string ?? ctrans("The file could not be uploaded")
            },
            onFinish: () => {
                uploadingOrderId.value = null
                input.value = ""
            },
        }
    )
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <p class="mx-4 mt-3 max-w-3xl text-sm text-gray-600">{{ intro }}</p>

    <input ref="fileInput" type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.xls,.xlsx,.csv,.eml,.msg" multiple @change="upload" />

    <Table :resource="data" class="mt-2">
        <template #cell(reference)="{ item }: { item: ExportRow }">
            <Link :href="route('grp.org.shops.show.ordering.orders.show', [route().params['organisation'], item.shop_slug, item.slug])"
                class="primaryLink whitespace-nowrap">
                {{ item.reference }}
            </Link>
        </template>

        <template #cell(dispatched_at)="{ item }: { item: ExportRow }">
            <span class="whitespace-nowrap">{{ useFormatTime(item.dispatched_at) }}</span>
        </template>

        <template #cell(total_amount)="{ item }: { item: ExportRow }">
            <span class="tabular-nums">{{ locale.currencyFormat(item.currency_code, Number(item.total_amount)) }}</span>
        </template>

        <template #cell(has_proof)="{ item }: { item: ExportRow }">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <template v-if="item.proofs.length">
                    <a v-for="proof in item.proofs" :key="proof.ulid" :href="route('grp.media.download', { media: proof.ulid })" target="_blank"
                        class="inline-flex items-center gap-1 text-sm text-gray-700 hover:underline">
                        <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                        {{ proof.caption }}
                    </a>
                </template>
                <span v-else class="inline-flex items-center gap-1 text-sm text-amber-600">
                    <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                    {{ ctrans("Missing") }}
                </span>

                <Button v-if="item.can_attach" type="tertiary" size="xs" :label="item.proofs.length ? ctrans('Add file') : ctrans('Upload proof')"
                    :disabled="uploadingOrderId !== null" @click="pickFile(item)">
                    <template #icon>
                        <LoadingIcon v-if="uploadingOrderId === item.id" />
                        <FontAwesomeIcon v-else :icon="faPaperclip" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
            <p v-if="errors[item.id]" class="mt-1 text-xs text-red-600">{{ errors[item.id] }}</p>
        </template>

        <template #cell(due_by)="{ item }: { item: ExportRow }">
            <span class="whitespace-nowrap"
                :class="!item.proofs.length && item.due_by && item.due_by < today ? 'font-semibold text-red-600' : 'text-gray-500'">
                {{ item.proofs.length ? "—" : useFormatTime(item.due_by ?? undefined) }}
            </span>
        </template>
    </Table>
</template>
