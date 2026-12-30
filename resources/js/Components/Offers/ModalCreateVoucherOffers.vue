<script setup lang="ts">
import { offerEndAt } from "@/Composables/useOffers"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { ref, computed, watch, inject } from "vue"
import RadioButton from "@/Components/Pure/RadioButton.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { notify } from "@kyvg/vue3-notification"
import { router } from "@inertiajs/vue3"
import Image from "@/Common/Components/Image.vue"
import axios from "axios"
import PureInput from "../Pure/PureInput.vue"
import InformationIcon from "../Utils/InformationIcon.vue"
import Toggle from "../Pure/Toggle.vue"
import PureMultiselectInfiniteScroll from "../Pure/PureMultiselectInfiniteScroll.vue"
import { faSpinnerThird, faCheckCircle, faTimesCircle } from "@fas"
import LoadingIcon from "../Utils/LoadingIcon.vue"
library.add(faSpinnerThird, faCheckCircle, faTimesCircle)
const props = defineProps<{
	shop_data: {
		id: number
		organisation: string
		offercampaign: string
		slug: string
		currency_code: string
		default_dates: {
			start: string
			end: string
		}
	}
}>()

const isOpenModal = ref(false)
const openModal = () => {
	resetForm()
	startDate.value = new Date(props.shop_data.default_dates.start)
	endDate.value = new Date(props.shop_data.default_dates.end)
	isOpenModal.value = true
}

const closeModal = () => {
	isOpenModal.value = false
	resetForm()
}
const isLoadingSubmit = ref(false)

type VoucherType = "percentage_off" | "amount_off" | "discounted_shipping" | "gift"
const offerType = ref<VoucherType>("percentage_off")
const offerTypeOptions: { value: VoucherType; label: string }[] = [
	{ value: "percentage_off", label: "Percentage off" },
	{ value: "amount_off", label: "Amount off" },
	{ value: "discounted_shipping", label: "Discounted shipping" },
	{ value: "gift", label: "Free Gift" },
]
const isPercentageOff = computed(() => offerType.value === "percentage_off")
const isAmountOff = computed(() => offerType.value === "amount_off")
const isFreeGift = computed(() => offerType.value === "gift")

const MAX_AMOUNT_OFF_RATIO = 0.3
const amountOff = ref<number | null>(null)
const maxAmountOff = computed(() =>
	Math.round((offerAmount.value ?? 0) * MAX_AMOUNT_OFF_RATIO * 100) / 100
)

const productId = ref<number | null>(0)
const selectedProduct = ref<any | null>(null)
const quantity = ref<number | null>(1)
const discountPercentage = ref<number | null>(null)
const offerVoucher = ref("")
const offerLabel = ref("")
const offerAmount = ref<number | null>(0)

const selectedProductImage = computed(() =>
    selectedProduct.value?.web_images?.main?.original || null
)

const startDate = ref<Date | null>(
	props.shop_data.default_dates?.start ? new Date(props.shop_data.default_dates.start) : null
)

const endTime = ref<Date | null>(null)
const endDate = ref<Date | null>(
	props.shop_data.default_dates?.end ? new Date(props.shop_data.default_dates.end) : null
)
const reuseCustomer = ref(false)
const showOnCustomerDashboard = ref(false)

const isCheckingVoucher = ref(false)
const voucherExists = ref<boolean | null>(null)
let voucherCheckTimeout: ReturnType<typeof setTimeout> | null = null

const checkVoucherExistence = async (code: string) => {
	isCheckingVoucher.value = true
	try {
		const { data } = await axios.get(
			route("grp.org.shops.show.discounts.campaigns.check_voucher", {
				organisation: props.shop_data.organisation,
				shop: props.shop_data.slug,
				offerCampaign: props.shop_data.offercampaign,
			}),
			{ params: { code } }
		)
		voucherExists.value = data.exists
	} catch (error) {
		voucherExists.value = null
	} finally {
		isCheckingVoucher.value = false
	}
}

