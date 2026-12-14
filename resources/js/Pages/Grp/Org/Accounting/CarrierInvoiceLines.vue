<script setup lang="ts">
import { computed } from "vue"
import { Head, Link } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faShippingFast } from "@fal"
library.add(faShippingFast)

interface CarrierInvoiceLine {
    id: number
    kind: "shipment" | "claim" | "inbound"
    expedition: string
    albaran: string | null
    department: string | null
    sent_on: string | null
    parcels: number | null
    kg: string | null
    amount: string
    matched_by: "expedition" | "albaran" | "tracking" | "order" | null
    delivery_note_reference: string | null
    delivery_note_url: string | null
}

type State = "matched" | "unmatched" | "inbound"

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    totals: Partial<Record<State, { lines: number; amount: number }>>
    currency: string
    data: { data: CarrierInvoiceLine[] }
}>()

const locale = useLocaleStore()

const states = computed(() => [
    { key: "matched" as State, label: ctrans("On a delivery note") },
    { key: "unmatched" as State, label: ctrans("Not matched") },
    { key: "inbound" as State, label: ctrans("Sent to us") },
])

const activeState = computed(() => new URLSearchParams(window.location.search).get("filter[state]"))

const stateUrl = (state: State | null) => {
    const url = new URL(window.location.href)
    url.searchParams.delete("page")
    if (state === null || activeState.value === state) {
        url.searchParams.delete("filter[state]")
    } else {
        url.searchParams.set("filter[state]", state)
    }
    return url.pathname + url.search
}

const matchedByLabel = (line: CarrierInvoiceLine) =>
    ({
        expedition: ctrans("by GLS expedition"),
        albaran: ctrans("another box of the same shipment"),
        tracking: ctrans("by the tracking typed"),
        order: ctrans("by the order reference"),
    })[line.matched_by ?? "expedition"]
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="grid grid-cols-1 gap-3 px-4 py-3 sm:grid-cols-3">
        <Link
            v-for="state in states"
            :key="state.key"
            :href="stateUrl(state.key)"
            preserve-scroll
            class="rounded-md border px-4 py-3 transition-colors hover:bg-gray-50"
            :class="activeState === state.key ? 'border-gray-400 bg-gray-50' : 'border-gray-200'">
            <div class="text-sm text-gray-500">{{ state.label }}</div>
            <div class="mt-1 text-xl font-semibold tabular-nums">
                {{ locale.currencyFormat(currency, totals[state.key]?.amount ?? 0) }}
            </div>
            <div class="text-xs text-gray-500">{{ totals[state.key]?.lines ?? 0 }} {{ (totals[state.key]?.lines ?? 0) === 1 ? ctrans("line") : ctrans("lines") }}</div>
        </Link>
    </div>
    <Table :resource="data">
        <template #cell(expedition)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.expedition }}</span>
            <span v-if="item.kind === 'claim'" class="ml-1 rounded bg-green-50 px-1 text-xs text-green-700">{{ ctrans("Claim paid") }}</span>
        </template>
        <template #cell(sent_on)="{ item }">
            <span class="whitespace-nowrap">{{ item.sent_on ? useFormatTime(item.sent_on) : "-" }}</span>
        </template>
        <template #cell(albaran)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.albaran ?? "-" }}</span>
        </template>
        <template #cell(department)="{ item }">
            <span class="whitespace-nowrap">{{ item.department ?? "" }}</span>
        </template>
        <template #cell(parcels)="{ item }">
            <span class="tabular-nums">{{ item.parcels ?? "" }}</span>
        </template>
        <template #cell(kg)="{ item }">
            <span class="tabular-nums">{{ item.kg ?? "" }}</span>
        </template>
        <template #cell(amount)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(currency, Number(item.amount)) }}</span>
        </template>
        <template #cell(delivery_note)="{ item }">
            <template v-if="item.delivery_note_url">
                <Link :href="item.delivery_note_url" class="whitespace-nowrap font-medium hover:underline">{{ item.delivery_note_reference }}</Link>
                <div class="whitespace-nowrap text-xs text-gray-400">{{ matchedByLabel(item) }}</div>
            </template>
            <span v-else-if="item.kind === 'inbound'" class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Sent to us") }}</span>
            <span v-else class="whitespace-nowrap text-xs text-amber-600">{{ ctrans("Not matched") }}</span>
        </template>
    </Table>
</template>
