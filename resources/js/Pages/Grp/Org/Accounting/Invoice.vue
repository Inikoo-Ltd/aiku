<!--
  - Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
  - Created: Wed, 22 Feb 2023 10:36:47 Central European Standard Time, Malaga, Spain
  - Copyright (c) 2023, Inikoo LTD
  -->

<script setup lang="ts">
import PageHeading from "@/Components/Headings/PageHeading.vue";
import {Head, Link, router} from "@inertiajs/vue3";
import axios from "axios";
import {computed, ref, watch} from "vue";
import type {Component} from "vue";
import {useTabChange} from "@/Composables/tab-change";
import TablePayments from "@/Components/Tables/Grp/Org/Accounting/TablePayments.vue";
import Button from "@/Components/Elements/Buttons/Button.vue";
import Tabs from "@/Components/Navigation/Tabs.vue";
import {capitalize} from "@/Composables/capitalize";
import { ctrans } from '@/Composables/useTrans'
import { taxNumberCheckResult, taxNumberCheckDisplay } from "@/Composables/useTaxNumberValidation"
import { useCountriesAddressData } from '@/Composables/useCountriesAddressData'
import BoxStatPallet from "@/Components/Pallet/BoxStatPallet.vue";
import {routeType} from "@/types/route";
import OrderSummary from "@/Components/Summary/OrderSummary.vue";
import MarginSummary from "@/Components/Margin/MarginSummary.vue";
import {FieldOrderSummary} from "@/types/Pallet";
import {FontAwesomeIcon} from "@fortawesome/vue-fontawesome";
import {library} from "@fortawesome/fontawesome-svg-core";
import {
    faIdCardAlt,
    faMapMarkedAlt,
    faPhone,
    faChartLine,
    faCreditCard,
    faCube,
    faFolder,
    faPercent,
    faCalendarAlt,
    faDollarSign,
    faMapMarkerAlt,
    faPencil,
    faDraftingCompass,
    faEnvelope,
    faArrowCircleLeft,
    faTrashAlt, faExpandArrows, faTruck, faAddressCard, faReceipt, faShapes, faExclamationTriangle,
    faIdCard, faTimes, faPaperPlane
} from "@fal";
import { faClock, faFileInvoice, faFileAlt, faFilePdf, faHockeyPuck, faOmega, faExclamationCircle, faCheckCircle } from "@fas";
import { faCheck, faIdCard as farIdCard} from "@far";
import {faSpinnerThird} from "@fad";
import {useFormatTime} from "@/Composables/useFormatTime";
import {PageHeadingTypes} from "@/types/PageHeading";
import TableInvoiceTransactions from "@/Components/Tables/Grp/Org/Accounting/TableInvoiceTransactions.vue";

import Modal from "@/Components/Utils/Modal.vue";
import {InvoiceResource} from "@/types/invoice";
import EmptyState from "@/Components/Utils/EmptyState.vue";
import TableDispatchedEmails from "@/Components/Tables/TableDispatchedEmails.vue";
import TableRefunds from "@/Components/Tables/Grp/Org/Accounting/TableRefunds.vue";
import InvoicePay from "@/Components/Segmented/InvoiceRefund/InvoicePay.vue";
import ModalAfterConfirmationDelete from "@/Components/Utils/ModalAfterConfirmationDelete.vue";
import ModalSupervisorList from "@/Components/Utils/ModalSupervisorList.vue";
import Icon from "@/Components/Icon.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue";
import TableAttachments from "@/Components/Tables/Grp/Helpers/TableAttachments.vue";
import UploadAttachment from "@/Components/Upload/UploadAttachment.vue";
import ListColumnToDownload from "../../Invoices/ListColumnToDownload.vue"
import { Icon as IconType } from "@/types/Utils/Icon"
import PureAddress from "@/Components/Pure/PureAddress.vue";
import { Address, AddressOptions } from "@/types/PureComponent/Address";
import { cloneDeep, pick } from "lodash-es"
import InputText from "@/Components/Pure/InputText.vue"
import EInvoiceStatus, { type EInvoiceSummary } from "@/Components/Accounting/EInvoiceStatus.vue"