watch(offerVoucher, (value) => {
	voucherExists.value = null

	if (voucherCheckTimeout) {
		clearTimeout(voucherCheckTimeout)
	}

	const code = value?.trim()
	if (!code || /\s/.test(value ?? "")) {
		isCheckingVoucher.value = false
		return
	}

	voucherCheckTimeout = setTimeout(() => checkVoucherExistence(code), 400)
})

// target (single selection)
type TargetType = "shop" | "department" | "subdepartment" | "family" | "collection" | "product"
const target = ref<TargetType | null>("shop")

const categoryFilters = ref<number | null>(null)
const collectionFilters = ref<number | null>(null)
const productFilters = ref<number | null>(null)

const shopId = props.shop_data.id
const shopSlug = props.shop_data.slug

type CategoryTarget = "department" | "subdepartment" | "family"

const categoryRoutes: Record<
	CategoryTarget,
	{ name: string; parameters: Record<string, unknown> }
> = {
	department: {
		name: "grp.json.shop.departments",
		parameters: { shop: shopSlug },
	},
	subdepartment: {
		name: "grp.json.shop.sub_departments",
		parameters: { shop: shopId },
	},
	family: {
		name: "grp.json.shop.families",
		parameters: { shop: shopId },
	},
}

const isCategoryTarget = (t: TargetType | null): t is CategoryTarget =>
	t === "department" || t === "subdepartment" || t === "family"

const activeCategoryRoute = computed(() =>
	isCategoryTarget(target.value) ? categoryRoutes[target.value] : null
)

const collectionRoute = {
	name: "grp.json.shop.catalogue.collections",
	parameters: { shop: shopSlug, scope: shopSlug },
}

const productFetchRoute = {
	name: "grp.json.shop.products",
	parameters: { shop: shopSlug },
}

const targetOptions: { value: TargetType; label: string }[] = [
	{ value: "shop", label: "Shop" },
	{ value: "department", label: "Department" },
	{ value: "subdepartment", label: "Sub Department" },
	{ value: "family", label: "Family" },
	{ value: "collection", label: "Collection" },
	{ value: "product", label: "Product" },
]

const today = new Date(new Date().setHours(0, 0, 0, 0))

function formatDate(date: Date | null) {
	if (!date) return null

	const year = date.getFullYear()
	const month = String(date.getMonth() + 1).padStart(2, "0")
	const day = String(date.getDate()).padStart(2, "0")

	return `${year}-${month}-${day}`
}

const targetTypeMap: Record<TargetType, string> = {
	shop: "shop",
	department: "department",
	subdepartment: "sub_department",
	family: "family",
	collection: "collection",
	product: "product",
}

const buildTargetPayload = () => {
	const t = target.value
	if (!t) return null

	let id: number | null = null
	if (t === "shop") {
		id = shopId
	} else if (t === "product") {
		id = productFilters.value
	} else if (t === "collection") {
		id = collectionFilters.value
	} else if (isCategoryTarget(t)) {
		id = categoryFilters.value
	}

	if (!id) return null

	return {
		target_type: targetTypeMap[t],
		target_id: id,
	}
}

