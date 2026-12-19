<script setup lang="ts">
import DataTable from "primevue/datatable"
import Column from "primevue/column"
import Row from "primevue/row"
import ColumnGroup from "primevue/columngroup"
import { ref, computed, inject, watch } from "vue"
import Tabs from "primevue/tabs"
import TabList from "primevue/tablist"
import Tab from "primevue/tab"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { Link } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { faYinYang, faShoppingBasket, faSitemap, faStore, faArrowRight, faFolderTree, faCopyright } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import axios from "axios"
import { debounce, get, groupBy } from 'lodash-es'
import DashboardCell from "./DashboardCell.vue"
import { formatInTimeZone } from "date-fns-tz"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { Intervals, Settings } from "@/types/Components/Dashboard"
library.add(faYinYang, faShoppingBasket, faSitemap, faStore, faArrowRight, faFolderTree, faCopyright)

interface Column {
	formatted_value: string  // "€0.00"
	raw_value: string  // "0.00"
	tooltip: string
	sortable?: boolean
	align?: string
}

interface Header {
	slug: string
	columns: {
		[key: string]: {  // key: 'baskets_created_org_currency', 'baskets_created_grp_currency', 'baskets_created_grp_currency_minified'
			[key: string]: Column  // key: '1y', '3m', '1m', '7d', '1d'
		}
	} | Column
}
interface Tables {
	[key: string]: {
		body: {

		}
		header: Header
		total: {

		}
		slug: string
		state: string
		columns: {
			baskets_created_org_currency: {
				'1y': {
					formatted_value: string  // "€0.00"
					raw_value: string  // "0.00"
					tooltip: string
				}
			}
		}
	}[]
}

const props = withDefaults(defineProps<{
	idTable: string  //  organisation_dashboard_tab
	tableData: {
		charts: []
		current_tab: string  // 'shops'
		id: string  // 'sales_table'
		tables: Tables
		tabs: {
			[key: string]: {
				icon: string
				title: string
				shows_sales?: boolean
			}
		}
	}
	intervals: Intervals
	settings: Settings
	currentTab: string
	showTabs?: boolean
}>(), {
	showTabs: true
})

const emits = defineEmits<(e: "onChangeTab", val: string) => void>()

const isLoadingOnTable = inject("isLoadingOnTable", ref(false))
const failedTableTab = inject("failedTableTab", ref<string | null>(null))

const layout = inject('layout', layoutStructure)

/** Midnight UTC — where the dashboard's day boundary falls — expressed in the user's own timezone. */
const utcDayStartInUserTime = computed(() => {
	const timezone = layout?.user?.timezone
	if (!timezone || timezone === 'UTC') {
		return null
	}

	const midnightUtc = new Date(new Date().toISOString().slice(0, 10) + 'T00:00:00Z')

	return formatInTimeZone(midnightUtc, timezone, 'HH:mm')
})

const openDashboardSettings = () => {
	window.dispatchEvent(new CustomEvent("open-dashboard-settings"))
}

const localCurrentTab = ref(props.tableData.current_tab)
watch(() => props.tableData.current_tab, (newVal) => {
	localCurrentTab.value = newVal
})

/**
 * Rows carrying parent_slug are child rows glued under their parent (e.g. Manual's Web/API
 * sales channels). A table containing them switches to lazy + controlled sorting so a sort
 * reorders parents only and children ride along; every other table keeps PrimeVue's own
 * sorting untouched.
 */
const orderedTabs = computed(() => {
	const tabs = Object.entries(props.tableData?.tabs ?? {}).map(([tabSlug, tab]) => ({ tabSlug, tab }))

	return [
		...tabs.filter(({ tab }) => tab.align !== "right"),
		...tabs.filter(({ tab }) => tab.align === "right"),
	]
})

const hasGroupedRows = computed(() => {
	const body = props.tableData.tables?.[localCurrentTab.value]?.body
	return !!body?.some((row: any) => row.parent_slug)
})

const groupSortField = ref<string | null>(null)
const groupSortOrder = ref<number>(0)

const onGroupSort = (event: { sortField: string, sortOrder: number }) => {
	if (!hasGroupedRows.value) {
		return
	}
	groupSortField.value = event.sortField
	groupSortOrder.value = event.sortOrder ?? 0
}