library.add(farIdCard,faShapes,faAddressCard,faExpandArrows, faHockeyPuck, faCheck, faEnvelope, faIdCardAlt, faMapMarkedAlt, faPhone, faFolder, faCube, faChartLine, faCreditCard, faClock, faFileInvoice, faPercent, faCalendarAlt, faDollarSign, faFilePdf, faMapMarkerAlt, faPencil, faFileAlt, faDraftingCompass, faArrowCircleLeft, faTrashAlt, faOmega, faReceipt, faExclamationCircle, faCheckCircle, faSpinnerThird, faExclamationTriangle, faPaperPlane);

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    tabs: {
        current: string
        navigation: {}
    }

    box_stats: {
        customer: {
            name: string
            contact_name: string
            route: routeType
            location: string[]
            phone: string
            reference: string
            slug: string
            fiscal_name: string
        }
        delivery_notes: any
        information: {
            recurring_bill: {
                reference: string
                route: routeType
            }
            routes: {
                fetch_payment_accounts: routeType
                submit_payment: routeType
            }
            paid_amount: number | null
            pay_amount: number | null
        }
    }
    order_summary: FieldOrderSummary[][]
    margin_summary?: {}
    recurring_bill_route?: routeType
    invoice: InvoiceResource
    invoice_transactions?: {}
    grouped_fulfilment_invoice_transactions?: {}
    itemized_fulfilment_invoice_transactions?: {}
    payments?: {}
    email?: {}
    details?: {}
    history?: {}
    refunds?: {}
    attachments?: {}
    attachmentRoutes?: {
        attachRoute: routeType
        detachRoute: routeType
    }

    outbox: {
        state: string
        workshop_route: routeType
    }
    list_refunds: {}[] | {}
    invoice_pay: {
        routes: {
            fetch_payment_accounts: routeType
            submit_payment: routeType
            payments: routeType
        }
        currency_code: string
        total_invoice: number
        total_paid_account: number
        total_refunds: number
        total_balance: number
        total_paid_in: number
        total_need_to_refund_in_payment_method: number
        total_paid_out: {
            data: {}[]
        }
        total_need_to_pay: number
    }
    routes: {
        delivery_note: routeType
        updateInvoiceDateRoute: routeType
        updateInvoiceAddressRoute: routeType
        updateInvoiceTaxNumberRoute?: routeType
    }
    can: {
        editInvoiceDate: boolean
        editInvoiceAddress: boolean
        editTaxNumber?: boolean
    }
    billing_address_form: {
        options: AddressOptions
    }
    invoiceExportOptions: {
        type: string
        name: string
        label: string
        parameters: any
        tooltip: string
        icon: IconType
    }[]
    download_pdf_column: {
        label: string
        value: string
        is_checked: boolean
    }[]
    download_pdf_export_details?: {
        incoterms: string | null
        net_weight: number | null
    }
    is_external?: boolean
    e_invoice?: EInvoiceSummary | null
}>();

const currentTab = ref<string>(props.tabs.current);
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab);

const isModalUploadOpen = ref(false);

const component = computed(() => {
    const components: Component = {
        invoice_transactions: TableInvoiceTransactions,
        grouped_fulfilment_invoice_transactions: TableInvoiceTransactions,
        itemized_fulfilment_invoice_transactions: TableInvoiceTransactions,
        payments: TablePayments,
        history: TableHistories,
        email: TableDispatchedEmails,
        refunds: TableRefunds,
        attachments: TableAttachments
    };

    return components[currentTab.value];
});

const generateRouteDeliveryNote = (slug: string) => {
    if (!slug) return ''

    return route(props.routes.delivery_note.deliveryNoteRoute.name, {
        ...props.routes.delivery_note.deliveryNoteRoute.parameters,
        deliveryNote: slug
    })
}

const onPayInOnClick = () => {
    handleTabUpdate("payments");
};


// Section: Send Invoice
const isVisitWorkshopOutbox = ref(false);
const isModalSendInvoice = ref(false);

// Tax number validation helper functions
const getStatusIcon = (status: string, valid: boolean) => taxNumberCheckDisplay[taxNumberCheckResult(status, valid)].icon

const getStatusColor = (status: string, valid: boolean) => taxNumberCheckDisplay[taxNumberCheckResult(status, valid)].colorClass

const taxNumberStatusText = computed(() => ctrans(taxNumberCheckDisplay[taxNumberCheckResult(props.invoice.tax_number_status, props.invoice.tax_number_valid)].label))

const generateShowOrderRoute = () => {
    if(props.invoice_pay.order_slug)
    return route("grp.org.shops.show.ordering.orders.show", {
        organisation: route().params?.organisation,
        shop: props.invoice_pay.shop_slug,
        order: props.invoice_pay.order_slug
    });
};