const submitVoucherOffer = () => {
	const targetPayload = buildTargetPayload()

	const payload = {
		voucher: offerVoucher.value,
		name: offerLabel.value,
		allowance_type: offerType.value,
		offer_amount: offerAmount.value,
		start_at: formatDate(startDate.value),
		end_at: offerEndAt(formatDate(endDate.value), endTime.value),
		can_customer_reuse: reuseCustomer.value,
		show_on_customer_dashboard: showOnCustomerDashboard.value,
		percentage_off: isPercentageOff.value ? discountPercentage.value : null,
		amount_off: isAmountOff.value ? amountOff.value : null,
		gift_product_id: isFreeGift.value ? productId.value : null,
		gift_quantity: isFreeGift.value ? quantity.value : null,
		target_type: targetPayload?.target_type ?? null,
		target_id: targetPayload?.target_id ?? null,
	}

	isLoadingSubmit.value = true

	axios
		.post(
			route("grp.models.store_voucher", {
				shop: props.shop_data.id,
			}),
			payload
		)
		.then((response) => {
			notify({
				title: ctrans("Success"),
				text: ctrans("Successfully submit the data"),
				type: "success",
			})
			closeModal()
			router.visit(
				route("grp.org.shops.show.discounts.campaigns.offer.show", {
					organisation: props.shop_data.organisation,
					shop: props.shop_data.slug,
					offerCampaign: props.shop_data.offercampaign,
					offer: response.data.slug,
				})
			)
			router.reload()
		})
		.catch((error) => {
			const errors = error.response?.data?.errors || {}
			const errMsg =
				Object.values(errors).flat().join(". ") ||
				ctrans("Failed to submit the data, please try again")
			notify({
				title: ctrans("Something went wrong"),
				text: errMsg,
				type: "error",
			})
		})
		.finally(() => {
			isLoadingSubmit.value = false
		})
}

watch(target, () => {
	categoryFilters.value = null
	collectionFilters.value = null
	productFilters.value = null
})

function resetForm() {
	offerType.value = "percentage_off"
	offerLabel.value = ""
	offerVoucher.value = ""
	voucherExists.value = null
	isCheckingVoucher.value = false
	startDate.value = null
	endDate.value = null
	endTime.value = null
	discountPercentage.value = null
	amountOff.value = null
	reuseCustomer.value = false
	showOnCustomerDashboard.value = false
	productId.value = null
	quantity.value = 1
	offerAmount.value = 0
	selectedProduct.value = null
	target.value = "shop"
	categoryFilters.value = null
	collectionFilters.value = null
	productFilters.value = null
}

const hasVoucherWhitespace = computed(() => /\s/.test(offerVoucher.value ?? ""))

const isVoucherInfoInvalid = computed(() => {
	if (hasVoucherWhitespace.value) return true
	if (voucherExists.value !== false) return true
	if (!offerVoucher.value?.trim()) return true
	if (!offerLabel.value?.trim()) return true
	if (!startDate.value) return true
	if (offerAmount.value === null || offerAmount.value === undefined || offerAmount.value < 0)
		return true
	return false
})

const isFormInvalid = computed(() => {
	if (isVoucherInfoInvalid.value) return true

	if (isPercentageOff.value) {
		const pct = discountPercentage.value
		if (pct === null || pct === undefined || pct <= 0 || pct > 100) return true
	}

	if (isAmountOff.value) {
		if (!offerAmount.value || offerAmount.value <= 0) return true
		if (!amountOff.value || amountOff.value <= 0) return true
		if (amountOff.value > maxAmountOff.value) return true
	}

	if(isFreeGift.value) {
		if (!productId.value) return true
		if (!quantity.value) return true
	}
	return buildTargetPayload() === null
})
</script>

