<script setup lang="ts">
import Modal from "@/Components/Utils/Modal.vue"
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import DataTable from "primevue/datatable"
import Column from "primevue/column"
import IconField from "@/Components/Pure/IconField.vue"
import InputIcon from "@/Components/Pure/InputIcon.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { routeType } from "@/types/route"
import axios from "axios"
import { debounce } from "lodash-es"
import { useForm } from "@inertiajs/vue3"
import { faBox, faCloud, faCompressWide, faExpandArrowsAlt, faPallet, faSearch, faSpinner, faStopCircle } from "@fal"
import { faMinus, faPlus, faSave, faUndo } from "@fas"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import Image from "@common/Components/Image.vue"
import NumberWithButtonSave from "../NumberWithButtonSave.vue"
import LoadingIcon from "./LoadingIcon.vue"
import ProductUnitLabel from "./Product/ProductUnitLabel.vue"
import PurchaseOrderItemStockInfo from "@/Components/Procurement/PurchaseOrderItemStockInfo.vue"
import SupplierCannotMakeNote from "@/Components/Procurement/SupplierCannotMakeNote.vue"
import PurchaseOrderSuggestButton from "@/Components/Procurement/PurchaseOrderSuggestButton.vue"
import { getOrderingLevels, unitsPerOrderingLevel, suggestionAtOrderingLevel, type OrderingLevel } from "@/Composables/useOrderingLevel"

library.add(
	faSearch,
	faPlus,
	faMinus,
	faSpinner,
	faCloud,
	faUndo,
	faExpandArrowsAlt,
	faSave,
	faCompressWide,
	faPallet,
	faBox,
	faStopCircle
)

const props = defineProps<{
	fetchRoute: routeType
	action: any
	current: string | number
	typeModel: string
	currentTab: string
	isPartner?: boolean
}>()

const activeLevel = defineModel<OrderingLevel>("level", { default: "units" })

const levels = getOrderingLevels().filter((l) => !props.isPartner || l.key === "skos")

const isOrderingByLevel = computed(() => props.typeModel === "purchase_order")

const level = computed(() => levels.find((l) => l.key === activeLevel.value) ?? levels[0])

const unitsPerLevel = (row: any) => unitsPerOrderingLevel(row, activeLevel.value)

const quantityAtLevel = (row: any) => Number(row.quantity_ordered ?? 0) / unitsPerLevel(row)

const onLevelQuantityChange = (slotProps: any, value: number) => {
	slotProps.data.quantity_ordered = Number(value) * unitsPerLevel(slotProps.data)
	debSubmitProducts(props.action, slotProps)
}

const emits = defineEmits<{
	(e: "optionsList", value: any[]): void
	(e: "update:currentTab", value: string): void
	(e: "update:tab", value: string): void
}>()

const model = defineModel()
const products = ref<any[]>([])
const optionsMeta = ref(null)
const optionsLinks = ref(null)
const isLoading = ref<string | boolean>(false)
const searchQuery = ref("")
const iconStates = ref<Record<number, { increment: string; decrement: string }>>({})
const addedProductIds = ref(new Set<number>())
const addedOrderIds = ref(new Set<number>())

// Method: click Tab
const onClickProduct = async (tabSlug: string) => {
	emits("update:currentTab", tabSlug)
	closeModal()
}

const isRowUnavailable = (data: any): boolean => {
	if (props.typeModel === "purchase_order" || props.typeModel === "service") {
		return false
	}
	return !data?.available_quantity || Number(data?.quantity_ordered) > Number(data?.available_quantity)
}

const rowClass = (data: any): string => {
	return isRowUnavailable(data) ? "row-unavailable" : ""
}

const pickedUnits = (orgStock: any, row: any) => {
	const perOuter = Number(orgStock.quantity) || 0
	const ordered = Number(row?.quantity_ordered) || 0
	return ordered > 0 ? perOuter * ordered : perOuter
}

const onQuantityChange = (slotProps: any) => {
	debSubmitProducts(props.action, slotProps)
}


const closeModal = () => {
	model.value = false
}

const resetProducts = () => {
	products.value = []
	optionsMeta.value = null
	optionsLinks.value = null
}

