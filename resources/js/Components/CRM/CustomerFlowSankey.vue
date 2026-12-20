<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 20 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import EdgeRequestSankey from "@/Components/Web/EdgeRequestSankey.vue"
import { ctrans } from "@/Composables/useTrans"

export type CustomerFlow = { customers: number; new: number; new_ordered: number; active_earlier: number; lapsed: number; tried: number }

const props = defineProps<{
	flow: CustomerFlow
}>()

const percent = (part: number, whole: number) => (whole ? `${((part / whole) * 100).toFixed(1)}%` : "")
const chart = computed(() => {
	const total = props.flow
	const earlier = total.customers - total.new
	const nodes = [
		{ id: "customers", label: ctrans("Customers"), value: total.customers, color: "#9ca3af", column: 0 },
		{ id: "new", label: ctrans("New, last 30 days"), value: total.new, color: "#2a78d6", column: 1 },
		{ id: "earlier", label: ctrans("Registered earlier"), value: earlier, color: "#6b7280", column: 1 },
		{ id: "ordered", label: ctrans("Ordered"), value: total.new_ordered, color: "#1baf7a", column: 2, outcome: "hit", note: ctrans(":percent of new", { percent: percent(total.new_ordered, total.new) }) },
		{ id: "notOrdered", label: ctrans("No order yet"), value: total.new - total.new_ordered, color: "#eda100", column: 2, outcome: "unknown", note: ctrans(":percent of new", { percent: percent(total.new - total.new_ordered, total.new) }) },
		{ id: "active", label: ctrans("Active"), value: total.active_earlier, color: "#0d9488", column: 2, outcome: "hit", note: ctrans("Invoiced in the last 90 days") },
		{ id: "lapsed", label: ctrans("Lost customers"), value: total.lapsed, color: "#e87ba4", column: 2, outcome: "blocked", note: ctrans("Bought before, nothing in the last 90 days") },
		{ id: "tried", label: ctrans("Tried, never bought"), value: total.tried, color: "#eda100", column: 2, outcome: "unknown", note: ctrans("Started an order, added products or connected a store") },
		{ id: "onlyRegistered", label: ctrans("Only registered"), value: earlier - total.active_earlier - total.lapsed - total.tried, color: "#d1d5db", column: 2, outcome: "unknown", note: ctrans("Nothing after registering") },
	]
	const links = [
		{ source: "customers", target: "new", value: total.new },
		{ source: "customers", target: "earlier", value: earlier },
		{ source: "new", target: "ordered", value: total.new_ordered },
		{ source: "new", target: "notOrdered", value: total.new - total.new_ordered },
		{ source: "earlier", target: "active", value: total.active_earlier },
		{ source: "earlier", target: "lapsed", value: total.lapsed },
		{ source: "earlier", target: "tried", value: total.tried },
		{ source: "earlier", target: "onlyRegistered", value: earlier - total.active_earlier - total.lapsed - total.tried },
	]
	return { nodes, links, total: total.customers }
})
</script>

<template>
	<EdgeRequestSankey :nodes="chart.nodes" :links="chart.links" :total="chart.total" />
</template>