<template>
	<div>
		<Button :label="ctrans('Create Voucher')" @click="openModal" icon="fas fa-badge-percent" />

		<Modal :isOpen="isOpenModal" width="w-full max-w-3xl" @close="closeModal">
			<div class="p-1 space-y-6">
				<h2 class="text-2xl font-bold mb-4 text-center">
					{{ ctrans("Create Voucher") }}
				</h2>

				<!-- Section: Voucher code -->
				 <!-- TODO: make the voucher code like a real input in Basket -->
				<div class="space-y-2">
					<label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
						<FontAwesomeIcon
							icon="fas fa-asterisk"
							class="font-light text-xs text-red-400 align-middle" fixed-width />

						{{ ctrans("Voucher code") }}:
					</label>

					<PureInput
						v-model="offerVoucher"
						:maxLength="60"
						:placeholder="ctrans('Enter Voucher code')" />

					<p
						v-if="hasVoucherWhitespace"
						class="text-sm text-red-500 flex items-center gap-x-1">
						<FontAwesomeIcon icon="fas fa-times-circle" class="text-xs" fixed-width />
						{{ ctrans("Voucher code cannot contain spaces") }}
					</p>
					<p
						v-else-if="isCheckingVoucher"
						class="text-sm text-gray-500 flex items-center gap-x-1">
						<LoadingIcon class="text-xs" />
						{{ ctrans("Checking voucher code") }}…
					</p>
					<p
						v-else-if="voucherExists === true"
						class="text-sm text-red-500 flex items-center gap-x-1">
						<FontAwesomeIcon icon="fas fa-times-circle" class="text-xs" fixed-width />
						{{ ctrans("Voucher code already exists") }}
					</p>
					<p
						v-else-if="voucherExists === false"
						class="text-sm text-green-600 flex items-center gap-x-1">
						<FontAwesomeIcon icon="fas fa-check-circle" class="text-xs" fixed-width />
						{{ ctrans("Voucher code is available") }}
					</p>
				</div>
				<!-- offer name -->
				<div class="space-y-2">
					<label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
						<FontAwesomeIcon
							icon="fas fa-asterisk"
							class="font-light text-xs text-red-400 align-middle" fixed-width />

						{{ ctrans("Offer name") }}
						<InformationIcon
							:information="ctrans('This will be shown to customers to describe the voucher, e.g. “10% off for orders above $100”')"
						/>
						:
					</label>

					<PureInput v-model="offerLabel" :placeholder="ctrans('Enter offer name, e.g. “10% off for orders above $100”')" />
				</div>

				<!-- amount -->
				<div class="space-y-2">
					<label class="font-medium mb-2 flex items-center gap-x-1">
						<FontAwesomeIcon
							icon="fas fa-asterisk"
							class="font-light text-xs text-red-400 align-middle" fixed-width />
						{{ ctrans("Minimum purchase amount") }}:
					</label>

					<InputNumber
						v-model="offerAmount"
						inputId="offer_amount"
						class="w-full"
						mode="currency"
						:currency="props.shop_data.currency_code"
						locale="en-US"
						:placeholder="ctrans('Enter minimum amount')" />
				</div>

				<!-- Start date - end date -->
				<div class="grid grid-cols-2 gap-x-6">
					<div>
						<label class="font-medium mb-2 flex items-center gap-x-1">
							{{ ctrans("Start date") }}
							<InformationIcon
								:information="
									ctrans('If start date is empty, will start immediately')
								" />:
						</label>

						<DatePicker
							v-model="startDate"
							:minDate="today"
							showButtonBar
							showIcon
							:placeholder="ctrans('Select start date')" />
					</div>

					<div>
						<label class="font-medium mb-2 flex items-center gap-x-1">
							{{ ctrans("End date") }}
							<InformationIcon
								:information="
									ctrans('If end date is empty, will treat as permanent')
								" />:
						</label>

						<DatePicker
							v-model="endDate"
							showButtonBar
							showIcon
							:minDate="startDate"
							:placeholder="ctrans('Select end date')" />
						<DatePicker v-model="endTime" timeOnly hourFormat="24" :stepMinute="15" showClear class="w-full mt-2" :placeholder="ctrans('End of day')" />
					</div>
				</div>

				<!-- target -->
				<div class="space-y-2">
					<div class="space-y-3 mb-2">
						<h3 class="text-sm text-gray-500">
							{{ ctrans("Choose where this voucher will apply") }}
						</h3>
						<label class="font-semibold">
							<FontAwesomeIcon
								icon="fas fa-asterisk"
								class="font-light text-xs text-red-400 align-middle" fixed-width />
							{{ ctrans("Target") }}
						</label>

						<div class="flex flex-nowrap gap-2">
							<label
								v-for="opt in targetOptions"
								:key="opt.value"
								:for="`target-${opt.value}`"
								class="flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border cursor-pointer transition-colors text-sm whitespace-nowrap"
								:class="
									target === opt.value
										? 'border-green-500 bg-green-50 text-green-700 font-semibold'
										: 'border-gray-200 hover:border-gray-300'
								">
								<RadioButton
									v-model="target"
									:value="opt.value"
									:inputId="`target-${opt.value}`" />
								<span>{{ ctrans(opt.label) }}</span>
							</label>
						</div>
					</div>

					<div v-if="activeCategoryRoute" class="space-y-2 !mt-3">
						<label class="font-medium">
							{{ ctrans("Select Item") }}
						</label>
						<PureMultiselectInfiniteScroll
							:key="target ?? 'none'"
							v-model="categoryFilters"
							:fetchRoute="activeCategoryRoute"
							valueProp="id"
							labelProp="name" />
					</div>

					<div v-if="target === 'collection' && collectionRoute" class="space-y-2">
						<label class="font-medium">
							{{ ctrans("Select Item") }}
						</label>
						<PureMultiselectInfiniteScroll
							v-model="collectionFilters"
							:fetchRoute="collectionRoute"
							valueProp="id"
							labelProp="name" />
					</div>

					<div v-if="target === 'product'" class="space-y-2">
						<label class="font-medium">
							{{ ctrans("Select Item") }}
						</label>

						<PureMultiselectInfiniteScroll
							v-model="productFilters"
							:fetchRoute="productFetchRoute"
							valueProp="id"
							labelProp="name" />
					</div>

					
				</div>

				<!-- voucher type -->
				<div class="space-y-3">
					<label class="font-semibold flex items-center gap-x-1">
						<FontAwesomeIcon
							icon="fas fa-asterisk"
							class="font-light text-xs text-red-400 align-middle" fixed-width />
						{{ ctrans("Voucher type") }}
					</label>

					<div class="flex flex-nowrap gap-2">
						<label
							v-for="opt in offerTypeOptions"
							:key="opt.value"
							:for="`offer-type-${opt.value}`"
							class="flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border cursor-pointer transition-colors text-sm whitespace-nowrap"
							:class="
								offerType === opt.value
									? 'border-green-500 bg-green-50 text-green-700 font-semibold'
									: 'border-gray-200 hover:border-gray-300'
							">
							<RadioButton
								v-model="offerType"
								:value="opt.value"
								:inputId="`offer-type-${opt.value}`" />
							<span>{{ ctrans(opt.label) }}</span>
						</label>
					</div>
					

					<!-- Section: Discount -->
					<div v-if="isPercentageOff">
						<div class="font-medium mb-2 flex items-center gap-x-1">
							<FontAwesomeIcon
								icon="fas fa-asterisk"
								class="font-light text-xs text-red-400 align-middle" fixed-width />
							{{ ctrans("Discount") }}:
						</div>

						<InputNumber
							v-model="discountPercentage"
							inputId="offer_discount"
							:placeholder="ctrans('Enter percentage 0-99')"
							suffix="%"
							:min="0"
							:max="100"
							class="w-full" />
					</div>

					<!-- Section: Amount off -->
					<div v-if="isAmountOff" class="space-y-2">
						<div class="font-medium mb-2 flex items-center gap-x-1">
							<FontAwesomeIcon
								icon="fas fa-asterisk"
								class="font-light text-xs text-red-400 align-middle" fixed-width />
							{{ ctrans("Amount off") }}:
							<InformationIcon
								:information="ctrans('Fixed amount deducted from the order (before tax). Requires a minimum purchase amount.')" />
						</div>

						<InputNumber
							v-model="amountOff"
							inputId="offer_amount_off"
							mode="currency"
							:currency="props.shop_data.currency_code"
							locale="en-US"
							:min="0"
							:max="maxAmountOff || undefined"
							:disabled="!offerAmount || offerAmount <= 0"
							:placeholder="ctrans('Enter amount off')"
							class="w-full"
							inputClass="w-full"
							/>

						<p v-if="!offerAmount || offerAmount <= 0" class="text-xs text-amber-600">
							{{ ctrans("Set a minimum purchase amount first: amount off vouchers require one.") }}
						</p>
						<p v-else class="text-xs text-gray-500">
							{{ ctrans("Maximum 30% of the minimum purchase amount") }}:
							<span class="font-medium text-gray-700">{{ maxAmountOff }} {{ props.shop_data.currency_code }}</span>
						</p>
						<p v-if="amountOff && amountOff > maxAmountOff" class="text-xs text-red-500">
							{{ ctrans("The amount off cannot exceed 30% of the minimum purchase amount") }}
						</p>
					</div>

					<!-- Section: Product Gift -->
					<template v-if="isFreeGift">
						<div class="space-y-2">
							<div class="font-medium mb-2 flex items-center gap-x-1">
								<FontAwesomeIcon icon="fas fa-asterisk"
									class="font-light text-xs text-red-400 align-middle" fixed-width />
								{{ ctrans('Quantity product') }}:
							</div>

							<InputNumber v-model="quantity" inputId="offer_discount"
								:placeholder="ctrans('Enter quantity')" :min="1" class="w-full" />
						</div>
						<div class="space-y-2">
							<label for="amount" class="font-medium mb-2 flex items-center gap-x-1">
								<FontAwesomeIcon icon="fas fa-asterisk" class="font-light text-xs text-red-400 align-middle" fixed-width />

								{{ ctrans('Select product') }}:
							</label>
							<PureMultiselectInfiniteScroll v-model="productId" :fetchRoute="productFetchRoute"
								labelProp="name" :placeholder="ctrans('Select product')" valueProp="id" :required="true" mode="single"
								@selectedObject="(product) => selectedProduct = product">
								<template #singlelabel="{ value }">
									<div class="w-full text-left pl-4 leading-4 truncate mr-2">
										{{ value.code }}
										<span class="text-sm text-gray-400">({{ value.name }})</span>
										<span class="text-sm text-gray-400"> · {{ ctrans('Stock') }}: {{ value.stock ?? 0 }}</span>
									</div>
								</template>

								<template #option="{ option, isSelected }">
									<div class="flex w-full items-center justify-between gap-x-2">
										<div>
											{{ option.code }}
											<span class="text-sm"
												:class="isSelected(option) ? 'text-indigo-200' : 'text-gray-400'">({{ option.name }})</span>
										</div>
										<span class="text-sm whitespace-nowrap"
											:class="isSelected(option) ? 'text-indigo-200' : 'text-gray-400'">
											{{ ctrans('Stock') }}: {{ option.stock ?? 0 }}
										</span>
									</div>
								</template>
							</PureMultiselectInfiniteScroll>
						</div>
						<div class="space-y-2" v-if="selectedProductImage">
							<!-- Product Image -->
							<div class="h-24 rounded-lg border border-gray-200 shadow-sm flex items-center justify-center ">
								<Image :src="selectedProductImage" alt="Product image" object-cover />
							</div>
						</div>
					</template>
				</div>

				<div class="space-y-2">
					<label class="font-medium flex items-center gap-x-1">
						{{ ctrans("Can customers reuse the voucher") }}?
					</label>

					<Toggle v-model="reuseCustomer" />
				</div>

				<div class="space-y-2">
					<label class="font-medium flex items-center gap-x-1">
						{{ ctrans("Show on customer dashboard") }}?
					</label>
					<p class="text-xs text-gray-500">{{ ctrans("Leave off for codes sent only by email, so their use still measures the email.") }}</p>
					<Toggle v-model="showOnCustomerDashboard" />
				</div>
                
				<div class="mt-8 flex justify-end gap-x-4">
					<Button @click="closeModal" type="cancel" />
					<Button
						full
						icon="fad fa-save"
						:label="isLoadingSubmit ? ctrans('Loading') : ctrans('Save')"
						@click="submitVoucherOffer"
						:loading="isLoadingSubmit"
						:disabled="isFormInvalid || isLoadingSubmit" />
				</div>
			</div>
		</Modal>
	</div>
</template>
