<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import InsertFileRow from "@/Components/CRM/InsertFileRow.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUpload } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import type { InsertLeaflet } from "@/types/insert-files"

const props = defineProps<{
    data: {
        leaflets: InsertLeaflet[]
        can_edit: boolean
        store_file_route: { name: string, parameters: Record<string, number> }
        customer_id: number
    }
}>()

const uploadingLeafletId = ref<number | null>(null)
const errors = ref<Record<number, string>>({})
const fileInputs = ref<Record<number, HTMLInputElement | null>>({})

const upload = (leafletId: number, event: Event) => {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) {
        return
    }

    errors.value[leafletId] = ""
    router.post(
        route(props.data.store_file_route.name, props.data.store_file_route.parameters),
        { leaflet_id: leafletId, file },
        {
            forceFormData: true,
            preserveScroll: true,
            only: ["inserts"],
            onStart: () => (uploadingLeafletId.value = leafletId),
            onFinish: () => (uploadingLeafletId.value = null),
            onError: (formErrors) => (errors.value[leafletId] = Object.values(formErrors).join(" ")),
        }
    )
}
</script>

<template>
    <div class="max-w-3xl p-4 space-y-4">
        <p class="text-sm text-gray-500">
            {{ ctrans("Printed and put in the parcel of this customer's orders. The default file is used on every order unless another file is chosen on the order.") }}
        </p>

        <div v-for="leaflet in data.leaflets" :key="leaflet.id" class="rounded-md border border-gray-200">
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-3 py-2">
                <span class="text-sm font-semibold text-gray-700">{{ leaflet.label }}</span>
                <template v-if="data.can_edit">
                    <input
                        :ref="(el) => (fileInputs[leaflet.id] = el as HTMLInputElement)"
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="hidden"
                        @change="(event) => upload(leaflet.id, event)"
                    />
                    <Button
                        type="tertiary"
                        size="xs"
                        :label="ctrans('Upload file')"
                        :loading="uploadingLeafletId === leaflet.id"
                        data-track="action:customer-insert-upload"
                        @click="fileInputs[leaflet.id]?.click()"
                    >
                        <template #icon>
                            <FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </template>
            </div>

            <div class="divide-y divide-gray-100">
                <InsertFileRow
                    v-for="file in leaflet.files"
                    :key="file.id"
                    :file
                    :customerId="data.customer_id"
                    :canEdit="data.can_edit"
                    :canMakeDefault="leaflet.files.length > 1"
                    reloadOnly="inserts"
                />
                <p v-if="!leaflet.files.length" class="px-3 py-3 text-xs text-gray-400">
                    {{ ctrans("No file yet. Upload the customer's A6 PDF or image.") }}
                </p>
            </div>

            <p v-if="errors[leaflet.id]" class="px-3 pb-2 text-xs text-red-500">{{ errors[leaflet.id] }}</p>
        </div>

        <p v-if="!data.leaflets.length" class="text-sm text-gray-400">
            {{ ctrans("This shop has no inserts set up.") }}
        </p>
    </div>
</template>
