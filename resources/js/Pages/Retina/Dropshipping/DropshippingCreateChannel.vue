<script setup lang="ts">
import { Head, router, usePage } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { capitalize } from "@/Composables/capitalize"
import { inject, ref, computed, watch, onMounted, provide } from "vue"

import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route"

import Modal from "@/Components/Utils/Modal.vue"
import Dialog from "primevue/dialog"
import ConfirmDialog from "primevue/confirmdialog"
import Select from "primevue/select"
import { useConfirm } from "primevue/useconfirm"
import PureInputWithAddOn from "@/Components/Pure/PureInputWithAddOn.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import { notify } from "@kyvg/vue3-notification"

import { layoutStructure } from "@/Composables/useLayoutStructure"
import axios from "axios"
import { openTabForRequest } from "@/Composables/openTabForRequest"
import PurePassword from "@/Components/Pure/PurePassword.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle, faGlobe, faExternalLinkAlt, faUnlink, faUsers } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import ProgressBar from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/ProgressBar.vue"
import EbayAccountNameForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/EbayAccountNameForm.vue"
import EbaySiteForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/EbaySiteForm.vue"
import EbayAuthKeyForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/EbayAuthKeyForm.vue"
import EbayListingProfileNameForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/EbayListingProfileNameForm.vue"
import EbayListingProfileConfirmationForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelEbay/EbayListingProfileConfirmationForm.vue"
import WooAccountNameForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelWoo/WooAccountNameForm.vue"
import WooAuthKeyForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelWoo/WooAuthKeyForm.vue"
import WooConnectedFinish from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelWoo/WooConnectedFinish.vue"
import TiktokAuthKeyForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelTiktok/TiktokAuthKeyForm.vue"
import TiktokBusinessAccountsForm
	from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelTiktok/TiktokBusinessAccountsForm.vue"
import TiktokConnectedFinish from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelTiktok/TiktokConnectedFinish.vue"
import AllegroAuthKeyForm from "@/Pages/Retina/Dropshipping/FormCreateSalesChannelAllegro/AllegroAuthKeyForm.vue"
import { ctrans } from "@/Composables/useTrans"
library.add(faInfoCircle)

library.add(faGlobe, faExternalLinkAlt, faUnlink, faUsers)

const props = defineProps<{
	title: string
	channelLanguage: {
		options: { value: number; label: string }[]
		value: number
		route: routeType
	} | null
	pageHead: PageHeadingTypes
	tabs: TSTabs
	shopify_url: string
	unlinkRoute: routeType
	fetchCustomerRoute: routeType
	shop: object
	tiktokAuth: {
		url: string
		isAuthenticated: boolean
		isAuthenticatedExpired: boolean
		tiktokName: string
		deleteAccountRoute: routeType
	}
	allegroAuth: {
        isActive: boolean
		url: string
	}
	wixAuth: {
		isActive: boolean
		url: string
	}
	type_manual: {
		createRoute: routeType
		isAuthenticated: boolean
	}
	type_shopify: {
		createRoute: routeType
		connectRoute?: {
			url: string
		}
		isAuthenticated: boolean
		shopify_url: string
	}
	type_woocommerce: {
		connectRoute: routeType
		isConnected: boolean
	}
	type_ebay: {
		connectRoute: routeType
		is_active: boolean
	}
	type_amazon: {
		connectRoute: routeType
	}
	type_magento: {
		connectRoute: routeType
	}
	total_channels: {
		manual: number
		shopify: number
		woocommerce: number
		tiktok: number
		ebay: number
		amazon: number
		magento: number
		allegro: number
		wix: number
	}
}>()

const layout = inject("layout", layoutStructure)

const confirm = useConfirm()

const confirmCancel = (onAccept: () => void) => {
	confirm.require({
		message: ctrans("Are you sure you want to cancel? Your progress will be lost."),
		header: ctrans("Cancel connection?"),
		icon: "pi pi-exclamation-triangle",
		rejectProps: {
			label: ctrans("No, keep going"),
			severity: "secondary",
			outlined: true,
		},
		acceptProps: {
			label: ctrans("Yes, cancel"),
			severity: "danger",
		},
		accept: onAccept,
	})
}

const isModalOpen = ref<string | boolean>(false)

