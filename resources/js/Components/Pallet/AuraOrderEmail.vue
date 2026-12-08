<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import AuraAvatar from "@/Components/Chat/Agent/AuraAvatar.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

interface AuraEmailMessage {
    from: string | null
    received_at: string | null
    subject: string | null
    text: string
}

const props = defineProps<{
    aura: {
        email: AuraEmailMessage
        kind: "consumer_order" | "carton_shipment" | null
        waiting_for_stock: boolean
        changes: Array<AuraEmailMessage & { from_count: number; to_count: number; needs_reply: boolean }>
    }
}>()

const isOpen = ref(true)
</script>

<template>
    <div class="border-b border-gray-200 px-3 py-3 lg:border-b-0 lg:border-l">
        <div class="rounded-xl border border-pink-200 bg-pink-50/40 px-3 py-2.5">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <AuraAvatar class="h-5 w-5" />
            <span class="text-sm font-semibold text-pink-950">{{ ctrans("Created by Aura from the customer's email") }}</span>
            <span v-if="props.aura.waiting_for_stock" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">
                {{ ctrans("Waiting for stock: confirms itself when the stock is booked in") }}
            </span>
            <span v-if="props.aura.changes.length" class="rounded-full bg-pink-100 px-2 py-0.5 text-xs font-medium text-pink-800">
                {{ ctrans("Changed by the customer's reply") }}
            </span>
            <button type="button" class="ml-auto text-xs font-medium text-pink-700 hover:text-pink-900 hover:underline" data-track="button:aura-order-email" @click="isOpen = !isOpen">
                {{ isOpen ? ctrans("Hide email") : ctrans("Show email") }}
            </button>
        </div>

        <div v-if="isOpen" class="mt-3 space-y-3">
            <div v-for="(message, index) in [props.aura.email, ...props.aura.changes]" :key="index" class="rounded-md border border-pink-200 bg-pink-50 p-3">
                <div class="flex flex-wrap gap-x-4 text-[11px] text-gray-500">
                    <span v-if="message.from">{{ message.from }}</span>
                    <span v-if="message.received_at">{{ useFormatTime(message.received_at, { formatTime: "short-datetime" }) }}</span>
                    <span v-if="'to_count' in message" class="font-medium text-gray-700">
                        {{ ctrans("Changed :from to :to cartons", { from: String(message.from_count), to: String(message.to_count) }) }}
                    </span>
                </div>
                <div v-if="message.subject" class="mt-1 text-xs font-semibold text-gray-800">{{ message.subject }}</div>
                <div class="mt-1 whitespace-pre-wrap text-xs leading-relaxed text-gray-700">{{ message.text }}</div>
            </div>
        </div>
        </div>
    </div>
</template>
