<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->
  
<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { Website } from "@/types/website"
import Icon from "@/Components/Icon.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSkull } from "@fal"
import Chart from "@/Components/Utils/Chart.vue"
import { computed } from "vue"
import { useLocaleStore } from "@/Stores/locale"

library.add(faSkull)

const props = defineProps<{
	data: { data: Website[] }
	tab?: string
	noVisitorsLabel: string
}>()

const locale = useLocaleStore()

function websiteShopRoute(website: Website) {
	return route("grp.org.shops.show.web.websites.show", [
		website.organisation_slug,
		website.shop_slug,
		website.slug,
	])
}

function websiteFulfilmentRoute(website: Website) {
	return route("grp.org.fulfilments.show.web.websites.show", [
		website.organisation_slug,
		website.fulfilment_slug,
		website.slug,
	])
}

const chartOptions = {
	responsive: true,
	maintainAspectRatio: false,
	plugins: {
		legend: {
			display: false,
		},
		tooltip: {
			enabled: false,
		},
	},
	scales: {
		x: {
			display: false,
		},
		y: {
			display: false,
		},
	},
	elements: {
		point: {
			radius: 0,
		},
	},
}

const visitorsCharts = computed(
	() =>
		new Map(
			props.data.data.map((website) => [
				website.slug,
				{
					labels: website.unique_visitors?.days ?? [],
					datasets: [
						{
							data: website.unique_visitors?.visitors ?? [],
							borderColor: "#4285F4",
							borderWidth: 1.5,
							tension: 0,
						},
					],
				},
			])
		)
)

</script>

<template>
	<Table :resource="data" :name="tab" class="mt-5">
		<template #cell(code)="{ item: website }">
			<Link
				v-if="website.shop_type === 'fulfilment'"
				:href="websiteFulfilmentRoute(website)"
				class="primaryLink">
				{{ website["code"] }}
			</Link>
			<Link v-else :href="websiteShopRoute(website)" class="primaryLink">
				{{ website["code"] }}
			</Link>
		</template>

		<template #cell(state)="{ item: website }">
			<Icon :data="website['state_icon']" class="px-1" />
		</template>

		<template #cell(unique_visitors)="{ item: website }">
			<div v-if="website.unique_visitors" class="flex items-center gap-x-2">
				<Chart
					type="line"
					:data="visitorsCharts.get(website.slug)"
					:options="chartOptions"
					class="h-8 w-24 shrink-0" />
				<span class="tabular-nums">{{ locale.number(website.unique_visitors.total) }}</span>
			</div>
			<span v-else class="text-xs text-gray-400">{{ noVisitorsLabel }}</span>
		</template>
	</Table>
</template>