// Section: Download invoice
const isOpenModalProforma = ref(false)
const pdfExportDetails = ref({
    incoterms: props.download_pdf_export_details?.incoterms ?? null,
    net_weight: props.download_pdf_export_details?.net_weight != null ? Number(props.download_pdf_export_details.net_weight) : null,
})
const selectedRouteToDownloadInvoice = ref('')

// Section: Edit invoice date
const isModalEditDate = ref(false)
const isModalConfirmEditDate = ref(false)
const editingDate = ref('')
const isSubmittingDate = ref(false)
const dateError = ref('')

const openEditDateModal = () => {
    editingDate.value = props.invoice.date ? props.invoice.date.substring(0, 10) : ''
    dateError.value = ''
    isModalEditDate.value = true
}

const confirmEditDate = () => {
    if (!editingDate.value) return
    isModalConfirmEditDate.value = true
}

const submitEditDate = async () => {
    isSubmittingDate.value = true
    dateError.value = ''
    try {
        await axios.patch(
            route(props.routes.updateInvoiceDateRoute.name, props.routes.updateInvoiceDateRoute.parameters),
            { date: editingDate.value }
        )
        isModalEditDate.value = false
        isModalConfirmEditDate.value = false
        router.reload({ only: ['invoice'] })
    } catch (error: any) {
        isModalConfirmEditDate.value = false
        dateError.value = error?.response?.data?.message ?? ctrans('The invoice date could not be saved')
    } finally {
        isSubmittingDate.value = false
    }
}

// Section: Edit tax number (invoice and customer)
const isModalEditTaxNumber = ref(false)
const editingTaxNumber = ref('')
const taxNumberError = ref('')
const isSubmittingTaxNumber = ref(false)

const openEditTaxNumberModal = () => {
    editingTaxNumber.value = props.invoice.tax_number ?? ''
    taxNumberError.value = ''
    isModalEditTaxNumber.value = true
}

const submitEditTaxNumber = () => {
    if (!props.routes.updateInvoiceTaxNumberRoute) return

    router.patch(
        route(props.routes.updateInvoiceTaxNumberRoute.name, props.routes.updateInvoiceTaxNumberRoute.parameters),
        { formatted_tax_number: editingTaxNumber.value.trim() || null, update_customer: true },
        {
            preserveScroll: true,
            onStart: () => {
                isSubmittingTaxNumber.value = true
                taxNumberError.value = ''
            },
            onSuccess: () => {
                isModalEditTaxNumber.value = false
            },
            onError: (errors) => {
                taxNumberError.value = errors.formatted_tax_number ?? Object.values(errors)[0] ?? ctrans('The tax number could not be saved')
            },
            onFinish: () => {
                isSubmittingTaxNumber.value = false
            }
        }
    )
}

// Section: Edit invoice address
const isModalEditAddress = ref(false)
const isSubmittingAddress = ref(false)
const addressError = ref('')
const getEmptyAddress = (): Address => ({
    country_id: null,
    label: null,
    checksum: '',
    created_at: null,
    updated_at: ''
})

const editingAddress = ref<Address>(getEmptyAddress())
const fetchedCountriesAddressData = props.billing_address_form?.options?.countriesAddressData ? null : useCountriesAddressData()

const openEditAddressModal = () => {
    editingAddress.value = cloneDeep(props.invoice.address || getEmptyAddress())
    isModalEditAddress.value = true
}

watch(() => editingAddress.value.country_id, (countryId) => {
    if (!countryId) return
    const countryData = (props.billing_address_form?.options?.countriesAddressData ?? fetchedCountriesAddressData?.value)?.[countryId]
    if (countryData?.code) {
        editingAddress.value.country_code = countryData.code
    }
})

const submitEditAddress = async () => {
    const payload = pick(editingAddress.value, ['address_line_1', 'address_line_2', 'sorting_code', 'postal_code', 'dependent_locality', 'locality', 'administrative_area', 'country_code', 'country_id'])

    router.patch(
        route(props.routes.updateInvoiceAddressRoute.name, props.routes.updateInvoiceAddressRoute.parameters),
        { invoice_billing_address: payload },
        {
            onStart: () => {
                isSubmittingAddress.value = true
                addressError.value = ''
            },
            onSuccess: () => {
                isModalEditAddress.value = false
            },
            onError: (errors) => {
                addressError.value = Object.values(errors)[0] ?? ctrans('Please review the address fields and try again.')
            },
            onFinish: () => {
                isSubmittingAddress.value = false
            }
        }
    )
}
</script>


