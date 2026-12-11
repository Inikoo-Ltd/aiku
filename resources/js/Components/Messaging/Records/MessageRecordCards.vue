<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onUnmounted, watch } from "vue"
import { Link } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBox, faClipboardList, faCube, faShoppingCart, faTasks, faTicketAlt, faUser } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import {
    hideRecordCards,
    MAX_CARDS_PER_MESSAGE,
    messageLinks,
    recordCard,
    recordCardUrls,
    showRecordCards,
    type MessageRecordCard,
    type MessageSource,
} from "@/Components/Messaging/Records/messageRecords"

// Live cards for the aiku links in one message (INI-732). content is what the message already shows: its text
// for Verba, its nodes for Slack.
const props = defineProps<{ source: MessageSource; messageId: number; content: unknown }>()

const ICONS = {
    order: faShoppingCart,
    customer: faUser,
    product: faCube,
    org_stock: faBox,
    purchase_order: faClipboardList,
    ticket: faTicketAlt,
    task: faTasks,
}

const urls = computed(() => recordCardUrls(props.content).slice(0, MAX_CARDS_PER_MESSAGE * 2))

// New links are counted before the old ones are let go, so a live update of the same message (reaction, edit)
// keeps its cards instead of dropping and fetching them again. Same links: nothing to do.
watch(urls, (now, before) => {
    if (before && now.join("\n") === before.join("\n")) return
    showRecordCards(now)
    if (before) hideRecordCards(before)
}, { immediate: true })
onUnmounted(() => hideRecordCards(urls.value))

// A ticket or task already shown as a chip under the message (INI-464) gets no second card.
const chips = computed(() => new Set(messageLinks(props.source, props.messageId).map((link) => link.reference)))

const shown = computed(() =>
    urls.value
        .map((url) => recordCard(url))
        .filter((card): card is MessageRecordCard => !!card && !((card.kind === "ticket" || card.kind === "task") && chips.value.has(card.title ?? "")))
        .filter((card, index, all) => all.findIndex((other) => other.kind === card.kind && other.title === card.title) === index)
        .slice(0, MAX_CARDS_PER_MESSAGE)
)

const path = (url: string) => {
    const parsed = new URL(url)
    return parsed.pathname + parsed.search + parsed.hash
}

const money = (amount: NonNullable<MessageRecordCard["amount"]>) => {
    try {
        return amount.currency
            ? new Intl.NumberFormat(undefined, { style: "currency", currency: amount.currency }).format(amount.value)
            : new Intl.NumberFormat().format(amount.value)
    } catch {
        return `${amount.value} ${amount.currency ?? ""}`.trim()
    }
}

const number = (value: number | null) => (value === null ? "—" : new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(value))

const day = (value: string) => new Date(value).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" })
</script>

<template>
    <div v-if="shown.length" class="mt-1 flex w-full max-w-sm flex-col gap-1">
        <Link
            v-for="card in shown"
            :key="card.url"
            :href="path(card.url)"
            class="block rounded border border-gray-200 border-l-4 border-l-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-700 hover:bg-gray-50">
            <div class="flex items-center gap-1.5">
                <FontAwesomeIcon :icon="ICONS[card.kind]" class="text-xs text-gray-500" fixed-width aria-hidden="true" />
                <span class="truncate font-medium text-gray-900">{{ card.title }}</span>
                <span v-if="card.status" class="shrink-0 rounded bg-gray-100 px-1.5 text-xs text-gray-600">{{ card.status }}</span>
                <span v-if="card.amount" class="ml-auto shrink-0 font-medium tabular-nums">{{ money(card.amount) }}</span>
            </div>
            <div v-if="card.subtitle" class="truncate text-gray-700">{{ card.subtitle }}</div>
            <div v-if="card.context || card.date || card.figures?.length" class="flex flex-wrap gap-x-3 text-xs text-gray-500">
                <span v-if="card.context">{{ card.context }}</span>
                <span v-if="card.date">{{ day(card.date) }}</span>
                <span v-for="figure in card.figures ?? []" :key="figure.label" class="tabular-nums">{{ ctrans(figure.label) }} {{ number(figure.value) }}</span>
            </div>
        </Link>
    </div>
</template>