const compTableBody = computed(() => {
	const table = props.tableData.tables?.[localCurrentTab.value]
	if (!table) {
		return []
	}

	let body = table.body
	if (props.settings.model_state_type?.value === 'open') {
		body = body?.filter(row => row.state === 'active')
	}

	if (!hasGroupedRows.value || !body?.length) {
		return body
	}

	const parents = body.filter((row: any) => !row.parent_slug)
	const childrenByParent = groupBy(body.filter((row: any) => row.parent_slug), 'parent_slug')

	if (groupSortField.value && groupSortOrder.value) {
		const sortValue = (row: any) => Number(get(row, groupSortField.value as string)) || 0
		const comparator = (a: any, b: any) => (sortValue(a) - sortValue(b)) * groupSortOrder.value
		parents.sort(comparator)
		Object.values(childrenByParent).forEach(children => children.sort(comparator))
	}

	const orphans = { ...childrenByParent }
	const rows = parents.flatMap((parent: any) => {
		const children = orphans[parent.slug] ?? []
		delete orphans[parent.slug]
		return [parent, ...children]
	})

	return [...rows, ...Object.values(orphans).flat()]
})


// The link of a column is sent once for the column, not inside each interval
const intervalCell = (column: any) => {
	const cell = column?.[props.intervals.value]
	if (!cell) {
		return column
	}

	return column.route_target && !cell.route_target ? { ...cell, route_target: column.route_target } : cell
}

const showDashboardColumn = (column: any) => {

  const data_display_type=props.settings.data_display_type.value;
  const currency_type=props.settings.currency_type?.value;


  let show=true;


  if(column.data_display_type!='always'){
   if( column.data_display_type!==data_display_type){
      return false;
    }
  }

  if(column.currency_type!='always'){
    if(column.currency_type!==currency_type){
      return false;
    }
  }

  return show;

}

// Section: update Tab of the table
const debStoreTab = debounce((tab: string) => {
	axios.patch(route("grp.models.profile.update"), {
		settings: {
			[props.idTable]: tab,
		},
	}).then(() => {
		// isLoadingOnTable.value = false
	}).catch(() => {
		// isLoadingOnTable.value = false
	})
}, 800)
const updateTab = (value: string | number) => {
	const tabSlug = String(value)
	localCurrentTab.value = tabSlug
	emits('onChangeTab', tabSlug)
	debStoreTab(tabSlug)
}

const retryCurrentTab = () => {
	emits('onChangeTab', localCurrentTab.value)
}

const partnersNote = computed(() => {
	switch (props.settings.partners_type?.value) {
		case "production":
			return ctrans("Own-production sales to our companies are included, so totals can count goods twice. Customer sales shows the real group total")
		case "all":
			return ctrans("All product sales to our companies are included, so totals can count goods twice. Customer sales shows the real group total")
		default:
			return ctrans("Sales to our own companies are not included")
	}
})

const showsPartnersNote = computed(() => !!props.settings.partners_type && props.tableData.tabs?.[localCurrentTab.value]?.shows_sales !== false)



</script>

