<script setup lang="ts">
import { usePage } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import TabSelector from "@/Components/Elements/TabSelector.vue"

import { computed, inject, ref } from "vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import CustomerShowcaseStats from "@/Components/Showcases/Grp/CustomerShowcaseStats.vue"

import { routeType } from "@/types/route"
import { FulfilmentCustomerStats } from "@/types/Pallet"
import { library } from "@fortawesome/fontawesome-svg-core"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { Link } from "@inertiajs/vue3"
import Tag from "@/Components/Tag.vue"
import { useLocaleStore } from "@/Stores/locale"
import Dialog from "@/Components/Utils/Dialog.vue"
import { get } from "lodash-es"
import ButtonPrimeVue from "primevue/button"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faLink, faLongArrowRight } from "@far"
import { faPencil, faTags, faWallet } from "@fal"
import {
	faSync,
	faCalendarAlt,
	faEnvelope,
	faPhone,
	faChevronRight,
	faExternalLink,
	faMapMarkerAlt,
	faAddressCard,
} from "@fal"
import { Address, AddressManagement } from "@/types/PureComponent/Address"
import CountUp from "vue-countup-v3"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { faCheck, faCheckCircle } from "@fas"
import Modal from "@/Components/Utils/Modal.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { textReplaceVariables } from "@/Composables/Workshop"
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
library.add(
	faWallet,
	faLink,
	faSync,
	faCalendarAlt,
	faEnvelope,
	faPhone,
	faChevronRight,
	faExternalLink,
	faMapMarkerAlt,
	faAddressCard,
	faLongArrowRight,
	faCheck,
	faCheckCircle,
	faTags
)

const props = defineProps<{
	welcome_message: string
	data: {
		addresses: AddressManagement
		address_update_route: routeType
		balance: {
			current: number
			credit_transactions: number
		}
		currency_code: string
		fulfilment_customer: {
			radioTabs: {
				[key: string]: boolean
			}
			number_pallets?: number
			number_pallets_state_received?: number
			number_stored_items?: number
			number_pallets_deliveries?: number
			number_pallets_returns?: number
			customer: {
				address: Address
			}
		}
		updateRoute: routeType
		stats: {
			[key: string]: FulfilmentCustomerStats
		}
		warehouse_summary: {
			[key: string]: number
		}
		webhook: {
			webhook_access_key: string | null
			domain: string
			route: routeType
		}
		route_action: {
			route: routeType
			label: string
			style: string
			type: string
		}[]
		rental_agreement: {
			billing_cycle_label: string | null
			stats?: {
				data: {
					id: number
					slug: string
					reference: string
					state: string
					billing_cycle: string
					pallets_limit: number
					route: routeType
				}
			}
			agreed_prices: {
				code: string
				name: string
				unit: string | null
				list_price: number
				percentage_off: number
				agreed_price: number
			}[]
			createRoute: routeType
			updated_at: string
		}
		recurring_bill: {
			route: routeType
			status: string // 'former' and 'current'
			start_date: string
			end_date: string
			total: number
			currency_code: string
		}
		status: string
		additional_data: {
			product: String
			size_and_weight: string
			shipments_per_week: string
		}
		approveRoute: routeType
	}
	tab: string
}>()


const locale = useLocaleStore()
const layout = inject("layout", retinaLayoutStructure)

const optionRadio = [
	{
		value: "pallets_storage",
		label: ctrans("Storage"),
	},
	{
		value: "items_storage",
		label: ctrans("Dropshipping"),
	},
	{
		value: "space_rental",
		label: ctrans("Space (Parking)"),
	},
]

const isLoading = ref<string | boolean>(false)
const isAgreedPricesOpen = ref(false)
const radioValue = ref<string[]>(
	Object.keys(props?.data?.fulfilment_customer?.radioTabs).filter(
		(key) => props?.data?.fulfilment_customer?.radioTabs[key]
	)
)
</script>

