<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarCheck, faInfoCircle } from "@fal"

library.add(faCalendarCheck, faInfoCircle)

interface Row {
	code: string
	name: string
	state: "awaiting_review" | "reviewed" | "deferred"
	state_label: string
	requested_at: string | null
	respond_by: string | null
	buyer: string | null
	published_at: string | null
	next_review_on: string | null
	route: routeType
}

defineProps<{
	title: string
	pageHead: PageHeadingTypes
	data: {}
}>()

const day = (date: string | null) => (date ? useFormatTime(date, { formatTime: "dd MMM yyyy" }) : "—")

const ageInDays = (date: string | null) => (date ? Math.max(0, Math.floor((Date.now() - new Date(date).getTime()) / 86400000)) : null)

const stateClass: Record<Row["state"], string> = {
	awaiting_review: "border-amber-200 bg-amber-50 text-amber-800",
	reviewed: "border-green-200 bg-green-50 text-green-700",
	deferred: "border-gray-200 bg-gray-50 text-gray-600",
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<div class="mx-4 mt-4 flex items-start gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600">
		<FontAwesomeIcon icon="fal fa-info-circle" class="mt-0.5 shrink-0 text-[var(--app-accent)]" fixed-width aria-hidden="true" />
		<div class="space-y-1">
			<p class="font-medium text-gray-800">{{ ctrans("Suppliers asking our buyer to review their plan for next orders") }}</p>
			<p>{{ ctrans("Click Review plan to check the system estimate of each product, accept or change it, and publish the answer the supplier sees on its page. Publishing never creates a purchase order.") }}</p>
		</div>
	</div>
	<Table :resource="data">
		<template #cell(code)="{ item }: { item: Row }">
			<Link :href="route(item.route.name, item.route.parameters)" class="primaryLink whitespace-nowrap">{{ item.code }}</Link>
		</template>
		<template #cell(state)="{ item }: { item: Row }">
			<span class="whitespace-nowrap rounded-full border px-2 py-0.5 text-xs" :class="stateClass[item.state]">{{ item.state_label }}</span>
		</template>
		<template #cell(requested_at)="{ item }: { item: Row }">
			<div class="whitespace-nowrap">{{ day(item.requested_at) }}</div>
			<div v-if="item.state === 'awaiting_review' && ageInDays(item.requested_at) !== null" class="whitespace-nowrap text-xs text-gray-500">{{ ctrans(":days days waiting", { days: String(ageInDays(item.requested_at)) }) }}</div>
		</template>
		<template #cell(respond_by)="{ item }: { item: Row }">
			<span class="whitespace-nowrap" :class="item.state === 'awaiting_review' && item.respond_by && new Date(item.respond_by) < new Date() ? 'font-medium text-red-600' : ''">{{ day(item.respond_by) }}</span>
		</template>
		<template #cell(buyer)="{ item }: { item: Row }">
			<span :class="item.buyer ? '' : 'text-gray-400'">{{ item.buyer ?? ctrans("Not set") }}</span>
		</template>
		<template #cell(published_at)="{ item }: { item: Row }">
			<span class="whitespace-nowrap">{{ day(item.published_at) }}</span>
		</template>
		<template #cell(next_review_on)="{ item }: { item: Row }">
			<span class="whitespace-nowrap">{{ day(item.next_review_on) }}</span>
		</template>
		<template #cell(action)="{ item }: { item: Row }">
			<Link :href="route(item.route.name, item.route.parameters)">
				<Button type="tertiary" size="xs" :label="item.state === 'awaiting_review' ? ctrans('Review plan') : ctrans('View')" data-track="action:supplier_plan_review_open">
					<template #icon><FontAwesomeIcon icon="fal fa-calendar-check" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
				</Button>
			</Link>
		</template>
	</Table>
</template>
