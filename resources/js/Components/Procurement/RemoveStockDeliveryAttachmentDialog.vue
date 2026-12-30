<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

const props = defineProps<{
    only?: string[]
    title?: string
    note?: string
}>()

const file = defineModel<{ name: string, removeRoute: routeType } | null>("file", { default: null })

const reason = ref("")
const error = ref<string | null>(null)
const isRemoving = ref(false)
const canRemove = computed(() => reason.value.trim().length >= 5 && !isRemoving.value)

const visible = computed({
    get: () => !!file.value,
    set: (isVisible: boolean) => {
        if (!isVisible) {
            file.value = null
        }
    },
})

watch(file, () => {
    reason.value = ""
    error.value = null
})

const remove = () => {
    if (!file.value || !canRemove.value) {
        return
    }

    router.delete(route(file.value.removeRoute.name, file.value.removeRoute.parameters), {
        data: { reason: reason.value.trim() },
        preserveScroll: true,
        preserveState: true,
        ...(props.only ? { only: props.only } : {}),
        onStart: () => {
            isRemoving.value = true
            error.value = null
        },
        onFinish: () => { isRemoving.value = false },
        onSuccess: () => { file.value = null },
        onError: (errors: Record<string, string>) => { error.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong") },
    })
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="title ?? ctrans('Remove this file')" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-3 text-sm text-gray-600">
            <p class="break-words font-medium text-gray-900">{{ file?.name }}</p>
            <p>{{ note ?? ctrans("Only this file is removed, costs do not change. Your name and the reason are kept in the history.") }}</p>
            <label class="block">
                <span class="mb-1 block">{{ ctrans("Reason") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="reason" rows="2" maxlength="1000" fluid autofocus :placeholder="ctrans('At least 5 characters')" class="focus:!border-[var(--app-accent)]" />
            </label>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="file = null">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="tertiary" full :label="ctrans('Remove')" :disabled="!canRemove" :loading="isRemoving" @click="remove">
                    <template #icon>
                        <FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