const channelLanguageId = ref<number | undefined>(props.channelLanguage?.value)
const channelLanguageError = ref(false)
const saveChannelLanguage = async (languageId: number) => {
	channelLanguageError.value = false
	try {
		await axios.post(route(props.channelLanguage!.route.name), { language_id: languageId })
	} catch {
		channelLanguageError.value = true
	}
}
const isPlatformCreateLoading = ref<string | boolean>(false)
const websiteInput = ref<string | null>(null)
const isLoading = ref<string | boolean>(false)
const errorShopify = ref("")
const onCreateStoreShopify = async () => {
	errorShopify.value = ""
	isLoading.value = true
	try {
		await openTabForRequest(async () => {
			const data = await axios["post"](
				route(props.type_shopify.createRoute.name, props.type_shopify.createRoute.parameters),
				{
					name: websiteInput.value,
				}
			)
			isModalOpen.value = false
			websiteInput.value = null
			router.reload({
				only: ["total_channels"],
			})
			return data.data
		})
	} catch (error) {
		errorShopify.value = error.response?.data?.message
		notify({
			title: ctrans("Something went wrong"),
			text: error.response?.data?.message,
			type: "error",
		})
	}
	isLoading.value = false
}

const cancelShopifyModal = () => {
	confirmCancel(() => {
		isModalOpen.value = false
		websiteInput.value = null
		errorShopify.value = ""
	})
}

// Section: Woocommerce
const isModalWooCommerce = ref<boolean>(false)
const isModalTiktok = ref<boolean>(false)
const isModalAllegro = ref<boolean>(false)
const wooCommerceInput = ref({
	name: null as null | string,
	url: null as null | string,
})

// Section: Manual
const isModalManual = ref(false)
const errManual = ref("")
const manualInput = ref({
	name: null as null | string,
})
const onSubmitManual = async () => {
	isLoading.value = true
	try {
		const response = await axios.post(
			route(props.type_manual?.createRoute.name, props.type_manual?.createRoute.parameters),
			manualInput.value
		)
		isModalManual.value = false
		manualInput.value.name = null

		notify({
			title: ctrans("Success!"),
			text: ctrans("Your Manual store has been created."),
			type: "success",
		})
		router.get(
			route("retina.dropshipping.customer_sales_channels.show", {
				customerSalesChannel: response.data.slug,
			})
		)
	} catch (error) {
		errManual.value = error.response?.data?.message
		notify({
			title: ctrans("Something went wrong"),
			text: error.response?.data?.message,
			type: "error",
		})
	}
	isLoading.value = false
}

const cancelManualModal = () => {
	confirmCancel(() => {
		isModalManual.value = false
		manualInput.value.name = null
		errManual.value = ""
	})
}

// Section: amazon
const onSubmitAmazon = async () => {
	const response = await axios.post(
		route(props.type_amazon.connectRoute.name, props.type_amazon.connectRoute.parameters)
	)

	window.location.href = response.data
}

// Section: Woocommerce
const isModalMagento = ref<boolean>(false)
const errMagento = ref("")
const magentoInput = ref({
	username: null as null | string,
	password: null as null | string,
	url: null as null | string,
})

interface Modal {
	title: string
	description: string
	type: "success" | "error" | "info" | "warning"
}

watch(
	() => usePage().props?.flash?.modal,
	(modal: Modal) => {
		if (!modal) return
	}
)

const onSubmitMagento = async () => {
	try {
		isLoading.value = true
		const response = await axios.post(
			route(props.type_magento.connectRoute.name, props.type_magento.connectRoute.parameters),
			magentoInput.value
		)

		isModalMagento.value = false
		magentoInput.value.name = null

		notify({
			title: ctrans("Success!"),
			text: ctrans("Your Magento store has been created."),
			type: "success",
		})

		router.get(
			route("retina.dropshipping.customer_sales_channels.show", {
				customerSalesChannel: response.data.slug,
			})
		)
	} catch (error) {
		errMagento.value = error.response?.data?.message
		notify({
			title: ctrans("Something went wrong"),
			text: error.response?.data?.message,
			type: "error",
		})
	}

	isLoading.value = false
}

const cancelMagentoModal = () => {
	confirmCancel(() => {
		isModalMagento.value = false
		magentoInput.value = { username: null, password: null, url: null }
		errMagento.value = ""
	})
}

// Section: Ebay
const isModalEbay = ref(false)

const closeModalEbayDuplicate = () => {
	router.get(window.location.origin + window.location.pathname)
	isModalEbayDuplicate.value = false
}