const getUrlFetch = (additionalParams: {}) => {
	return route(props.fetchRoute.name, {
		...props.fetchRoute.parameters,
		...additionalParams,
	})
}

const fetchProductList = async (url?: string, append = false) => {
	isLoading.value = "fetchProduct"
	const urlToFetch = url || route(props.fetchRoute.name, props.fetchRoute.parameters)

	try {
		const response = await axios.get(urlToFetch)
		const data = response.data

		if (append) {
			products.value = [...products.value, ...data.data]
		} else {
			resetProducts()
			products.value = data.data
		}

		optionsMeta.value = data.meta
		optionsLinks.value = data.links

		if (!addedProductIds.value) {
			addedProductIds.value = new Set()
		}
		if (!addedOrderIds.value) {
			addedOrderIds.value = new Set()
		}
		data.data.forEach((product: any) => {
			if (product.purchase_order_id) {
				addedProductIds.value.add(product.purchase_order_id)
			} else if (product.order_id) {
				addedOrderIds.value.add(product.order_id)
			}
		})

		emits("optionsList", products.value)
	} catch (error) {
		console.error("Error fetching product list:", error)
	} finally {
		isLoading.value = false
	}
}

const isSearchLoading = ref(false)

const debouncedFetch = debounce(async (query: string) => {
	isSearchLoading.value = true
	try {
		const url = getUrlFetch({ "filter[global]": query.trim() || undefined })
		await fetchProductList(url)
	} finally {
		isSearchLoading.value = false
	}
}, 300)

const onSearchQuery = (query: string) => {
	debouncedFetch(query)
}

const formProducts = useForm({
	quantity_ordered: 0,
})

const notifySuccessProduct = (abc: string) => {

}

const notifyFailedProduct = () => {
	notify({
		title: ctrans("Something went wrong!"),
		text: ctrans("Failed to add or update the quantity"),
		type: "error",
	})
}
const refreshSingleProduct = async (productData: any) => {
	try {
		const url = route(props.fetchRoute.name, {
			...props.fetchRoute.parameters,
			'filter[global]': productData.code,
		})
		const response = await axios.get(url)
		const updated = response.data.data.find((p: any) => p.id === productData.id)
		if (updated) {
			const idx = products.value.findIndex((p: any) => p.id === productData.id)
			if (idx !== -1) {
				products.value[idx] = updated
			}
			if (updated.purchase_order_id) {
				addedProductIds.value.add(updated.purchase_order_id)
			}
		}
	} catch (error) {
		console.error("Error refreshing product:", error)
	}
}

const isXxLoading = ref<number | null>(null)

const onSubmitPurchaseOrderProduct = async (product: any) => {
	const row = product.data
	isXxLoading.value = row.id

	try {
		if (Number(row.quantity_ordered) > 0 && row.saveRoute) {
			const method = String(row.saveRoute.method ?? 'post').toLowerCase()
			await axios[method](route(row.saveRoute.name, row.saveRoute.parameters), {
				quantity_ordered: row.quantity_ordered,
			})
			await refreshSingleProduct(row)
			notify({ title: ctrans('Success'), text: ctrans('Quantity updated'), type: 'success' })
		} else if (Number(row.quantity_ordered) === 0 && row.deleteRoute) {
			await axios.delete(route(row.deleteRoute.name, row.deleteRoute.parameters))
			await refreshSingleProduct(row)
			notify({ title: ctrans('Success'), text: ctrans('Product successfully deleted.'), type: 'success' })
		}
	} catch (error: any) {
		notify({
			title: ctrans('Something went wrong'),
			text: error?.response?.data?.message || ctrans('Failed to add or update the quantity'),
			type: 'error',
		})
	} finally {
		isXxLoading.value = null
	}
}

