<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { bucketQuery } from "@/Composables/bucketQuery"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

interface SupplierSubmissionRow {
	id: number
	submitted_at: string | null
	supplier_code: string
	supplier_name: string
	supplier_slug: string
	type_label: string
	state: string
	state_label: string
	summary: string
	product: { code: string; name: string; slug: string } | null
	proposed_product_name: string | null
	price_change: {
		current_cost: string | null
		proposed_price: string | null
		currency: string | null
	} | null
}

const locale = useLocaleStore()

defineProps<{
	data: object
	tab?: string
}>()

const submissionHref = (item: SupplierSubmissionRow) => {
	const listParams = new URLSearchParams(location.search)
	const extra: Record<string, string> = {}
	for (const key of ["elements[state]", "elements[type]"]) {
		const value = listParams.get(key)
		if (value) {
			extra[key] = value
		}
	}
	const search = listParams.get("filter[global]")
	if (search) {
		extra.bucket_search = search
	}

	return route("grp.supply-chain.supplier_submissions.show", [item.id]) + bucketQuery(undefined, extra)
}

const stateClass: Record<string, string> = {
	received: "text-gray-800 font-medium",
	under_review: "text-gray-700",
	more_information_requested: "text-amber-700",
	accepted: "text-green-700",
	not_proceeding: "text-red-600",
}
</script>

<template>
	<Table :resource="data" :name="tab" class="mt-5">
		<template #cell(submitted_at)="{ item }: { item: SupplierSubmissionRow }">
			<Link :href="submissionHref(item)" class="primaryLink whitespace-nowrap">
				{{ item.submitted_at ? useFormatTime(item.submitted_at) : "—" }}
			</Link>
		</template>
		<template #cell(supplier_code)="{ item }: { item: SupplierSubmissionRow }">
			<Link :href="route('grp.supply-chain.suppliers.show', [item.supplier_slug])" class="secondaryLink whitespace-nowrap" :title="item.supplier_name">{{ item.supplier_code }}</Link>
		</template>
		<template #cell(supplier_product_code)="{ item }: { item: SupplierSubmissionRow }">
			<template v-if="item.product">
				<Link :href="route('grp.supply-chain.supplier_products.show', [item.product.slug])" class="primaryLink whitespace-nowrap">{{ item.product.code }}</Link>
				<div class="text-xs text-gray-500">{{ item.product.name }}</div>
			</template>
			<template v-else-if="item.proposed_product_name">
				<span>{{ item.proposed_product_name }}</span>
				<div class="text-xs text-gray-500">{{ ctrans("New product") }}</div>
			</template>
		</template>
		<template #cell(type)="{ item }: { item: SupplierSubmissionRow }">
			{{ item.type_label }}
		</template>
		<template #cell(summary)="{ item }: { item: SupplierSubmissionRow }">
			<span v-if="item.price_change" class="whitespace-nowrap">
				<span v-if="item.price_change.current_cost !== null" class="text-gray-500">{{ locale.currencyFormatUnitCost(item.price_change.currency, item.price_change.current_cost) }} </span>
				→ {{ locale.currencyFormatUnitCost(item.price_change.currency, item.price_change.proposed_price ?? 0) }}
			</span>
			<template v-else>{{ item.summary }}</template>
		</template>
		<template #cell(state)="{ item }: { item: SupplierSubmissionRow }">
			<span class="whitespace-nowrap" :class="stateClass[item.state]">{{ item.state_label }}</span>
		</template>
		<template #cell(action)="{ item }: { item: SupplierSubmissionRow }">
			<Link :href="submissionHref(item)">
				<Button type="tertiary" size="xs" :label="ctrans('See detail')" />
			</Link>
		</template>
	</Table>
</template>
