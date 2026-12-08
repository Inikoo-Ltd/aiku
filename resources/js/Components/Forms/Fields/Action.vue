<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ActionWithReason from "@/Components/Utils/ActionWithReason.vue"
import { Action } from "@/types/Action"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPencil, faTrashAlt, faFileInvoice, faPlus, faEnvelope } from "@fal"
import { ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { actionTrack } from "@/Composables/useUiUsage"
import { faGoogle } from "@fortawesome/free-brands-svg-icons"

library.add( faPencil, faTrashAlt, faFileInvoice, faPlus, faEnvelope, faGoogle )
defineOptions({ inheritAttrs: false })

const props = defineProps<{
    action: Action
    dataToSubmit?: any
}>()

const isLoading = ref(false)
const errorMessage = ref<string | null>(null)

const handleLinkClick = (event: MouseEvent, action: Action) => {
    if (!action.target) {
        event.preventDefault()
        handleClick(action)
    }
}

const handleClick = (action: Action|any) => {
    if(action.route?.url){
        window.open(action.route?.url, action.route?.openBlank ? "_blank" : "_self")
        return;
    }
    const href = action.route?.name ? route(action.route?.name, action.route?.parameters) : action.route?.name ? route(action.route?.name, action.route?.parameters) : '#'
    const method = action.route?.method || 'get'
    const data = action.route?.method !== 'get' ? action.route?.body: props.dataToSubmit


    router[method](
        href,
        data,
        {
            onBefore: () => {
                isLoading.value = true
                errorMessage.value = null
            },
            onSuccess: () => {
                isLoading.value = false
            },
            onFinish: () => {
                if(action.fullLoading) return
                isLoading.value = false
            },
            onError: (error: {} | string) => {
                if(action.fullLoading) {
                    isLoading.value = false
                }
                errorMessage.value = (typeof error === 'string' ? error : [...new Set(Object.values(error || {}).flat())].join('\n')) || ctrans('Something went wrong.')
            }
        })
};

</script>

<template>
    <!-- Button Group -->
    <div v-if="action.type === 'buttonGroup' && action.buttonGroup?.length"
        class="first:rounded-l last:rounded-r overflow-hidden ring-1 ring-gray-300 flex">
        <slot v-for="(button, index) in action.buttonGroup" :name="'button' + index">
            <Link
                :href="button.route?.name ? route(button.route?.name, button.route?.parameters) : action.route?.name ? route(action.route?.name, action.route?.parameters) : '#'"
                class=""
                :method="button.route?.method || 'get'"
                as="a"
                :target="button.target"
            >
                <Button
                    :data-track="actionTrack(button.route?.name ? button : action)"
                    :style="button.style"
                    :label="button.label"
                    :size="button.size"
                    :icon="button.icon"
                    :disabled="button.disabled"
                    :iconRight="button.iconRight"
                    :key="`ActionButton${button.label}${button.style}`"
                    :tooltip="button.tooltip"
                    class="rounded-none text-sm border-none focus:ring-transparent focus:ring-offset-transparent focus:ring-0">
                </Button>
            </Link>
        </slot>
    </div>

    <ActionWithReason v-else-if="action.requireReason && action.route?.name" :action="action" />

    <!-- Button -->
    <span v-else-if="action.route" class="relative inline-flex">
        <a
            :href="action.route?.url || (action.route?.name ? route(action.route?.name, action.route?.parameters) : '#')"
            :target="action.target"
            @click="handleLinkClick($event, action)"
        >
            <Button
                :data-track="actionTrack(action)"
                :style="action.style"
                :type="action.type"
                :label="action.label"
                :icon="action.icon"
                :size="action.size"
                :disabled="action.disabled"
                :iconRight="action.iconRight"
                :key="`ActionButton${action?.key}${action.style}`"
                :tooltip="action.tooltip"
                :loading="isLoading"
                :full="action.full"
                :injectStyle="action.class"
                class="text-nowrap"
            />
        </a>
        <span v-if="errorMessage" role="alert" class="absolute right-0 top-full z-20 mt-1 w-72 whitespace-pre-line rounded border border-red-300 bg-red-50 px-2 py-1 text-xs text-red-700 shadow-sm">
            {{ errorMessage }}
        </span>
    </span>

    <Button v-else
        :data-track="actionTrack(action)"
        :style="action.style"
        :type="action.type"
        :label="action.label"
        :icon="action.icon"
        :size="action.size"
        :disabled="action.disabled"
        :iconRight="action.iconRight"
        :key="`ActionButton${action?.key}${action.style}`"
        :tooltip="action.tooltip"
        :loading="isLoading"
        :full="action.full"
        :hide_label="action.hide_label"
        :class="action.class"
    />


</template>
