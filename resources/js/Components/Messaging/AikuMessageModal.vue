<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { router, usePage } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faComments } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

interface AikuMessage {
    id: number
    body: string
    sent_at: string | null
    read_route: routeType
    verba_url: string
}

const message = computed(() => usePage().props.aiku_message as AikuMessage | null)
const sending = ref(false)
const failed = ref(false)

const parts = computed(() => (message.value?.body ?? "").split(/(https?:\/\/[^\s]+)/g).filter(part => part !== ""))

const gotIt = async () => {
    if (!message.value) return
    sending.value = true
    failed.value = false
    try {
        await axios.post(route(message.value.read_route.name, message.value.read_route.parameters))
        router.reload({ only: ["aiku_message"] })
    } catch {
        failed.value = true
    } finally {
        sending.value = false
    }
}
</script>

<template>
    <Dialog :visible="!!message" modal :closable="false" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }">
        <template #header>
            <div class="text-sm font-semibold text-gray-900">{{ ctrans("Aiku sent you an important message") }}</div>
        </template>

        <div v-if="message" class="space-y-4 text-sm text-gray-700">
            <p class="whitespace-pre-line break-words">
                <template v-for="(part, index) in parts" :key="index">
                    <a v-if="/^https?:\/\//.test(part)" :href="part" target="_blank" rel="noopener" class="text-gray-900 underline">{{ part }}</a>
                    <template v-else>{{ part }}</template>
                </template>
            </p>

            <div class="rounded border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600">
                <p>{{ ctrans("Find these windows annoying? Connect to Verba and Aiku's messages come to you as normal chat messages, on your phone too, with no window like this.") }}</p>
                <a :href="message.verba_url" class="mt-2 inline-block">
                    <Button type="tertiary" size="xs" :label="ctrans('Open Verba')">
                        <template #icon>
                            <FontAwesomeIcon :icon="faComments" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </a>
            </div>

            <p v-if="failed" class="text-xs text-red-600">{{ ctrans("It could not be marked as read. Please try again.") }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="primary" full :label="ctrans('Got it')" :loading="sending" @click="gotIt">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
