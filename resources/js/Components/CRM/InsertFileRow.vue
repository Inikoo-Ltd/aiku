<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faDownload, faStar, faTrashAlt, faTimes, faCheck, faFileImage } from "@fal"
import { faFilePdf } from "@fas"
import { ctrans } from "@/Composables/useTrans"
import type { InsertFile } from "@/types/insert-files"

const props = defineProps<{
    file: InsertFile
    customerId: number
    canEdit: boolean
    canMakeDefault: boolean
    reloadOnly: string
}>()

const isConfirmingDelete = ref(false)
const isBusy = ref(false)
const error = ref("")

const isImage = props.file.mime_type?.startsWith("image/")

const send = (method: "patch" | "delete", routeName: string) => {
    error.value = ""
    router.visit(route(routeName, { customer: props.customerId, customerLeaflet: props.file.id }), {
        method,
        preserveScroll: true,
        only: [props.reloadOnly],
        onStart: () => (isBusy.value = true),
        onFinish: () => {
            isBusy.value = false
            isConfirmingDelete.value = false
        },
        onError: (errors) => (error.value = Object.values(errors).join(" ")),
    })
}
</script>

<template>
    <div class="px-3 py-2">
        <div class="flex items-center gap-3">
            <FontAwesomeIcon
                :icon="isImage ? faFileImage : faFilePdf"
                :class="isImage ? 'text-gray-500' : 'text-red-500'"
                class="text-lg"
                fixed-width
                aria-hidden="true"
            />
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm text-gray-700">{{ file.name }}</span>
                <span v-if="file.uploaded_at" class="block text-xs text-gray-400">{{ ctrans("Uploaded :date", { date: file.uploaded_at }) }}</span>
            </span>

            <span v-if="file.is_default" class="whitespace-nowrap rounded-full bg-[var(--app-accent-soft)] px-2 py-0.5 text-xs font-medium text-[var(--app-accent-deep)]">
                {{ ctrans("Default") }}
            </span>

            <template v-if="!isConfirmingDelete">
                <a :href="route(file.download_route.name, file.download_route.parameters)" data-track="action:customer-insert-download">
                    <Button type="tertiary" size="xs" :tooltip="ctrans('Download')">
                        <template #icon>
                            <FontAwesomeIcon :icon="faDownload" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </a>
                <Button
                    v-if="canEdit && canMakeDefault && !file.is_default"
                    type="tertiary"
                    size="xs"
                    :label="ctrans('Make default')"
                    :loading="isBusy"
                    data-track="action:customer-insert-default"
                    @click="send('patch', 'grp.models.customer.insert_file.set_default')"
                >
                    <template #icon>
                        <FontAwesomeIcon :icon="faStar" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button
                    v-if="canEdit"
                    type="tertiary"
                    size="xs"
                    :tooltip="ctrans('Delete')"
                    data-track="action:customer-insert-delete"
                    @click="isConfirmingDelete = true"
                >
                    <template #icon>
                        <FontAwesomeIcon :icon="faTrashAlt" class="text-amber-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </template>

            <template v-else>
                <span class="text-xs text-gray-500">{{ ctrans("Delete this file?") }}</span>
                <Button type="tertiary" size="xs" :label="ctrans('Cancel')" @click="isConfirmingDelete = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="tertiary" size="xs" :label="ctrans('Delete')" :loading="isBusy" @click="send('delete', 'grp.models.customer.insert_file.delete')">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" class="text-amber-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </template>
        </div>
        <p v-if="error" class="mt-1 text-xs text-red-500">{{ error }}</p>
    </div>
</template>