const isModalEbayDuplicate = ref(false)
// console.log('window', window.location)
onMounted(() => {
	const query = new URLSearchParams(window.location.search)
	const status = query.get("status")
	const reason = query.get("reason")

	if (status === "error" && reason === "duplicate-ebay") {
		isModalEbayDuplicate.value = true
		// router.get(window.location.origin + window.location.pathname)
	}

	if (route().params?.["continueEbayRegistration"]) {
		openCreateEbayModal(route().params?.["customerSalesChannel"])
	}

	if (route().params?.["shop"]) {
		websiteInput.value = route().params["shop"]
		isModalOpen.value = "shopify"
	}
})

const isModalCreateEbay = ref(false)
const ebayId = ref<int | null>(null)
const tiktokUserId = ref<int | null>(null)
const customerSalesChannelId = ref<int | null>(null)
const ebayName = ref<string | null>(null)


const resetStepArray = (stepArray) => {
	stepArray.forEach((step, index) => {
		step.status = index === 0 ? "current" : "upcoming"
	})
}

const resetStepper = () => {
	currentStep.value = 0
	resetStepArray(stepsEbay.value)
	resetStepArray(stepsWoo.value)
	resetStepArray(stepsTiktok.value)
}

const closeCreateEbayModal = () => {
	resetStepper()
	isModalCreateEbay.value = false
	ebayId.value = null
	ebayName.value = null
}

const closeCreateWooModal = () => {
	resetStepper()
	isModalWooCommerce.value = false
}

const closeCreateTiktokModal = () => {
	resetStepper()
	isModalTiktok.value = false
}

const cancelCreateEbayModal = () => confirmCancel(closeCreateEbayModal)
const cancelCreateWooModal = () => confirmCancel(closeCreateWooModal)
const cancelCreateTiktokModal = () => confirmCancel(closeCreateTiktokModal)

const openCreateWooModal = () => {
	resetStepper()
	isModalWooCommerce.value = true
}

const openCreateTiktokModal = () => {
	resetStepper()
	isModalTiktok.value = true
}

const openCreateEbayModal = async (continueCustomerSalesChannelId?: number | string) => {
	isPlatformCreateLoading.value = true
	try {
		const { data } = await axios.get(
			route("retina.dropshipping.customer_sales_channels.ebay.creating_check", {
				customer_sales_channel_id: continueCustomerSalesChannelId ?? undefined,
			})
		)

		resetStepper()

		if (data) {
			ebayId.value = data.id
			customerSalesChannelId.value = data.customer_sales_channel_id
			ebayName.value = data.name
			switch (data.step) {
				case "name":
					currentStep.value = 1
					steps.value[0].status = "complete"
					steps.value[1].status = "current"
					steps.value[2].status = "upcoming"
					break
				case "marketplace":
					currentStep.value = 1
					steps.value[0].status = "complete"
					steps.value[1].status = "current"
					steps.value[2].status = "upcoming"
					break
				case "auth":
					currentStep.value = 2
					steps.value[0].status = "complete"
					steps.value[1].status = "complete"
					steps.value[2].status = "current"
					break
			}
		}

		isModalCreateEbay.value = true
	} catch (error) {
		notify({
			title: ctrans("Something went wrong"),
			text: error.response?.data?.message,
			type: "error",
		})
	} finally {
		isPlatformCreateLoading.value = false
	}
}

provide("closeCreateEbayModal", closeCreateEbayModal)
provide("closeCreateWooModal", closeCreateWooModal)
provide("closeCreateTiktokModal", closeCreateTiktokModal)
provide("cancelCreateEbayModal", cancelCreateEbayModal)
provide("cancelCreateWooModal", cancelCreateWooModal)
provide("cancelCreateTiktokModal", cancelCreateTiktokModal)
provide("ebayId", ebayId)
provide("tiktokUserId", tiktokUserId)
provide("ebayName", ebayName)
provide("customerSalesChannelId", customerSalesChannelId)

const stepsEbay = ref([
	{ name: "Account Name", status: "current" },
	// { name: "Ebay Site", status: "upcoming" },
	{ name: "Auth Key", status: "upcoming" },
	// { name: "Ebay Listing Profile Name", status: "upcoming" },
	{ name: "Listing Profile Confirmation", status: "upcoming" },
])

const stepsWoo = ref([
	{ name: "Account Name", status: "current" },
	{ name: "Auth Key", status: "upcoming" },
	{ name: "Connected", status: "upcoming" },
])

