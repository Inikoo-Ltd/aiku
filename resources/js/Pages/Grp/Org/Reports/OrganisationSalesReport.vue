<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 03 Feb 2025 23:37:54 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { inject, ref } from "vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import { Switch } from "@headlessui/vue"
import { useLocaleStore } from "@/Stores/locale"
import { RadioGroup, RadioGroupOption } from "@headlessui/vue"
import { Pie } from "vue-chartjs"
import { Chart as ChartJS, ArcElement, Tooltip, Legend, Colors } from "chart.js"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"

import DataTable from "primevue/datatable"
import Column from "primevue/column"
import Row from "primevue/row"
import ColumnGroup from "primevue/columngroup"
import { computed } from "vue"
import { useTruncate } from "@/Composables/useTruncate"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown } from "@far"
import { faPlay, faTriangle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Head } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { get } from 'lodash-es'
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useGetCurrencySymbol } from "@/Composables/useCurrency"
import Tag from "@/Components/Tag.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { faSortDown, faSortUp } from "@fas"
import Select from "primevue/select"
import { Link } from "@inertiajs/vue3"
import Dashboard from "@/Components/DataDisplay/Dashboard/DashboardOld.vue"

library.add(faTriangle, faChevronDown, faSortDown, faSortUp, faPlay)

const props = defineProps<{
	dashboard: any
	interval_options: {
		label: string
		labelShort: string
		value: string
	}[]
	dashboard_stats:{}
}>()

const selectedDateOption = ref<string>("ytd")
const locale = inject("locale", aikuLocaleStructure)
const checked = ref(true)

const datas = computed(() => {
	return props.dashboard.shops
		.filter((org) => {
			if (checked.value) {
                return org.state !== "closed"; // Exclude closed shops when checked is true
            }
            return true;
		})
		.map((org) => ({
			name: org.name,
			code: org.code,
			interval_percentages: org.interval_percentages,
			sales: org.sales || 0,
			route: org.route,
			currency:
				selectedCurrency.value.code === "org"
					? props.dashboard.currency.code
					: org.currency.code,
		}))
})
const currency = ref([
	{ name: "Organisation", code: "org" },
	{ name: "Shop", code: "shp" },
])

const selectedCurrency = ref(currency.value[0])
const isOrganisation = ref(selectedCurrency.value.code === "org")
const toggleCurrency = () => {
	selectedCurrency.value = isOrganisation.value ? currency.value[1] : currency.value[0]
}

function ShopDashboard(shop: any) {
	return route(shop.route.name, shop.route.parameters)
}
</script>

<template>
	<Head :title="ctrans('Dashboard')" />
	<div class="grid grid-cols-12 m-3 gap-4">

				<div class="col-span-12">
					<Dashboard 
						:dashboard="dashboard_stats"
						:checked="checked"
						tableType="org"/>	
				</div>
		
	</div>
</template>

<style>
.align-right {
	justify-items: end;
	text-align: right;
}

.transition-opacity {
	transition: opacity 0.3s ease-in-out;
}
</style>