const onSubmitAddProducts = async (data: any, product: any) => {
	if (props.typeModel === "purchase_order") {
		await onSubmitPurchaseOrderProduct(product)
		return
	}

	const productId = product.data.purchase_order_id
	const orderId = product.data.order_id
	isXxLoading.value = product.data.id

	try {
		if (product.data.quantity_ordered > 0) {
			if (
				(addedProductIds.value && addedProductIds.value.has(productId)) ||
				(addedOrderIds.value && addedOrderIds.value.has(orderId))
			) {

				// Update product
				if (product.data.purchase_order_id || product.data.order_id) {
					formProducts
						.transform(() => ({
							quantity_ordered: product.data.quantity_ordered,
						}))
						.patch(
							route(product?.data?.updateRoute?.name || "#", {
								...product.data.updateRoute?.parameters,
							}),
							{
								onError: (errors) => {
									notifyFailedProduct()
								},
								onSuccess: () => {
									notifySuccessProduct('xxxx')
								}
							}
						)
				}
			} else if (props.typeModel === "purchase_order") {
				formProducts
					.transform(() => ({
						quantity_ordered: product.data.quantity_ordered,
					}))
					.post(
						route(data.route?.name || "#", {
							...data.route?.parameters,
							orgSupplierProduct: product.data.id,
						}),
						{
							onError: () => {
								notifyFailedProduct()
							},
							onSuccess: async () => {
								notifySuccessProduct('yyyyy')
								await refreshSingleProduct(product.data)
							}
						}
					)
			} else if (props.typeModel === "order" || props.typeModel === "service") {
				formProducts
					.transform(() => ({
						quantity_ordered: product.data.quantity_ordered,
					}))
					.post(
						route(data.route?.name || "#", {
							...data.route?.parameters,
							historicAsset: product.data.historic_id,
						}),
						{
							onError: (errors) => {
								notifyFailedProduct()
							},
							onSuccess: () => {
								notifySuccessProduct('gggg')
							}
						}
					)

				// Refresh list and update addedProductIds
				onSearchQuery(searchQuery.value)
				if (productId) {
					addedProductIds.value.add(productId)
					iconStates.value[productId] = {
						increment: "fal fa-cloud",
						decrement: "fal fa-undo",
					}
				}
			}


		} else if (product.data.quantity_ordered === 0) {
			// Handle delete
			if (addedProductIds.value && addedProductIds.value.has(productId)) {
				formProducts.delete(
					route(product?.data?.deleteRoute?.name || "#", {
						...product.data.deleteRoute?.parameters,
					}), {
						onError: (errors) => {
							notify({
								title: ctrans("Something went wrong"),
								text: errors.message || ctrans("Please try again later or contact administrator."),
								type: "error",
							})
						},
						onSuccess: () => {
							notify({
								title: ctrans("Success!"),
								text: ctrans("Product successfully deleted."),
								type: "success",
							})
						}
					}
				)

				// Remove product ID from the addedProductIds set
				addedProductIds.value.delete(productId)

				// Refresh the list to reflect changes
				await fetchProductList()
			}
		}
	} catch (error) {
		console.error("Error adding/updating/deleting product:", error)

		// Notify error
		notify({
			title: ctrans("Something went wrong"),
			text: ctrans("An error occurred while processing the product."),
			type: "error",
		})
	}

	isXxLoading.value = null
}
const debSubmitProducts = debounce(onSubmitAddProducts, 500)


const onFetchNext = async (event: Event) => {
	const target = event.target as HTMLElement
	const nearBottom = target.scrollHeight - target.scrollTop - target.clientHeight < 150
	if (nearBottom && optionsLinks.value?.next && !isLoading.value) {
		await fetchProductList(optionsLinks.value.next, true)
	}
}




watch(searchQuery, (newValue) => {
	debouncedFetch(newValue)
})

const debouncedFetchNext = debounce(onFetchNext, 200)

const attachScrollListener = () => {
	const tableBody = document.querySelector(".p-datatable-tbody")?.closest(".p-datatable-table-container")
		?? document.querySelector(".p-datatable-scrollable-body")
	if (tableBody) {
		tableBody.removeEventListener("scroll", debouncedFetchNext)
		tableBody.addEventListener("scroll", debouncedFetchNext)
	}
}

onMounted(() => {
	onSearchQuery(searchQuery.value)
})

onUnmounted(() => {
	const tableBody = document.querySelector(".p-datatable-tbody")?.closest(".p-datatable-table-container")
		?? document.querySelector(".p-datatable-scrollable-body")
	if (tableBody) {
		tableBody.removeEventListener("scroll", debouncedFetchNext)
	}
})

watch(() => model.value, async (newValue) => {
	if (newValue === true) {
		onSearchQuery(searchQuery.value)
		await nextTick()
		attachScrollListener()
	}
})
</script>