<template>
	<div class="relative bg-white mb-3 px-4">

		<div class="">
			<!-- Section: Tabs -->
			<Tabs v-if="showTabs" :value="localCurrentTab" class="overflow-x-auto text-xs md:text-base pb-2" @update:value="updateTab">
				<TabList>
					<template v-for="{ tabSlug, tab } in orderedTabs" :key="tabSlug">
						<Tab
							:value="tabSlug"
							:class="[tab.align === 'right' ? '!ml-auto' : '', '!outline-none focus-visible:bg-gray-100']"
							v-tooltip="tab.type === 'icon' ? tab.title : undefined"
							:aria-label="tab.title"
						>
							<FontAwesomeIcon v-if="tab.icon" :icon="tab.icon" :class="tab.type === 'icon' ? '' : 'mr-1.5'" fixed-width aria-hidden="true" />
							<template v-if="tab.type !== 'icon'">{{ tab.title }}</template>
						</Tab>
					</template>
				</TabList>
			</Tabs>

			<!-- Section: Table -->
			<DataTable
				:value="compTableBody"
				removableSort
				scrollable
				:lazy="hasGroupedRows"
				:sortField="hasGroupedRows ? groupSortField : undefined"
				:sortOrder="hasGroupedRows ? groupSortOrder : undefined"
				@sort="onGroupSort"
			>
				<template #empty>
					<div v-if="failedTableTab === localCurrentTab" role="alert" class="flex flex-col items-center justify-center gap-1 h-full text-center">
						<span class="text-red-700">{{ ctrans("This table could not be loaded.") }}</span>
						<button type="button" class="min-h-11 px-3 underline text-gray-700 hover:text-gray-900" @click="retryCurrentTab">
							{{ ctrans("Try again") }}
						</button>
					</div>
					<div v-else class="flex items-center justify-center h-full text-center">
						{{ ctrans("No data available.") }}
					</div>
				</template>

				<!-- Column (looping) -->
				<template
					v-for="(columnHeader, colSlug, colIndex) in props.tableData?.tables?.[localCurrentTab]?.header?.columns"
					:key="colSlug"
				>
					<Column
						v-if="showDashboardColumn(columnHeader)"
						:sortable="columnHeader.sortable"
						:sortField="`columns.${colSlug}.${intervals.value}.raw_value`"
						:field="colSlug"
						:frozen="columnHeader.frozen"
						:alignFrozen="columnHeader.alignFrozen"
						:style="columnHeader.type === 'icon' ? { width: '1px', whiteSpace: 'nowrap' } : {}"
					>
						<template #header>
							<div class="px-2 text-xs md:text-sm 2xl:text-base flex items-center w-full gap-x-2 font-semibold text-gray-600"
								:class="columnHeader.align === 'left' ? '' : 'justify-end text-right'"
								v-tooltip="columnHeader.tooltip"
							>
								<FontAwesomeIcon v-if="columnHeader.icon" :icon="columnHeader.icon" class="" fixed-width aria-hidden="true" />
								<span class="leading-5">{{ columnHeader.formatted_value }}</span>
								<FontAwesomeIcon v-if="columnHeader.iconRight" :icon="columnHeader.iconRight" class="" fixed-width aria-hidden="true" />
							</div>
						</template>

						<template #body="{ data: dataBody }">
							<div class="px-2 flex relative" :class="[ columnHeader.align === 'left' ? '' : 'justify-end text-right', ]" >
								<DashboardCell
									:interval="intervals"
									:cell="intervalCell(dataBody.columns?.[colSlug])"
								/>
							</div>
						</template>

						<template v-if="compTableBody && compTableBody.length > 0" #footer>
							<div class="px-2 flex relative" :class="columnHeader.align === 'left' ? '' : 'justify-end text-right'">
								<DashboardCell
									:interval="intervals"
									:cell="intervalCell(props.tableData.tables?.[localCurrentTab]?.totals?.columns?.[colSlug])"
								/>
							</div>
						</template>
					</Column>
				</template>

			</DataTable>

			<div v-if="isLoadingOnTable" class="z-10 absolute inset-0 bg-white/50 flex justify-center items-center text-5xl">
				<LoadingIcon />
			</div>

			<div class="mt-1 text-right text-[10px] text-gray-500">
				<template v-if="showsPartnersNote">
					{{ partnersNote }}
					(<button type="button" class="underline hover:text-gray-700" @click="openDashboardSettings">{{ ctrans('change') }}</button>) ·
				</template>
				{{ ctrans('Periods run from midnight UTC') }}<template v-if="utcDayStartInUserTime">
					{{ ctrans('(:time for you)', { time: utcDayStartInUserTime }) }}
				</template>
			</div>

		</div>
	</div>
</template>
<style scoped>
:deep(.p-tab) {
	@apply py-2.5 px-3 md:py-4 md:px-4;
}

:deep(.p-datatable-tbody > tr > td){
	padding: 0.25em !important;
	color: #7c7c7c !important;
}
:deep(.p-datatable-header-cell){
	padding: 0.25em !important;
	color: #7c7c7c !important;
}
:deep(.p-datatable-tfoot > tr > td){
	padding: 0.25em !important;
	color: #7c7c7c !important;
	border-top: 1px solid rgba(59, 59, 59, 0.5) !important;
}

:deep(.p-datatable-column-footer){
	font-weight: 400 !important;
	color: #474545 !important;
}

:deep(.p-datatable-scrollable .p-datatable-frozen-column) {
    position: sticky;
    background: var(--p-datatable-header-cell-background);
    z-index: 3;
}

:deep(.p-datatable-scrollable .p-datatable-tbody > tr > td) {
    z-index: 1;
}

:deep(.p-datatable-footer){
	display: none;
}
</style>