const stepsTiktok = ref([
	{ name: "Auth Key", status: "current" },
	{ name: "Business Accounts", status: "upcoming" },
	{ name: "Connected", status: "upcoming" },
])

const steps = computed(() => {
	if (isModalWooCommerce.value) {
		return stepsWoo.value
	}

	if (isModalTiktok.value) {
		return stepsTiktok.value
	}

	return stepsEbay.value
})

provide("steps", steps)

const stepComponents = [
	EbayAccountNameForm,
	// EbaySiteForm,
	EbayAuthKeyForm,
	// EbayListingProfileNameForm,
	EbayListingProfileConfirmationForm,
]

const stepWooComponents = [WooAccountNameForm, WooAuthKeyForm, WooConnectedFinish]
const stepTiktokComponents = [TiktokAuthKeyForm, TiktokBusinessAccountsForm, TiktokConnectedFinish]
const stepAllegroComponents = [AllegroAuthKeyForm]

const currentStep = ref(0)

provide("currentStep", currentStep)

const goNext = () => {
	if (currentStep.value < steps.value.length - 1) {
		steps.value[currentStep.value].status = "complete"
		currentStep.value++
		steps.value[currentStep.value].status = "current"
	}
}

provide("goNext", goNext)
</script>

<template>
	<Head :title="capitalize(title)" />
	<ConfirmDialog>
		<template #icon>
			<FontAwesomeIcon icon="fad fa-exclamation-triangle" class="text-xl text-amber-500" fixed-width />
		</template>
	</ConfirmDialog>
	<PageHeading :data="pageHead" />
	<div class="mt-4 px-4 md:px-6">
		<div v-if="channelLanguage" class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1">
			<label for="channel-language" class="text-base">{{ ctrans("Language of product texts") }}:</label>
			<Select
				v-model="channelLanguageId"
				inputId="channel-language"
				:options="channelLanguage.options"
				optionLabel="label"
				optionValue="value"
				class="w-48"
				@update:modelValue="saveChannelLanguage" />
			<span class="text-sm text-gray-500">{{ ctrans("Products you add to the new channel get their name and description in this language. You can change it later in the channel settings.") }}</span>
			<span v-if="channelLanguageError" class="w-full text-sm text-red-600">{{ ctrans("The language could not be saved, please try again.") }}</span>
		</div>
		<div class="text-base py-2 w-fit">{{ ctrans("Select channel you want to create") }}:</div>
		<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-3 xl:grid-cols-4 gap-3 lg:gap-6">
			<!-- Section: Manual -->
			<div
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="https://aiku.io/art/aurora.png"
						alt=""
						class="h-9 sm:h-12" loading="lazy" decoding="async" />
					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							{{ ctrans("Manual") }}/API
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.manual }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<Button @click="() => (isModalManual = true)" :label="ctrans('Create')" full />
				</div>
			</div>

			<!-- Section: Shopify -->
			<div
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="/assets/channel_logo/shopify.svg"
						class="h-9 sm:h-12"
						alt="Shopify"
						v-tooltip="'Shopify'" loading="lazy" decoding="async" />
					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Shopify
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.shopify }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>
				<!-- Button: Connect -->
				<div class="relative w-full">
					<Button
						@click="() => (isModalOpen = 'shopify')"
						label="Connect"
						type="primary"
						full />
				</div>
			</div>

			<!-- Section: Tiktok -->
			<div class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
                <div
                    class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
                    <img
                        src="/assets/channel_logo/tiktok.svg"
                        class="h-9 sm:h-12"
                        alt="Tiktok"
                        v-tooltip="'Tiktok'"
                        loading="lazy" decoding="async"
                    />
                    <div class="flex flex-col">
                        <div class="font-semibold text-base sm:text-xl text-center sm:text-left">Tiktok</div>
                        <div class="text-xs text-gray-500 text-center sm:text-left">{{ total_channels?.tiktok }} {{ ctrans("Channels") }}
                        </div>
                    </div>
                </div>

                <div class="w-full flex justify-end">
                        <Button @click="openCreateTiktokModal"
								:label="ctrans('Connect')"
                            type="primary"
                            full
                        />
                </div>
            </div>

			<!--Section: Woocommerce-->
			<div
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="truncate md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="/assets/channel_logo/woocommerce.svg"
						class="h-9 sm:h-12 min-w-6"
						alt="Woocommerce"
						v-tooltip="'Woocommerce'" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Woocommerce
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.woocommerce }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<Button
						:label="ctrans('Connect')"
						type="primary"
						full
						@click="openCreateWooModal" />
				</div>
			</div>
			<!-- Section: Ebay -->
			<div
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="https://cdn-icons-png.flaticon.com/512/888/888848.png"
						alt=""
						class="h-9 sm:h-12" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Ebay
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.ebay }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<Button
						:loading="isPlatformCreateLoading"
						v-if="type_ebay.is_active"
						:label="ctrans('Connect')"
						xtype="primary"
						type="primary"
						full
						@click="() => openCreateEbayModal()" />

					<Button v-else :label="ctrans('Maintenance')" type="tertiary" disabled full />
				</div>
			</div>

			<!-- Section: Amazon -->
			<div
				v-if="layout?.app?.environment === 'local'"
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="/assets/channel_logo/amazon_simple.svg"
						class="h-9 sm:h-12"
						:class="
							layout?.app?.environment === 'production' ? 'grayscale opacity-40' : ''
						"
						alt="Amazon"
						v-tooltip="'Amazon'" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Amazon
						</div>
						<div
							v-if="
								layout?.app?.environment === 'local' ||
								layout?.app?.environment === 'staging'
							"
							class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.amazon ?? 0 }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<Button
						v-if="
							layout?.app?.environment === 'local' ||
							layout?.app?.environment === 'staging'
						"
						:label="ctrans('Connect')"
						type="primary"
						full
						iconRight="fal fa-external-link-alt"
						@click="onSubmitAmazon" />

					<Button v-else :label="ctrans('Coming soon')" type="tertiary" disabled full />
				</div>
			</div>

			<!-- Section: Magento -->
			<div
				v-if="layout?.app?.environment === 'local'"
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="https://cdn-icons-png.flaticon.com/512/825/825535.png"
						alt=""
						class="h-12 filter" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Magento
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.magento ?? 0 }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<Button
						v-if="layout?.app?.environment === 'local'"
						:label="ctrans('Connect')"
						type="primary"
						full
						@click="() => (isModalMagento = true)" />
					<Button v-else :label="ctrans('Coming soon')" type="tertiary" disabled full />
				</div>
			</div>

			<!-- Section: Allegro -->
			<div
                v-if="allegroAuth.isActive"
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="https://assets.allegrostatic.com/opbox/allegro.pl/homepage/Main%20Page/6lJEwSSohvBIIWNlJUU9sx-w1200-h1200.png"
						alt=""
						class="h-12 filter" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Allegro
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.allegro ?? 0 }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<a :href="props.allegroAuth?.url" :target="'_blank'" class="w-full">
						<Button
							:label="ctrans('Connect')"
							type="primary"
							full
							xclick="() => (isModalAllegro = true)"
						/>
					</a>
				</div>
			</div>

			<!-- Section: Wix -->
			<div
				v-if="wixAuth?.isActive"
				class="xbg-gray-50 border border-gray-200 rounded-md p-4 flex flex-col justify-between">
				<div
					class="md:mb-4 lg:border-b border-gray-300 pb-4 flex flex-col sm:flex-row gap-x-4 items-center text-xl">
					<img
						src="/assets/channel_logo/wix.svg"
						alt=""
						class="h-4 filter" loading="lazy" decoding="async" />

					<div class="flex flex-col">
						<div class="font-semibold text-base sm:text-xl text-center sm:text-left">
							Wix
						</div>
						<div class="text-xs text-gray-500 text-center sm:text-left">
							{{ total_channels?.wix ?? 0 }} {{ ctrans("Channels") }}
						</div>
					</div>
				</div>

				<div class="w-full flex justify-end">
					<a :href="props.wixAuth?.url" :target="'_blank'" class="w-full">
						<Button :label="ctrans('Connect')" type="primary" full />
					</a>
				</div>
			</div>
		</div>
	</div>

	<!-- Modal: Shopify -->
	<Modal :isOpen="!!isModalOpen" :isClosableInBackground="false" @onClose="cancelShopifyModal" width="w-[600px]">
		<div class="h-fit">
			<div class="mb-6">
				<div class="text-center font-semibold text-xl">
					{{ ctrans("Please enter your Shopify unique domain name") }}
				</div>

				<div class="text-center text-xs text-gray-500 w-9/12 mx-auto">
					{{
						ctrans(
							"You will be able to find it in your Shopify settings under domains section."
						)
					}}
				</div>
			</div>

			<PureInputWithAddOn
				v-model="websiteInput"
				@update:model-value="() => (errorShopify = '')"
				:leftAddOn="{
					icon: 'fal fa-globe',
				}"
				:rightAddOn="{
					label: shopify_url,
				}"
				@keydown.enter="() => onCreateStoreShopify()" />

			<div class="mt-1 text-xs text-gray-500">
				{{ ctrans("Not sure which is your Shopify store name?") }}
				<a
					href="/docs/connecting-shopify"
					target="_blank"
					class="underline hover:text-gray-700"
					>{{ ctrans("Click here") }}</a
				>
			</div>

			<Transition name="slide-to-right">
				<div v-if="errorShopify" class="text-red-500 italic text-sm mt-2">
					*{{ errorShopify }}
				</div>
			</Transition>

			<div class="flex gap-x-2 mt-6">
				<Button @click="cancelShopifyModal" type="secondary" :label="ctrans('Cancel')" />
				<Button
					@click="() => onCreateStoreShopify()"
					full
					:label="ctrans('Connect')"
					:loading="!!isLoading" />
			</div>
		</div>
	</Modal>

	<!-- Modal: Manual -->
	<Modal :isOpen="isModalManual" :isClosableInBackground="false" @onClose="cancelManualModal" width="w-full max-w-lg">
		<div class="">
			<div class="mb-4">
				<div class="text-center font-semibold text-xl">
					{{ ctrans("Create platform manual") }}
				</div>

				<div class="text-center text-xs text-gray-500">
					{{ ctrans("Enter the name of manual platform") }}
					<FontAwesomeIcon
						v-tooltip="ctrans('You can change the name later in Edit section')"
						icon="fal fa-info-circle"
						class="text-gray-400 hover:text-gray-600 cursor-pointer"
						fixed-width
						aria-hidden="true" />
				</div>
			</div>

			<div class="flex flex-col gap-y-2" :class="errManual ? 'errorShake' : ''">
				<PureInput
					v-model="manualInput.name"
					@update:modelValue="() => (errManual = '')"
					:placeholder="ctrans('Enter new store name')"
					:maxLength="28"
					@onEnter="() => onSubmitManual()"></PureInput>
			</div>

			<div v-if="errManual" class="text-red-500 italic text-sm mt-2">*{{ errManual }}</div>

			<div class="flex gap-x-2 mt-6">
				<Button @click="cancelManualModal" type="secondary" :label="ctrans('Cancel')" />
				<Button
					@click="() => onSubmitManual()"
					full
					label="Create"
					:loading="!!isLoading" />
			</div>
		</div>
	</Modal>

	<!-- Modal: Woocommerce -->
	<Modal
		:isOpen="isModalWooCommerce"
		:isClosableInBackground="false"
		@onClose="cancelCreateWooModal"
		width="w-full max-w-lg">
		<div class="flex flex-col gap-6">
			<ProgressBar />
			<component :is="stepWooComponents[currentStep]" :props="props" />
		</div>
	</Modal>

	<!-- Modal: Tiktok -->
	<Modal
		:isOpen="isModalTiktok"
		:isClosableInBackground="false"
		@onClose="cancelCreateTiktokModal"
		width="w-full max-w-lg">
		<div class="flex flex-col gap-6">
			<div>
				<div class="text-center font-semibold text-xl">
					{{ ctrans('Connect to Tiktok channel') }}
				</div>
			</div>
			<div class="flex flex-col gap-1 rounded-md bg-amber-50 border border-amber-200 p-3 text-sm text-amber-700">
				<div class="">
					<FontAwesomeIcon icon="fas fa-exclamation-triangle" class="align-baseline mt-0.5 shrink-0" fixed-width aria-hidden="true" />
					<span class="ml-0.5 font-bold text-base">{{ ctrans("Warning!") }}</span>
				</div>
				<ul class="list-disc list-outside space-y-1 pl-6">
					<li>{{ ctrans("TikTok integration is currently in beta testing and may not be fully functional. Please proceed with caution.") }}</li>
					<li>{{ ctrans('Use a "Shipped by Seller" shipping template. Orders that use TikTok Shipping may be cancelled.') }}</li>
					<li>{{ ctrans("See the full guide") }} <a href="/docs/tiktok-shop-warehouse" target="_blank" rel="noopener noreferrer" class="underline font-medium hover:text-amber-900">{{ ctrans("here") }}</a></li>
				</ul>
			</div>
			<ProgressBar />
			<component :is="stepTiktokComponents[currentStep]" :props="props" />
		</div>
	</Modal>

	<!-- Modal: Allegro -->
	<Modal
		:isOpen="isModalAllegro"
		:isClosableInBackground="false"
		@onClose="isModalAllegro = false"
		width="w-full max-w-lg">
		<div class="flex flex-col gap-6">
			<ProgressBar />
			<component :is="stepAllegroComponents[currentStep]" :props="props" />
		</div>
	</Modal>

	<!-- Modal: Ebay -->
	<Modal :isOpen="isModalEbay" @onClose="isModalEbay = false" width="w-full max-w-lg">
		<div class="">
			<div>
				<div
					class="mx-auto flex size-12 items-center justify-center rounded-full bg-amber-100 border border-amber-300 text-xl">
					<FontAwesomeIcon
						icon="fad fa-exclamation-triangle"
						class="text-amber-600"
						fixed-width
						aria-hidden="true" />
				</div>
				<div class="mt-3 text-center sm:mt-5">
					<DialogTitle as="h3" class="text-base font-semibold text-amber-600"
						>Warning</DialogTitle
					>
					<div class="mt-2 text-amber-600">
						<p class="text-sm">
							You already have a shop connected to our platform. To connect a
							different eBay shop, please log out from your current eBay account, use
							a separate browser profile, or switch to another browser.
						</p>
					</div>
				</div>
			</div>
			<div class="mt-5 sm:mt-6">
				<Button @click="() => onSubmitEbay()" :label="ctrans('Connect')" full />
			</div>
		</div>
	</Modal>

	<Dialog
		:visible="isModalCreateEbay"
		:closable="false"
		:closeOnEscape="false"
		:dismissableMask="false"
		modal header="eBay" class="max-w-[90%] w-full">
		<div class="flex flex-col gap-6">
			<ProgressBar />
			<component :is="stepComponents[currentStep]" :props="props" />
		</div>
	</Dialog>

	<!-- Modal: Magento -->
	<Modal :isOpen="isModalMagento" :isClosableInBackground="false" @onClose="cancelMagentoModal" width="w-full max-w-lg">
		<div class="">
			<div class="mb-4">
				<div class="text-center font-semibold text-xl">
					{{ ctrans("Magento store detail") }}
				</div>

				<div class="text-center text-xs text-gray-500">
					{{ ctrans("Enter your Magento store detail") }}
				</div>
			</div>

			<div class="flex flex-col gap-y-2">
				<PureInput
					v-model="magentoInput.username"
					:placeholder="ctrans('Username')"></PureInput>
				<PurePassword
					v-model="magentoInput.password"
					:placeholder="ctrans('Password')"></PurePassword>
				<PureInputWithAddOn
					v-model="magentoInput.url"
					:leftAddOn="{
						icon: 'fal fa-globe',
					}"
					:placeholder="'e.g https://storeurlexample.com'"
					@keydown.enter="() => onSubmitMagento()" />
			</div>

			<div class="flex gap-x-2 mt-6">
				<Button @click="cancelMagentoModal" type="secondary" :label="ctrans('Cancel')" />
				<Button
					@click="() => onSubmitMagento()"
					full
					label="Create"
					:loading="!!isLoading" />
			</div>
		</div>
	</Modal>

	<Modal
		:isOpen="isModalEbayDuplicate"
		@onClose="
			() => {
				isModalEbayDuplicate = false
			}
		"
		width="w-full max-w-lg">
		<div>
			<div class="mb-4">
				<div class="text-center font-semibold text-xl">
					{{ ctrans("eBay Account Already Connected") }}
				</div>
				<div class="text-center text-xs text-gray-500 mt-2">
					{{ ctrans("To resolve this, try one of the following:") }}
					<ul class="list-disc list-inside mt-2 text-left text-gray-500">
						<li>{{ ctrans("Log out from your current eBay account.") }}</li>
						<li>{{ ctrans("Switch to another browser.") }}</li>
						<li>{{ ctrans("Use a separate browser profile.") }}</li>
					</ul>
				</div>
			</div>

			<div class="text-center">
				<Button @click="closeModalEbayDuplicate" label="OK" class="mt-4 px-6" />
			</div>
		</div>
	</Modal>
</template>