<template>
	<KeepAlive>
		<Modal :isOpen="model" @onClose="closeModal" :closeButton="true" width="w-full max-w-2xl md:max-w-5xl">
			<div class="flex flex-col justify-between h-[600px] overflow-y-auto pb-4 px-3">
				<div>
					<!-- Title -->
					<div class="flex justify-center py-2 text-gray-600 font-medium mb-3">
						<h2>{{ typeModel === 'service' ? ctrans('Services') : ctrans('Products') }}</h2>
					</div>

					<!-- Search and Table -->
					<div class=" flex items-start gap-x-2 gap-y-2 flex-col mt-4">
						<div class="card w-full ">
							<DataTable
								:value="products"
								:rowClass="rowClass"
								scrollable
								scrollHeight="400px"
								:loading="isLoading === 'fetchProduct'">
								<template #header>
									<div class="flex flex-col gap-2">
										<div class="flex justify-between items-center">
											<div class="flex items-center">
												<FontAwesomeIcon
													@click="onClickProduct('products')"
													icon="fal fa-compress-wide"
													v-tooltip="'maximize '"
													class="text-gray-500 hover:text-gray-700 text-lg cursor-pointer" fixed-width />
											</div>

											<div class="flex items-center gap-2">
												<IconField>
													<InputIcon>
														<FontAwesomeIcon
															icon="fal fa-search"
															class="text-gray-500"
															fixed-width
															aria-hidden="true" />
													</InputIcon>
													<InputText
														v-model="searchQuery"
														:placeholder="ctrans('Search products')"
														@input="onSearchQuery(searchQuery)"
														class="border border-gray-300 rounded-lg px-4 py-2 text-sm" />
												</IconField>
											</div>
										</div>

										<div v-if="isOrderingByLevel && levels.length > 1" class="flex items-end gap-1 border-b border-gray-200">
											<button
												v-for="item in levels"
												:key="item.key"
												type="button"
												class="px-3 py-1.5 text-sm border-b-2 -mb-px transition"
												:class="item.key === activeLevel
													? 'border-indigo-500 text-indigo-600 font-medium'
													: 'border-transparent text-gray-500 hover:text-gray-700'"
												@click="activeLevel = item.key">
												<FontAwesomeIcon :icon="item.icon" aria-hidden="true" fixed-width />
												{{ item.tab }}
											</button>
										</div>
									</div>
								</template>

								<template #empty> {{ ctrans("No Product found") }}. </template>

								<!-- Loading Icon -->
								<template #loading>
									<div class="text-5xl">
										<LoadingIcon />
									</div>
								</template>

								<Column v-if="typeModel !== 'service'" header="Image">
									<template #body="slotProps">
										<div class="w-16 h-16 rounded">
											<Image :src="slotProps.data.image_thumbnail" />
										</div>
									</template>
								</Column>
								<Column field="code" header="Code"></Column>
								<Column field="name" :header="isOrderingByLevel ? level.description : 'Name'">
									<template #body="slotProps">
										<div>
											<div>
												<span v-if="isOrderingByLevel && activeLevel !== 'units'" class="font-medium">
													{{ unitsPerLevel(slotProps.data) }}x
												</span>
												<ProductUnitLabel
													v-else-if="slotProps.data?.units"
													:units="slotProps.data.units"
													:unit="slotProps.data.unit"
													class="mr-1 border-green-600 text-teal-600" />
												{{ slotProps.data?.name }}
											</div>
											<div v-if="typeModel !== 'purchase_order' && typeModel !== 'service'" class="opacity-60 text-sm italic" :class="slotProps.data?.available_quantity ? '' : 'text-red-500'">
												{{ ctrans("Available quantity") }}: {{ slotProps.data?.available_quantity }}
											</div>
											<div
												v-for="orgStock in slotProps.data?.org_stocks || []"
												:key="orgStock.code"
												class="text-xs text-teal-600">
												{{ ctrans("Picked as") }}: {{ pickedUnits(orgStock, slotProps.data) }} ×
												<span v-tooltip="orgStock.name">{{ orgStock.code }} ({{ ctrans("SKOs") }})</span>
												<span v-if="orgStock.units_per_sku"> ({{ ctrans("packed in") }} {{ orgStock.units_per_sku }}s)</span>
											</div>
											<SupplierCannotMakeNote v-if="slotProps.data.cannot_make" :report="slotProps.data.cannot_make" />
											<PurchaseOrderItemStockInfo
												v-if="typeModel === 'purchase_order'"
												:item="slotProps.data"
												:isPartner="isPartner"
												:inCartons="activeLevel === 'cartons'" />
										</div>
									</template>
								</Column>
								<Column v-if="typeModel === 'service'" header="Price" style="width: 12%">
									<template #body="slotProps">
										<span>
											{{ useLocaleStore().currencyFormat(slotProps.data.currency_code, slotProps.data.price) }}
										</span>
									</template>
								</Column>
								<Column :header="isOrderingByLevel ? level.quantity : ''" style="width: 8%">
									<template #body="slotProps">
											<NumberWithButtonSave
												v-if="isOrderingByLevel"
												:key="`${slotProps.data.id}-${activeLevel}`"
												isWithRefreshModel
												:modelValue="quantityAtLevel(slotProps.data)"
												:min="0"
												:isLoading="isXxLoading === slotProps.data.id"
												@update:modelValue="(value) => onLevelQuantityChange(slotProps, value)"
												noUndoButton
												noSaveButton
											/>
											<NumberWithButtonSave
												v-else
												:key="slotProps.data.id"
												isWithRefreshModel
												v-model="slotProps.data.quantity_ordered"
												:min="1"
												:isLoading="isXxLoading === slotProps.data.id"
												aonSave="(e)=> onSubmitAddProducts(action, slotProps)"
												@update:modelValue="(e) => onQuantityChange(slotProps)"
												noUndoButton
												noSaveButton
												xbindToTarget="{
													max: slotProps.data?.available_quantity,
												}"
												xreadonly="!slotProps.data?.available_quantity"
											/>
											<PurchaseOrderSuggestButton
												v-if="typeModel === 'purchase_order' && isOrderingByLevel"
												:item="slotProps.data"
												:isPartner="isPartner"
												:quantityLabel="(skos: number) => `${useLocaleStore().number(suggestionAtOrderingLevel(slotProps.data, skos, activeLevel))} ${suggestionAtOrderingLevel(slotProps.data, skos, activeLevel) === 1 ? level.singular : level.quantity}`"
												@suggest="(skos) => onLevelQuantityChange(slotProps, suggestionAtOrderingLevel(slotProps.data, skos, activeLevel))" />
									</template>
								</Column>

								<template #footer>
									<div class="text-center">
										{{ typeModel === 'service' ? ctrans("Services") : ctrans("Products") }}: {{ products ? products.length : 0 }}
									</div>
								</template>
							</DataTable>
						</div>
					</div>
				</div>
			</div>
		</Modal>
	</KeepAlive>
