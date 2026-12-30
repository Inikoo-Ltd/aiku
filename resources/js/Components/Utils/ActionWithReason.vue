<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { actionTrack } from "@/Composables/useUiUsage"
import { routeType } from "@/types/route"

/**
 * A button whose action needs a written reason first, e.g. a return made by hand for a customer
 * whose order emails Aura turns into returns (HELP-5051). The reason goes with the request as
 * requireReason.field; the server checks it too.
 */
const props = defineProps<{
    action: {
        label?: string
        icon?: string | string[]
        style?: string
        tooltip?: string
        route: routeType & { body?: Record<string, unknown> }
        requireReason: { title: string; message: string; field: string; min_length: number }
    }
    buttonClass?: string | string[]
}>()

const visible = ref(false)
const reason = ref("")
const error = ref<string | null>(null)
const isSaving = ref(false)
const canSubmit = computed(() => reason.value.trim().length >= props.action.requireReason.min_length && !isSaving.value)

const open = () => {
    reason.value = ""
    error.value = null
    visible.value = true
}

const submit = () => {
    const method = (props.action.route.method || "post") as "post" | "patch" | "put"
    router[method](
        route(props.action.route.name, props.action.route.parameters),
        { ...(props.action.route.body ?? {}), [props.action.requireReason.field]: reason.value.trim() },
        {
            onBefore: () => {
                isSaving.value = true
                error.value = null
            },
            onSuccess: () => {
                visible.value = false
            },
            onError: (errors: Record<string, string | string[]>) => {
                error.value = [...new Set(Object.values(errors || {}).flat())].join("\n") || ctrans("Something went wrong.")
            },
            onFinish: () => {
                isSaving.value = false
            },
        }
    )
}
</script>

<template>
    <span class="inline-flex h-full">
    <Button
        :data-track="actionTrack(action)"
        :style="action.style"
        :label="action.label"
        :icon="action.icon"
        :tooltip="action.tooltip"
        :class="buttonClass"
        @click="open" />

    <Dialog v-model:visible="visible" modal :header="action.requireReason.title" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <p class="text-sm text-gray-700">{{ action.requireReason.message }}</p>
        <label class="mt-4 block text-sm font-medium text-gray-700">
            {{ ctrans("Why is this one made by hand?") }} <span class="text-red-500">*</span>
            <Textarea v-model="reason" rows="3" autoResize class="mt-1 w-full" :maxlength="500" />
        </label>
        <p v-if="error" class="mt-1 whitespace-pre-line text-xs text-red-600">{{ error }}</p>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Make it by hand')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
    </span>
</template>