<template>
	<div v-if="welcome_message" class="p-8 pb-3 text-4xl font-bold">
		 <div v-html="textReplaceVariables(welcome_message, layout.iris_variables)"></div>
	</div>
	<!-- Section: Radiobox, Recurring bills balance, Rental agreement-->
	<div
		v-if="layout?.user?.fulfilment_active"
		class="px-8 grid max-w-2xl grid-cols-1 gap-x-2 gap-y-8 lg:max-w-7xl lg:grid-cols-3 pt-4">
		<div class="w-full max-w-lg space-y-4 justify-self-end">
			<div
				v-if="data?.balance?.current > 0"
				class="bg-indigo-50 border border-indigo-300 text-gray-700 flex flex-col justify-between px-4 py-5 sm:p-6 rounded-lg tabular-nums">
				<div class="w-full flex justify-between items-center">
					<div class="">
						<div class="text-base">
							{{ ctrans("balance") }}
						</div>
						<div class="text-xs text-gray-700/60">
							{{ useFormatTime(new Date()) }}
						</div>
					</div>

					<div class="rounded-md text-indigo-500/50 flex items-center justify-center">
						<FontAwesomeIcon
							icon="fal fa-wallet"
							class="text-4xl"
							fixed-width
							aria-hidden="true" />
					</div>
				</div>

				<div
					class="mt-8 fflex flex-col gap-x-2 gap-y-3 leading-none items-baseline text-2xl font-semibold text-org-500">
					<!-- In Total -->
					<div class="flex flex-col gap-y-1">
						<CountUp
							:endVal="data?.balance?.current"
							:duration="1.5"
							:scrollSpyOnce="true"
							:options="{
                        formattingFn: (value: number) => locale.currencyFormat(data.currency_code, value)
                    }" />
						<div class="text-gray-700/60 text-sm leading-4 font-normal">
							{{ data?.balance?.credit_transactions }} {{ ctrans("Credit transactions") }}
						</div>
					</div>
				</div>
			</div>

			<div class="grid md:grid-cols-2 gap-y-2 gap-x-1 sm:gap-x-2">
				<div
					v-for="radio in optionRadio"
					class="text-xs w-full sm:text-sm flex flex-auto items-center text-left gap-x-1.5 sm:gap-x-2 rounded-lg px-2 sm:px-3 py-2 select-none border disabled:bg-gray-300 disabled:cursor-default"
					v-tooltip="radioValue.includes(radio.value) ? ctrans('You are subscribed to this service') : ''"
				>
					<FontAwesomeIcon
						v-if="radioValue.includes(radio.value)"
						icon="fas fa-check-circle"
						class="text-green-500"
						fixed-width
						aria-hidden="true" />
					<FontAwesomeIcon
						v-else
						icon="fal fa-circle"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
					<span class="whitespace-nowrap" :class="radioValue.includes(radio.value) ? '' : 'text-gray-500'">{{ radio.label }}</span>
				</div>
			</div>

			<div class="border-t border-gray-200 pt-4 w-full max-w-full">
				<!-- Section: Recurring Bills -->
				<div
					v-if="data?.recurring_bill"
					class="block group relative w-full gap-x-2 border border-gray-300 px-4 py-4 rounded-lg mb-4">
					<div
						class="pl-2 leading-none text-lg"
						:style="{
							borderLeft: `4px solid ${layout.app.theme[0]}`,
						}">
						<div class="block text-lg font-semibold">{{ ctrans("Current Bill") }}</div>
						<div class="text-sm flex items-center gap-x-1">
							{{
								locale.currencyFormat(
									data?.recurring_bill?.currency_code,
									data?.recurring_bill?.total || 0
								)
							}}
						</div>
					</div>

					<!-- State Date & End Date -->
					<div class="pl-1 mt-4 grid grid-cols-9 gap-x-3">
						<div class="col-span-4 text-sm">
							<div class="text-gray-400">{{ ctrans("Start date") }}</div>
							<div class="font-medium">
								{{ useFormatTime(data?.recurring_bill?.start_date) }}
							</div>
						</div>

						<div class="flex justify-center items-center">
							<FontAwesomeIcon
								icon="fal fa-chevron-right"
								class="text-xs"
								fixed-width
								aria-hidden="true" />
						</div>

						<div class="col-span-4 text-sm">
							<div class="text-gray-400">{{ ctrans("End date") }}</div>
							<div class="font-medium">
								{{ useFormatTime(data?.recurring_bill?.end_date) }}
							</div>
						</div>
					</div>

					<div class="pl-1 mt-6 w-full flex items-end justify-between">
						<div class="flex h-fit">
						</div>

						<Link
							:href="
								route(
									data?.recurring_bill?.route?.name,
									data?.recurring_bill?.route?.parameters
								)
							"
							@start="() => (isLoading = 'loadingVisitRecurring')"
							@error="() => (isLoading = false)">
							<Button
								:type="'tertiary'"
								:loading="isLoading === 'loadingVisitRecurring'"
								size="s"
								:label="ctrans('See details')"
								iconRight="fal fa-external-link" />
						</Link>
					</div>
				</div>

				<!-- Section: Rental Agreement -->
				<div class="rounded-lg ring-1 ring-gray-300">
					<div
						class="border-b border-gray-300 py-2 px-2 pl-4 flex flex-wrap items-center justify-between gap-2">
						<div class="">
							{{ ctrans("Rental Agreement") }}
							<span
								v-if="data?.rental_agreement?.stats?.data?.reference"
								class="text-gray-400 text-sm whitespace-nowrap"
								>#{{ data?.rental_agreement?.stats?.data?.reference }}</span
							>
						</div>
						<Button
							v-if="data?.rental_agreement?.agreed_prices?.length"
							class="shrink-0 whitespace-nowrap"
							type="tertiary"
							size="xs"
							icon="fal fa-tags"
							:label="ctrans('Agreed prices')"
							@click="isAgreedPricesOpen = true" />
					</div>

					<!-- Stats -->
					<div v-if="data.rental_agreement.stats" class="p-5 space-y-2">
						<div class="flex gap-x-1 items-center text-sm">
							<div class="">{{ ctrans("Last updated") }}:</div>
							<div class="text-gray-500">
								{{ useFormatTime(data?.rental_agreement?.updated_at) }}
							</div>
						</div>
						<div class="flex gap-x-1 items-center text-sm">
							<div class="">{{ ctrans("Billing Cycle") }}:</div>
							<div class="text-gray-500">
								{{ data.rental_agreement.billing_cycle_label }}
							</div>
						</div>
						<div class="flex gap-x-1 items-center text-sm">
							<div class="">{{ ctrans("Pallet Limit") }}:</div>
							<div class="text-gray-500">
								{{
									data?.rental_agreement.stats?.data.pallets_limit ||
									`(${ctrans("No limit")})`
								}}
							</div>
						</div>
					</div>

					<div v-else class="text-center py-16">
						<div class="text-gray-500 text-xs mb-1">
							{{ ctrans("The rental agreement is not created yet.") }}
						</div>
					</div>
				</div>
			</div>
		</div>
		<div v-if="data.route_action" class="flex">
			<div class="w-64 border-gray-300">
				<div class="p-1" v-for="(btn, index) in data.route_action" :key="index">
					<ButtonWithLink
						:label="btn.label"
						:bindToLink="{ preserveScroll: true, preserveState: true }"
						:type="btn.style"
						:tooltip="btn.tooltip"
						full
						:routeTarget="btn.route"
                        :disabled="btn.disabled" />
				</div>
			</div>
		</div>
	</div>

	<!-- Container untuk card -->
	<div v-else class="grid grid-cols-3 gap-6 p-6">
		<!-- Card Informasi Perusahaan -->
		<div
			class="col-span-3 bg-green-50 rounded-lg shadow overflow-hidden border border-green-300 p-6">
			<h4 class="text-lg font-semibold text-green-800">
				{{ ctrans("Thank you for applying!") }}
			</h4>
			<p class="mt-2 text-sm text-green-700">
				{{
					ctrans(
						"Your application is under review. Please wait for further information from us."
					)
				}}
			</p>
		</div>

		<div
			class="col-span-2 bg-white rounded-lg shadow overflow-hidden border xhover:shadow-2xl transition-shadow duration-300">
			<div class="px-6 py-4 border-b border-gray-200">
				<h3 class="text-xl font-semibold ">{{ ctrans("My Details") }}</h3>
				<p class="mt-1 text-sm text-gray-500">
					{{ ctrans("Company and contact information.") }}
				</p>
			</div>
			<div class="p-6 grid grid-cols-2 gap-4">
				<div>
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Company Name") }}</h4>
					<p class="mt-1 text-lg font-semibold ">
						{{ props?.data?.fulfilment_customer?.customer?.company_name }}
					</p>
				</div>
				<div>
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Contact Name") }}</h4>
					<p class="mt-1 text-lg font-semibold ">
						{{ props?.data?.fulfilment_customer?.customer?.contact_name }}
					</p>
				</div>
				<div>
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Email") }}</h4>
					<p class="mt-1 text-lg font-semibold ">{{ props?.data?.fulfilment_customer?.customer?.email }}</p>
				</div>
				<div>
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Phone") }}</h4>
					<p class="mt-1 text-lg font-semibold ">{{ props?.data?.fulfilment_customer?.customer?.phone }}</p>
				</div>
				<div class="col-span-2">
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Address") }}</h4>
					<p
						class="mt-1 text-sm text-gray-700"
						v-html="props?.data?.fulfilment_customer?.customer?.address.formatted_address"></p>
				</div>
				<div>
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Status") }}</h4>
					<p
						class="mt-1 text-sm font-semibold"
						:class="{
							'text-green-700': props?.data?.fulfilment_customer?.customer?.state === 'active',
							'text-red-700': props?.data?.fulfilment_customer?.customer?.state !== 'active',
						}">
						{{ props?.data?.fulfilment_customer?.customer?.state }}
					</p>
				</div>
			</div>
		</div>

		<div class="rounded-lg shadow overflow-hidden border border-[#0F1626] h-fit">
			<div
				class="px-6 py-4 border-b border-[#0F1626] bg-gradient-to-r from-gray-900 to-gray-800">
				<h4 class="text-2xl font-bold text-white">{{ ctrans("Contact Us") }}</h4>
			</div>
			<div class="p-6 bg-white">
				<div class="mb-6">
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Email") }}</h4>
					<p class="mt-2 text-lg font-semibold text-[#0F1626] hover:text-gray-500">
						<a :href="'mailto:' + 'info@aw-fulfilment.co.uk'" class="hover:underline">{{
							props?.data?.fulfilment_customer.customer?.email
						}}</a>
					</p>
				</div>
				<div class="mb-6">
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Phone") }}</h4>
					<p class="mt-2 text-lg font-semibold text-[#0F1626] hover:text-gray-500">
						{{ props?.data?.fulfilment_customer.customer?.phone }}
					</p>
				</div>
				<div class="mb-6">
					<h4 class="text-sm font-medium text-gray-500">{{ ctrans("Office Address") }}</h4>
					<div
						v-html="props?.data?.fulfilment_customer.customer?.address?.formatted_address"
						class="mt-2 text-lg font-semibold " />
				</div>
			</div>
		</div>

	</div>

	<Modal
		:isOpen="isAgreedPricesOpen"
		width="w-full max-w-2xl"
		closeButton
		@onClose="isAgreedPricesOpen = false">
		<div class="mb-3 text-sm font-semibold text-gray-500">
			{{ ctrans("Agreed prices") }}
			<span class="font-normal text-gray-400">({{ ctrans("excl. VAT") }})</span>
		</div>
		<div class="overflow-x-auto">
			<table class="w-full text-sm">
				<thead class="whitespace-nowrap border-b border-gray-300 text-gray-500">
					<tr>
						<th scope="col" class="py-2 pr-4 text-left font-medium">{{ ctrans("Item") }}</th>
						<th scope="col" class="px-4 py-2 text-right font-medium">{{ ctrans("Standard price") }}</th>
						<th scope="col" class="px-4 py-2 text-right font-medium">{{ ctrans("Discount") }}</th>
						<th scope="col" class="py-2 pl-4 text-right font-medium first-letter:uppercase">{{ ctrans("agreed price") }}</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-200 tabular-nums">
					<tr v-for="price in data.rental_agreement.agreed_prices" :key="price.code">
						<td class="py-2 pr-4">{{ price.name }}</td>
						<td class="whitespace-nowrap px-4 py-2 text-right text-gray-500">
							{{ locale.currencyFormat(data.currency_code, price.list_price) }}
						</td>
						<td class="whitespace-nowrap px-4 py-2 text-right text-gray-500">
							{{ price.percentage_off.toFixed(2) }}%
						</td>
						<td class="whitespace-nowrap py-2 pl-4 text-right font-semibold">
							{{ locale.currencyFormatUnitCost(data.currency_code, price.agreed_price) }}
							<span v-if="price.unit" class="font-normal text-gray-500">/ {{ price.unit }}</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</Modal>
</template>