</template>

<style scoped>
:deep(.p-datatable-tbody > tr.row-unavailable),
:deep(.p-datatable-tbody > tr.row-unavailable > td) {
	background-color: theme('backgroundColor.red.100') !important;
}

.p-datatable .p-datatable-loading-overlay {
	background: transparent !important;
	box-shadow: none !important;
}

.p-datatable .p-datatable-loading-overlay .p-datatable-loading {
	background: none !important;
	border: none !important;
	box-shadow: none !important;
}

.custom-input-number :deep(.app-input-number) {
	--app-input-number-button-width: 35px;
	height: 35px;
}

.custom-button {
	width: var(--app-input-number-button-width, 35px);
	height: var(--app-input-number-button-width, 35px);
	display: flex;
	align-items: center;
	justify-content: center;
	cursor: pointer;
	background-color: theme('backgroundColor.neutral.100');
	border-radius: 4px;
}

/* InputNumber customization */
.custom-input-number :deep(.app-input-number) {
	--app-input-number-button-width: 35px; /* Standardize width for all buttons */
	height: 35px; /* Align button height */
}

/* Optional: Hover effect for buttons */
.custom-button:hover {
	background-color: #e0e0e0;
}

.animate-spin {
	animation: spin 1s linear infinite;
}
@keyframes spin {
	0% {
		transform: rotate(0deg);
	}
	100% {
		transform: rotate(360deg);
	}
}
</style>