<template>
    <Head :title="capitalize(title)"/>

    <PageHeading :data="pageHead">

        <template #other>
            <Button v-if="currentTab === 'attachments' && attachmentRoutes?.attachRoute"
                @click="() => isModalUploadOpen = true" :label="ctrans('Attach')" icon="upload" />
        </template>

        <!-- Export Buttons -->
        <template #otherBefore>
            <div v-if="props.invoiceExportOptions?.length"
                 class="flex flex-wrap border border-gray-300 rounded-md overflow-hidden h-fit">
                <div v-for="exportOption in props.invoiceExportOptions" class="w-auto mt-0 sm:flex-none text-base flex items-center">
                    <template v-if="exportOption.key === 'pdf_filter'">
                        <div
                            @click="() => (isOpenModalProforma = true, selectedRouteToDownloadInvoice = exportOption.name ? exportOption : null)"
                            v-tooltip="exportOption.tooltip"
                            class="cursor-pointer h-full flex items-center px-2 hover:bg-gray-100"
                        >
                            <FontAwesomeIcon :icon="exportOption.icon" fixed-width aria-hidden="true" />
                        </div>
                    </template>
                    <template v-else>
                        <a
                            :href="exportOption.name ? route(exportOption.name, exportOption.parameters) : '#'"
                            target="_blank"
                            v-tooltip="exportOption.tooltip"
                        >
                            <Button
                                :label="exportOption.label"
                                :icon="exportOption.icon"
                                type="tertiary"
                                class="rounded-none border-transparent"
                            />
                        </a>
                    </template>
                </div>

                <Modal :isOpen="isOpenModalProforma" @onClose="isOpenModalProforma = false" width="w-full max-w-lg">
                    <ListColumnToDownload
                        :routeDownload="selectedRouteToDownloadInvoice"
                        :listColumn="download_pdf_column"
                         v-model:exportDetails="pdfExportDetails"
                    />
                </Modal>
            </div>
        </template>

        <!-- Button: delete Refund -->
        <template v-if="outbox.state === 'in_process'" #button-send-invoice="{ action }">
            <Button
                @click="() => isModalSendInvoice = true"
                :style="action.style"
                :label="action.label"
                :icon="action.icon"
                :loading="isVisitWorkshopOutbox"
                :iconRight="action.iconRight"
                :key="`ActionButton${action.label}${action.style}`"
                :tooltip="action.tooltip"
            />
        </template>

        <template #button-delete-booked-in="{ action }">
            <div>
                <template v-if="action.supervisor">
                    <ModalAfterConfirmationDelete
                        :routeDelete="action.route"
                        :invoice="invoice"
                        isFullLoading
                        isWithMessage
                    >
                        <template #default="{ isOpenModal, changeModel }">

                            <Button
                                @click="() => changeModel()"
                                :style="action.style"
                                :label="action.label"
                                :icon="action.icon"
                                :iconRight="action.iconRight"
                                :key="`ActionButton${action.label}${action.style}`"
                                :tooltip="action.tooltip"
                            />

                        </template>
                    </ModalAfterConfirmationDelete>
                </template>
                <template v-else>
                    <ModalSupervisorList
                        :routeDelete="action.route"
                        :routeSupervisor="action.supervisors_route"
                        isFullLoading
                        isWithMessage
                    >
                        <template #default="{ isOpenModal, changeModel }">

                            <Button
                                @click="() => changeModel()"
                                :style="action.style"
                                :label="action.label"
                                :icon="action.icon"
                                :iconRight="action.iconRight"
                                :key="`ActionButton${action.label}${action.style}`"
                                :tooltip="action.tooltip"
                            />

                        </template>
                    </ModalSupervisorList>
                </template>
            </div>
        </template>

        <template #wrapped-delete-booked-in="{ action }">
            <ModalConfirmationDelete
                :routeDelete="action.route"
                isFullLoading
                isWithMessage
                keyMessage="deleted_note"
            >
                <template #default="{ isOpenModal, changeModel }">
                    <Button
                        icon="fal fa-trash-alt"
                        @click="changeModel"
                        :style="'edit'"
                        :label="ctrans('Delete')"
                        :injectStyle="{
                            color: '#ef4444 !important'
                        }"
                    />
                </template>
            </ModalConfirmationDelete>
        </template>
    </PageHeading>

    <div class="grid grid-cols-1 sm:grid-cols-4 divide-x divide-gray-300 border-b border-gray-200">
        <!-- Box: Customer -->
        <BoxStatPallet class=" py-2 px-3" icon="fal fa-user">

            <!-- Field: Registration Number -->
            <dl>
                <Link as="a" v-if="box_stats?.customer.reference"
                      :href="route(box_stats?.customer.route.name, box_stats?.customer.route.parameters)"
                      class="pl-1 flex items-center w-fit flex-none gap-x-2 cursor-pointer primaryLink">
                    <dt v-tooltip="ctrans('Company name')" class="flex-none">
                        <span class="sr-only">{{ ctrans("Registration number") }}</span>
                        <FontAwesomeIcon icon="fal fa-id-card-alt" size="xs" class="text-gray-400" fixed-width
                                         aria-hidden="true"/>
                    </dt>
                    <dd class="text-base text-gray-500">#{{ box_stats?.customer.reference }}</dd>
                </Link>
            </dl>

            <!-- Field: Fiscal Name -->
            <dl v-if="box_stats?.customer.fiscal_name" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="ctrans('Fiscal name')" class="flex-none">
                    <span class="sr-only">{{ctrans('Fiscal name')}}</span>
                    <FontAwesomeIcon icon="far fa-id-card" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500">{{ box_stats?.customer.fiscal_name }}</dd>
            </dl>

            <!-- Field: Customer name -->
            <dl v-if="box_stats?.customer.name" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt  v-tooltip="ctrans('Customer name')"  class="flex-none">
                    <span class="sr-only">{{ctrans('Customer name')}}</span>
                    <FontAwesomeIcon icon="fal fa-user" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500">{{ box_stats?.customer.name }}</dd>
            </dl>

            <!-- Field: Contact name -->
            <dl v-if="box_stats?.customer.contact_name" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="ctrans('Customer contact name')" class="flex-none">
                    <span class="sr-only">{{ctrans('Customer contact name')}}</span>
                    <FontAwesomeIcon icon="fal fa-address-card" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500">{{ box_stats?.customer.contact_name }}</dd>
            </dl>

            <!-- Field: Phone -->
            <dl v-if="box_stats?.customer.phone" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="ctrans('Phone')" class="flex-none">
                    <span class="sr-only">{{ ctrans("Phone") }}</span>
                    <FontAwesomeIcon icon="fal fa-phone" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500">{{ box_stats?.customer.phone }}</dd>
            </dl>

            <!-- Field: Tax Number -->
            <dl v-if="invoice.tax_number || props.can?.editTaxNumber" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="ctrans('Tax Number')" class="flex-none">
                    <span class="sr-only">{{ ctrans("Tax Number") }}</span>
                    <FontAwesomeIcon icon="fal fa-receipt" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500 flex items-center gap-x-2">
                    <template v-if="invoice.tax_number">
                        <span>{{ invoice.tax_number }}</span>
                        <FontAwesomeIcon
                            :icon="getStatusIcon(invoice.tax_number_status, invoice.tax_number_valid)"
                            :class="getStatusColor(invoice.tax_number_status, invoice.tax_number_valid)"
                            size="xs"
                            v-tooltip="taxNumberStatusText" fixed-width
                        />
                    </template>
                    <span v-else class="text-gray-400 italic">{{ ctrans('No tax number') }}</span>
                    <FontAwesomeIcon
                        v-if="props.can?.editTaxNumber"
                        icon="fal fa-pencil"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer text-sm"
                        v-tooltip="ctrans('Change the tax number on this invoice and on the customer')"
                        @click="openEditTaxNumberModal"
                        fixed-width aria-hidden="true"
                    />
                </dd>
            </dl>

            <EInvoiceStatus v-if="e_invoice" :e-invoice="e_invoice" />

            <!-- Field: IDN (Identity Document Number) -->
            <dl v-if="invoice.identity_document_number" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="invoice.identity_document_number?.label" class="flex-none">
                    <span class="sr-only">{{ invoice.identity_document_number?.label }}</span>
                    <FontAwesomeIcon :icon="faIdCard" size="xs" class="text-gray-400" fixed-width aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500 flex items-center gap-x-2">
                    <span>{{ invoice.identity_document_number?.number }}</span> 
                    <span class="text-xs"> ({{ invoice.identity_document_number?.label }}) </span>
                </dd>
            </dl>

            <!-- Field: IDN Alt (Identity Document Number Alt) -->
            <dl v-if="invoice.identity_document_number_alt" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <dt v-tooltip="invoice.identity_document_number_alt?.label" class="flex-none">
                    <span class="sr-only">{{ invoice.identity_document_number_alt?.label }}</span>
                    <FontAwesomeIcon :icon="faIdCard" size="xs" class="text-gray-400" fixed-width aria-hidden="true"/>
                </dt>
                <dd class="text-base text-gray-500 flex items-center gap-x-2">
                    <span>{{ invoice.identity_document_number_alt?.number }}</span>
                    <span class="text-xs"> ({{ invoice.identity_document_number_alt?.label }}) </span>
                </dd>
            </dl>

            <!-- Field: Address -->
            <dl class="pl-1 flex items-start w-full gap-x-2">
                <dt v-tooltip="ctrans('Invoice address')" class="flex-none">
                    <FontAwesomeIcon icon="fal fa-map-marker-alt" size="xs" class="text-gray-400" fixed-width
                                     aria-hidden="true"/>
                </dt>

                <dd class="text-base text-gray-500 w-full">
                    <div v-if="invoice.address" class="relative bg-gray-50 border border-gray-300 rounded px-2 py-1">
                        <FontAwesomeIcon
                            v-if="props.can?.editInvoiceAddress"
                            icon="fal fa-pencil"
                            class="absolute bottom-2 right-2 text-gray-400 hover:text-gray-600 cursor-pointer text-sm"
                            v-tooltip="ctrans('Edit invoice address')"
                            @click="openEditAddressModal"
                            fixed-width aria-hidden="true"
                        />
                        <div v-html="invoice.address.formatted_address"/>
                    </div>

                    <div v-else class="text-gray-400 italic flex items-center gap-x-2">
                        <span>{{ ctrans("No address") }}</span>
                        <FontAwesomeIcon
                            v-if="props.can?.editInvoiceAddress"
                            icon="fal fa-pencil"
                            class="text-gray-400 hover:text-gray-600 cursor-pointer text-sm"
                            v-tooltip="ctrans('Edit invoice address')"
                            @click="openEditAddressModal"
                            fixed-width aria-hidden="true"
                        />
                    </div>
                </dd>
            </dl>
        </BoxStatPallet>

        <!-- Section: Detail (2nd box) -->
        <BoxStatPallet class="col-span-2 py-2 px-3">
            <div class="mt-1">
                <dl v-if="box_stats.information.recurring_bill" v-tooltip="ctrans('Recurring bill')"
                    class="w-fit flex items-center flex-none gap-x-2">
                    <dt class="flex-none">
                        <FontAwesomeIcon icon="fal fa-receipt" fixed-width aria-hidden="true" class="text-gray-500"/>
                    </dt>
                    <component :is="box_stats.information.recurring_bill?.route?.name ? Link : 'div'"
                               as="dd"
                               :href="box_stats.information.recurring_bill?.route?.name ? route(box_stats.information.recurring_bill?.route?.name, box_stats.information.recurring_bill.route.parameters) : ''"
                               class="text-base text-gray-500"
                               :class="box_stats.information.recurring_bill?.route?.name ? 'cursor-pointer primaryLink' : ''">
                        {{ box_stats.information.recurring_bill?.reference || "-" }}
                    </component>
                </dl>

                <!-- Section: Invoice date -->
                <dl class="flex items-center flex-none gap-x-2 w-fit">
                    <dt v-tooltip="ctrans('Invoice date')" class="flex-none">
                        <FontAwesomeIcon icon="fal fa-calendar-alt" fixed-width aria-hidden="true" class="text-gray-500"/>
                    </dt>
                    <dd class="text-base text-gray-500">
                        {{ useFormatTime(props.invoice.date) }}
                    </dd>
                    <dd v-if="props.can?.editInvoiceDate">
                        <FontAwesomeIcon
                            icon="fal fa-pencil"
                            class="text-gray-400 hover:text-gray-600 cursor-pointer text-sm"
                            v-tooltip="ctrans('Edit invoice date')"
                            @click="openEditDateModal"
                            fixed-width aria-hidden="true"
                        />
                    </dd>
                </dl>

                <!-- Section: Category -->
                <dl v-if="props.invoice?.category?.name"
                    class="flex items-center flex-none gap-x-2 w-fit">
                    <dt v-tooltip="ctrans('Category')" class="flex-none">
                        <FontAwesomeIcon icon="fal fa-shapes" fixed-width aria-hidden="true" class="text-gray-500"/>
                    </dt>
                    <dd class="text-base text-gray-500">
                        {{props.invoice.category?.name}}
                    </dd>
                </dl>

                <!-- Section: Order -->
                <dl
                    v-if="props.invoice_pay.order_slug"
                    class="flex items-center flex-none gap-x-2 w-fit">
                    <dt v-tooltip="ctrans('Order')" class="flex-none">
                        <FontAwesomeIcon icon="fal fa-shopping-cart" fixed-width aria-hidden="true" class="text-gray-500"/>
                    </dt>
                    <dd class="text-base text-gray-500 -ml-1">
                        <Link :href="generateShowOrderRoute()" class="secondaryLink">
                            {{ invoice_pay.order_reference }}
                        </Link>
                    </dd>
                </dl>

                <div class="relative flex items-start w-full flex-none gap-x-2 mt-2">
                    <InvoicePay
                        :invoice
                        :invoice_pay
                        :list_refunds
                        :is_external="is_external"
                        @onPayInOnClick="onPayInOnClick"
                        :routes="{
                            submit_route: invoice_pay.routes.submit_payment,
                            fetch_payment_accounts_route: invoice_pay.routes.fetch_payment_accounts,
                            payments : invoice_pay.routes.payments
                        }"
                    />
                </div>

                <div v-if="box_stats?.delivery_notes?.length"
                     class="mt-4 border rounded-lg p-4 pt-3 bg-white shadow-sm">
                    <!-- Section Title -->
                    <div class="flex items-center gap-2 border-b border-gray-200 pb-2 mb-3">
                        <FontAwesomeIcon :icon="faTruck" class="text-blue-500" fixed-width/>
                        <div class="text-sm font-semibold text-gray-800">
                            {{ ctrans('Delivery Notes') }}
                        </div>
                    </div>

                    <!-- Delivery Note Items -->
                    <div v-for="(note, index) in box_stats?.delivery_notes" :key="index"
                         class="mb-3 pb-3 border-b border-dashed last:border-0 last:mb-0 last:pb-0">

                        <div class="flex items-center gap-2 text-sm text-gray-700 mb-1">
                            <span class="font-medium">{{ ctrans("Reference") }}:</span>
                            <Link :href="generateRouteDeliveryNote(note?.slug)" class="secondaryLink">
                                #{{ note?.reference }}
                            </Link>
                            <span class="ml-auto text-xs px-2 py-0.5 bg-gray-100 text-gray-600 rounded">
                                <Icon :data="note?.state"/>
                            </span>
                        </div>

                        <!-- Shipments -->
                        <div v-if="note?.shipments?.length > 0" class="mt-1 text-xs text-gray-600">
                            <p class="text-gray-700 font-medium mb-1">{{ ctrans('Shipments') }}:</p>
                            <ul class="list-disc pl-4 space-y-1">
                                <li v-for="(shipment, i) in note.shipments" :key="i">
                                    <template v-if="shipment?.formatted_tracking_urls?.length">
                                        {{ shipment.name }}
                                        <div v-for="trackingData in shipment.formatted_tracking_urls">

                                            <a :href="trackingData.url" target="_blank" rel="noopener noreferrer"
                                               class="secondaryLink"
                                               v-tooltip="ctrans('Click to track shipment')">
                                                {{ trackingData.tracking }}
                                            </a>
                                        </div>
                                    </template>

                                    <span v-else-if="shipment.name" class="">
                                            {{ shipment.name }}
                                        </span>
                                    <span v-else-if="shipment.name" class="text-gray-400 italic">
                                            {{ ctrans("No shipment information") }}
                                        </span>
                                </li>
                            </ul>
                        </div>

                        <div v-else class="mt-1 text-xs italic text-gray-400">
                            {{ ctrans('No shipments') }}
                        </div>
                    </div>
                </div>
            </div>
        </BoxStatPallet>

        <!-- Section: Order Summary -->
        <BoxStatPallet class="py-2 px-3">
            <OrderSummary :order_summary :currency_code="invoice.currency_code"/>
            <MarginSummary v-if="margin_summary" :summary="margin_summary" class="mt-2" />
        </BoxStatPallet>

    </div>

    <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate"/>
    <component :is="component" :data="props[currentTab]" :tab="currentTab"
        :detachRoute="attachmentRoutes?.detachRoute"/>

    <!-- Modal: Edit invoice date -->
    <Modal :isOpen="isModalEditDate" @onClose="isModalEditDate = false" width="w-full max-w-sm">
        <div class="p-4 flex flex-col gap-4">
            <h2 class="text-base font-semibold text-gray-700">{{ ctrans('Edit invoice date') }}</h2>
            <input
                v-model="editingDate"
                type="date"
                class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-1 focus:ring-gray-400"
            />
            <p v-if="dateError" class="text-xs text-red-600">{{ dateError }}</p>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="isModalEditDate = false" />
                <Button type="primary" :label="ctrans('Save')" :disabled="!editingDate" @click="confirmEditDate" />
            </div>
        </div>
    </Modal>

    <!-- Modal: Confirm edit invoice date -->
    <Modal :isOpen="isModalConfirmEditDate" @onClose="isModalConfirmEditDate = false" width="w-full max-w-sm">
        <div class="p-4 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-100">
                    <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-amber-600" fixed-width aria-hidden="true" />
                </div>
                <div>
                    <h2 class="text-base font-semibold text-gray-700">{{ ctrans('Are you sure?') }}</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ ctrans('You are about to change the invoice date. This action will also update all related transaction dates.') }}
                    </p>
                </div>
            </div>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" :disabled="isSubmittingDate" @click="isModalConfirmEditDate = false" />
                <Button type="secondary" :label="ctrans('Yes, update date')" :loading="isSubmittingDate" @click="submitEditDate" />
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalEditTaxNumber" @onClose="isModalEditTaxNumber = false" width="w-full max-w-md">
        <div class="p-4 flex flex-col gap-3">
            <h2 class="text-sm font-semibold text-gray-700">{{ ctrans('Tax number') }}</h2>
            <InputText
                v-model="editingTaxNumber"
                class="w-full"
                :placeholder="ctrans('Country code and number, e.g. ES B12345678')"
                :invalid="!!taxNumberError"
                @keydown.enter="submitEditTaxNumber"
            />
            <p v-if="taxNumberError" class="text-xs text-red-600">{{ taxNumberError }}</p>
            <p class="text-xs text-gray-500">
                {{ ctrans("Saved on this invoice and on the customer's profile, and the invoice tax is recalculated. To change it only on this invoice, use Edit.") }}
            </p>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isModalEditTaxNumber = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSubmittingTaxNumber" @click="submitEditTaxNumber">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalEditAddress" @onClose="isModalEditAddress = false" width="w-full max-w-2xl">
        <div class="p-4 flex flex-col gap-4">
            <h2 class="text-base font-semibold text-gray-700">{{ ctrans('Edit invoice address') }}</h2>
            <PureAddress
                v-model="editingAddress"
                :options="props.billing_address_form.options"
            />
            <p v-if="addressError" class="text-xs text-red-600">{{ addressError }}</p>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="isModalEditAddress = false" />
                <Button type="primary" :label="ctrans('Save')" :loading="isSubmittingAddress" @click="submitEditAddress" />
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalSendInvoice" @onClose="isModalSendInvoice = false" width="w-[600px]">
        <div>
            <EmptyState
                :data="{
                    title: ctrans('Outbox is still in process'),
                    description: ctrans('You can edit it in workshop')
                }"
                class="py-7"
            >
                <template #button-empty-state>
                    <Link :href="route(outbox.workshop_route.name, outbox.workshop_route.parameters)"
                          @start="() => isVisitWorkshopOutbox = true" class="mt-4 block w-fit mx-auto">
                        <Button
                            label="workshop"
                            type="secondary"
                            icon="fal fa-drafting-compass"
                            :loading="isVisitWorkshopOutbox"
                        />
                    </Link>
                </template>
            </EmptyState>
        </div>
    </Modal>

    <UploadAttachment v-if="attachmentRoutes" v-model="isModalUploadOpen" scope="attachment" :title="{
        label: ctrans('Upload your file'),
    }" :attachmentRoutes="attachmentRoutes" :options="[
        {
            name: 'Other',
            code: 'other'
        }
    ]" />
</template>
