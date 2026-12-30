<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { useId, type StyleValue } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle } from "@fal"
import Dialog from "@/Components/Utils/Dialog.vue"
import ConfirmationButtons from "@/Components/Utils/ConfirmationButtons.vue"
import { useConfirmationHost } from "@/Composables/useConfirm"

library.add(faExclamationTriangle)

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    group?: string
}>()

const messageId = useId()
const { options, isVisible, accept, reject, dismiss } = useConfirmationHost("dialog", () => props.group)

const defaultWidth = { width: "28rem", maxWidth: "calc(100vw - 2rem)" }
</script>

<template>
    <Dialog v-bind="$attrs" role="alertdialog" :visible="isVisible" :header="options.header" :aria-describedby="$slots.container ? undefined : messageId"
        :style="[$slots.container ? {} : defaultWidth, $attrs.style as StyleValue]" @update:visible="dismiss">
        <template v-if="$slots.container" #container>
            <slot name="container" :message="options" :acceptCallback="accept" :rejectCallback="reject" :closeCallback="dismiss" />
        </template>
        <div :id="messageId" class="flex items-center gap-4">
            <slot name="message" :message="options">
                <slot name="icon">
                    <FontAwesomeIcon v-if="options.icon" :icon="options.icon" class="text-xl text-amber-500" fixed-width aria-hidden="true" />
                </slot>
                <span class="min-w-0 break-words">{{ options.message }}</span>
            </slot>
        </div>
        <template #footer>
            <ConfirmationButtons :options="options" @accept="accept" @reject="reject" />
        </template>
    </Dialog>
</template>
