<!--
    -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
    -  Created on: 26-08-2024, Bali, Indonesia
    -  Github: https://github.com/aqordeon
    -  Copyright: 2024
-->

<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { capitalize } from "@/Composables/capitalize"
import Tabs from "@/Components/Navigation/Tabs.vue"
import { computed, defineAsyncComponent, ref, inject, watch } from "vue"
import type { Component } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import TimelineResponsive from "@/Components/Utils/TimelineResponsive.vue"
import Popover from "@/Components/Popover.vue"
import PrimePopover from "primevue/popover"
import { Checkbox, InputNumber, InputGroup, InputGroupAddon, Popover as PopoverPrimevue, Select, InputText, Column, DataTable, Dialog } from 'primevue';
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffChatContextButtons from "@/Components/Messaging/StaffChatContextButtons.vue"
import StaffTaskPanel from "@/Components/Tasks/StaffTaskPanel.vue"
import type { OutOfStockLine } from "@/Components/Chat/EmailCustomerDialog.vue"
import PreOrderPanel from "@/Components/Ordering/PreOrderPanel.vue"
import OrderPackagingInserts from "@/Components/Ordering/OrderPackagingInserts.vue"
import ProductionReviewBar from "@/Components/Ordering/ProductionReviewBar.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import BoxNote from "@/Components/Pallet/BoxNote.vue"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"
import { UploadPallet } from "@/types/Pallet"
import { Table as TableTS } from "@/types/Table"
import { Tabs as TSTabs } from "@/types/Tabs"
import "@vuepic/vue-datepicker/dist/main.css"
import "@/Composables/Icon/PalletDeliveryStateEnum"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import OrderMarketingJourney from "@/Components/Showcases/Grp/OrderMarketingJourney.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import { Timeline as TSTimeline } from "@/types/Timeline"
import axios from "axios"
import TableDeliveryNotes from "@/Components/Tables/Grp/Org/Dispatching/TableDeliveryNotes.vue"
import { notify } from "@kyvg/vue3-notification"
import OrderProductTable from "@/Components/Dropshipping/Orders/OrderProductTable.vue"
import TableDispatchedEmailsInOrder from "@/Pages/Grp/Org/Ordering/TableDispatchedEmailsInOrder.vue"
import BoxStatPallet from "@/Components/Pallet/BoxStatPallet.vue"
import OrderSummary from "@/Components/Summary/OrderSummary.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { Address, AddressManagement } from "@/types/PureComponent/Address"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { parseAmount } from "@/Composables/parseAmount"
import AlertMessage from "@/Components/Utils/AlertMessage.vue"
import TableAttachments from "@/Components/Tables/Grp/Helpers/TableAttachments.vue"
import UploadAttachment from "@/Components/Upload/UploadAttachment.vue"
import { faExclamationTriangle as fadExclamationTriangle } from "@fad"
import { faExclamationTriangle, faExclamation, faUndo, faStar, faShieldAlt, faFilePdf } from "@fas"
import {
    faDollarSign,
    faIdCardAlt,
    faShippingFast,
    faIdCard,
    faEnvelope,
    faPhone, faEdit,
    faWeight,
    faStickyNote,
    faTruck,
    faPaperclip,
    faMapMarkerAlt,
    faPlus,
    faEllipsisH,
    faCopy,
    faParachuteBox,
    faSortNumericDown,
    faMoneyCheckEditAlt,
    faReceipt,
    faTrash,
    faPercentage,
    faSackDollar,
    faUndo as falUndo,
    faTimes,
    faCheck,
    faHandHoldingUsd,
    faInfoCircle,
    faGift,
    faBan,
    faHandPaper,
    faWarehouse,
} from "@fal"
import { Currency } from "@/types/LayoutRules"
import TableInvoices from "@/Components/Tables/Grp/Org/Accounting/TableInvoices.vue"
import ModalProductList from "@/Components/Utils/ModalProductList.vue"
import TableProductList from "@/Components/Tables/Grp/Helpers/TableProductList.vue"
import { faSpinnerThird } from "@far"
import DeliveryAddressManagementModal from "@/Components/Utils/DeliveryAddressManagementModal.vue"
import UploadExcel from "@/Components/Upload/UploadExcel.vue"
import TablePayments from "@/Components/Tables/Grp/Org/Accounting/TablePayments.vue"
import { useConfirm } from "primevue/useconfirm";
import ConfirmDialog from 'primevue/confirmdialog';
import Icon from "@/Components/Icon.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import OrderMoveWarehouse from "@/Components/Ordering/OrderMoveWarehouse.vue"
import OrderWarehouseRouter from "@/Components/Ordering/OrderWarehouseRouter.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import { ToggleSwitch } from "primevue"
import AddressEditModal from "@/Components/Utils/AddressEditModal.vue"
import NeedToPayV2 from "@/Components/Utils/NeedToPayV2.vue"
import { debounce, get, set } from "lodash"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import CopyButton from "@/Components/Utils/CopyButton.vue"
import InformationIcon from "@/Components/Utils/InformationIcon.vue"
import error from "@/Components/Utils/Error.vue"
import order from "@/Pages/Grp/Org/Ordering/Order.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import { Icon as IconTS } from "@/types/Utils/Icon"
import ShipmentSection from "@/Components/Warehouse/DeliveryNotes/ShipmentSection.vue"
import CustomsExportLink from "@/Components/Warehouse/DeliveryNotes/CustomsExportLink.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

library.add(faParachuteBox, faEllipsisH, faSortNumericDown, fadExclamationTriangle, faExclamationTriangle, faDollarSign, faIdCardAlt, faShippingFast, faIdCard, faEnvelope, faPhone, faEdit, faWeight, faStickyNote, faExclamation, faTruck, faFilePdf, faPaperclip, faSpinnerThird, faMapMarkerAlt, faUndo, faStar, faShieldAlt, faPlus, faCopy, faMoneyCheckEditAlt, faSackDollar, faInfoCircle, faGift, faBan, faHandPaper, faWarehouse)

const EmailCustomerDialog = defineAsyncComponent(() => import("@/Components/Chat/EmailCustomerDialog.vue"))

interface OrderCharge {
    name: string
    label: string
    description: string
    amount: number
    currency_code: string
}

interface UploadSection {
    title: {
        label: string
        information: string
    }
    progressDescription: string
    upload_spreadsheet: UploadPallet
    preview_template: {
        header: string[]
        rows: {}[]
    }
}

const props = defineProps<{
    pre_order?: any
    split_pre_order?: { reference: string, slug: string } | null
    split_parts?: { kind: 'part' | 'original', reference: string, warehouse: string | null, lines: number, route: routeType }[]
    e_invoice_dic_missing?: { name: string, parameters: (string | number)[] } | null
    aurora_notice?: string | null
    send_to_warehouse_hold?: { reason: string, route: routeType, other_warehouses?: { name: string, can_ship: boolean, shortfall: string | null, route: routeType }[] } | null
    warehouse_router?: InstanceType<typeof OrderWarehouseRouter>['$props']['data'] | null
    move_warehouse?: InstanceType<typeof OrderMoveWarehouse>['$props']['data'] | null
    office_hold?: string | null
    production_review?: InstanceType<typeof ProductionReviewBar>['$props']['review'] | null
    basket_customer_balance?: number | string | null
    title: string
    tabs: TSTabs
    products?: TableTS
    marketing?: InstanceType<typeof OrderMarketingJourney>['$props']['data']
    shop_type: 'b2b' | 'dropshipping'
    data?: {
        data: {
            id: number
            state: string
            is_premium_dispatch: boolean
            has_extra_packing: boolean
            has_insurance: boolean
            has_gift_message: boolean
        }
    }

    charges?: {
        premium_dispatch: OrderCharge | null
        extra_packing: OrderCharge | null
        insurance: OrderCharge | null
        gift_message: OrderCharge | null
    }

    pageHead: PageHeadingTypes
    staff_chat?: { context_type: string; context_id: number; audiences: { key: string; label: string }[] }
    staff_task?: { model_type: 'Product' | 'Customer' | 'Order' | 'DeliveryNote'; model_id: number }
    email_customer?: { email: string; subject: string; route: routeType } | null
    email_customer_out_of_stock_lines?: OutOfStockLine[]
    alert?: {
        status: string
        title?: string
        description?: string
    }
    notes: {
        note_list: {
            label: string
            note: string
            editable?: boolean
            bgColor?: string
            textColor?: string
            color?: string
            lockMessage?: string
            field: string  // customer_notes, public_notes, internal_notes
        }[]
        // updateRoute: routeType
    }
    timelines: {
        [key: string]: TSTimeline
    }

    upload_spreadsheet?: UploadPallet
    packaging_inserts?: InstanceType<typeof OrderPackagingInserts>['$props']['data'] | null
    delivery_address_management: {
        can_open_address_management: boolean
        updateRoute: routeType
        addresses: AddressManagement
        address_update_route: routeType,
        address_modal_title: string
    }
    box_stats: {
        recipient?: {
            contact_name: string | null
            company_name: string | null
        }
        customer: {
            reference: string
            contact_name: string
            company_name: string
            email: string
            phone: string
            addresses: {
                delivery: Address
                billing: Address
            },
            address: {
                id: number
            }
        }
        payments_accounts: {

        }[]
        customer_client?: {
            contact_name: string
            company_name: string
            email: string
            phone: string
            route: routeType
        }
        invoice: {
            reference: string
            route: routeType
        }
        invoices: {
            reference: string
            route: routeType
        }[]
        products: {
            payment: {
                routes: {
                    fetch_payment_accounts: routeType
                    submit_payment: routeType
                }
                total_amount: number
                paid_amount: number
                pay_amount: number
            }
            not_picked?: {
                amount: number
                expected_return: number
            } | null
            excesses_payment?: {
                amount: number
                route_to_add_balance?: routeType
            }
            excess_refund?: {
                state: 'pending' | 'unknown' | 'refunded' | 'kept_as_credit' | 'failed'
                source: 'shop' | 'customer' | 'staff'
                reason: string | null
            } | null
            estimated_weight: number
        }
        order_summary: {}
        payments: {}[]
        delivery_notes?: {
            id: number
            slug: string
            reference: string
            type: string
            is_shipping_by_external: boolean
            parcels: string
            state: string
            state_icon: IconTS
            shipments: {}
            customs_export?: {
                formats: { value: string, label: string }[]
                preview_route: routeType
                download_route: routeType
            } | null
        },
        shipping_notes: string
    }
    pallet_limits?: {
        status: string
        message: string
    }

    routes: {
        updateOrderRoute: routeType
        products_list: routeType
        delivery_note: routeType
        rollback_dispatch: routeType | null
        redispatch?: routeType
        change_to_cash_on_delivery?: routeType | null
    }
    // nonProductItems: {}
    transactions?: {}
    currency: Currency
    delivery_notes?: {
        data: Array<any>
    },
    delivery_note?: {
        reference: string
    },
    is_forbidden_delivery: boolean
    is_forbidden_billing: boolean
    route_recalculate_vat: {
        showButton?: boolean,
        name: string,
        parameters: {
            order: string
        }
    },
    returns?: {}
    payments?: {}
    readonly?: boolean
    can_edit: boolean
    can_pay: boolean
    is_shop_external?: boolean
    external_shop?: {
        engine_value: string
        engine_label: string
    }
    attachments?: {}
    invoices?: {}
    attachmentRoutes?: {}
    export_proof?: { is_attached: boolean, documents: { intro: string, items: string[] }, legal_basis: string } | null
    address_update_route?: routeType
    billing_address_update_route?: routeType
    addresses?: {}
    contact_address?: Address | null
    upload_excel: UploadSection
    proforma_invoice: {
        check_list: {
            label: string
            value: string
        }[]
        route_download_pdf: routeType
    }
    dispatched_emails?: {}
    payments_accounts: Array<{ id: number, name: string }>
    payments_data: Array<{ id: number, name: string }>
    state: string
    history?: {}
    salesChannel?: {
        name: string
        icon: string
    }
    is_faire_order: boolean
    allow_order_modification: boolean
}>()

const isEmailCustomerOpen = ref(false)
const openEmailCustomer = () => {
    isEmailCustomerOpen.value = true
    router.reload({ only: ["email_customer_out_of_stock_lines"] })
}


const isModalUploadOpen = ref(false)
const sendDespiteHoldError = ref<string | null>(null)
const exportProofHelp = ref()
const showExportProofHelp = (event: MouseEvent) => exportProofHelp.value?.show(event, event.currentTarget)
const isModalProductListOpen = ref(false)
const currentModalItemType = ref('product')
const locale = inject("locale", aikuLocaleStructure)
const confirm = useConfirm();
const currentTab = ref(props.tabs?.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const component = computed(() => {
    const components: Component = {
        transactions: OrderProductTable,
        marketing: OrderMarketingJourney,
        returns: TableDeliveryNotes,
        delivery_notes: TableDeliveryNotes,
        attachments: TableAttachments,
        invoices: TableInvoices,
        products: TableProductList,
        payments: TablePayments,
        dispatched_emails: TableDispatchedEmailsInOrder,
        history: TableHistories,
    }

    return components[currentTab.value]
})


const isLoadingButton = ref<string | boolean>(false)
const isModalAddress = ref<boolean>(false)
const isModalBillingAddress = ref<boolean>(false)

// Tabs: Products
const formProducts = useForm({ historicAssetId: null, quantity_ordered: 1 })


// Section: Payment invoice
const listPaymentMethod = ref([])
const isLoadingFetch = ref(false)
const fetchPaymentMethod = async () => {
    try {
        isLoadingFetch.value = true
        const { data } = await axios.get(route(props.box_stats.products.payment.routes.fetch_payment_accounts.name, props.box_stats.products.payment.routes.fetch_payment_accounts.parameters))
        listPaymentMethod.value = data.data
    } catch (error) {
        notify({
            title: ctrans("Something went wrong"),
            text: ctrans("Failed to fetch payment method list"),
            type: "error"
        })
    } finally {
        isLoadingFetch.value = false
    }
}

const paymentData = ref({
    payment_method: null as number | null,
    payment_amount: 0 as number | null,
    payment_reference: ""
})

const paymentAmountText = ref("")

const onPaymentAmountTyped = (text: string | undefined) => {
    paymentData.value.payment_amount = Math.abs(parseAmount(text ?? "") ?? 0)
}

watch(() => paymentData.value.payment_amount, (amount) => {
    if ((parseAmount(paymentAmountText.value) ?? 0) !== Number(amount ?? 0)) {
        paymentAmountText.value = amount ? String(amount) : ""
    }
})

const layout = inject("layout", {});
const currentAction = ref(null)
const isOpenModalPayment = ref(false)
const isLoadingPayment = ref(false)
const errorPaymentMethod = ref<null | unknown>(null)
const _refComponents = ref(null)

const isOpenModalAddVoucher = ref(false)
const isOpenModalFaireShipping = ref(false)
const isOpenModalInvoiceShippingTbc = ref(false)
const isLoadingAddVoucher = ref(false)
const isLoadingRemoveVoucher = ref(false)
const addVoucherError = ref("")
const voucherCode = ref("")
const openAddVoucherModal = () => {
    voucherCode.value = ""
    addVoucherError.value = ""
    isOpenModalAddVoucher.value = true
}
const submitAddVoucher = async () => {
    addVoucherError.value = ""
    isLoadingAddVoucher.value = true
    try {
        await axios.post(
            route("grp.models.order.add_voucher", { order: props.data?.data?.id }),
            { voucher: voucherCode.value }
        )
        isOpenModalAddVoucher.value = false
        voucherCode.value = ""
        router.reload()
        notify({
            title: ctrans("Success"),
            text: ctrans("Successfully Add Voucher"),
            type: "success",
        })
    } catch (error: any) {
        addVoucherError.value =
            error?.response?.data?.errors?.voucher?.[0]
            || error?.response?.data?.message
            || ctrans("Failed to add the voucher, please try again")
    } finally {
        isLoadingAddVoucher.value = false
    }
}
const submitRemoveVoucher = async () => {
    isLoadingRemoveVoucher.value = true
    try {
        await axios.post(route("grp.models.order.remove_voucher", { order: props.data?.data?.id }))
        router.reload()
        notify({
            title: ctrans("Success"),
            text: ctrans("Successfully Remove Voucher"),
            type: "success",
        })
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error?.response?.data?.message || ctrans("Failed to remove the voucher, please try again"),
            type: "error",
        })
    } finally {
        isLoadingRemoveVoucher.value = false
    }
}
const onSubmitPayment = (isRefund?: boolean) => {
    try {
        router[props.box_stats.products.payment.routes.submit_payment.method || "post"](
            route(props.box_stats.products.payment.routes.submit_payment.name, {
                ...props.box_stats.products.payment.routes.submit_payment.parameters,
                paymentAccount: paymentData.value.payment_method
            }),
            {
                amount: isRefund ? paymentData.value.payment_amount > 0 ? -(paymentData.value.payment_amount) : paymentData.value.payment_amount : paymentData.value.payment_amount,
                reference: paymentData.value.payment_reference,
                status: "success",
                state: "completed"
            },
            {
                onStart: () => {
                    isLoadingPayment.value = true
                    errorPaymentMethod.value = null
                },
                onFinish: () => isLoadingPayment.value = false,
                onSuccess: () => {
                    isOpenModalPayment.value = false
                    isOpenModalRefund.value = false
                    paymentData.value.payment_method = null
                    paymentData.value.payment_amount = 0
                    paymentData.value.payment_reference = ""
                },
                onError: (errors) => errorPaymentMethod.value = Object.values(errors).join(" ")
            }
        )

    } catch (error: unknown) {
        errorPaymentMethod.value = error
    }
}


// Section: add notes (on popup pageHeading)
const errorNote = ref("")
const noteToSubmit = ref({
    selectedNote: "",
    value: ""
})
const onSubmitNote = async (closePopup: Function) => {

    try {
        router.patch(route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters), {
            [noteToSubmit.value.selectedNote]: noteToSubmit.value.value
        },
            {
                headers: { "Content-Type": "application/json" },
                onStart: () => isLoadingButton.value = "submitNote",
                onError: (error) => errorNote.value = error,
                onFinish: () => {
                    isLoadingButton.value = false
                },
                onSuccess: () => {
                    closePopup()
                    noteToSubmit.value.selectedNote = ""
                    noteToSubmit.value.value = ""
                }
            })
    } catch (error) {
        notify({
            title: ctrans("Something went wrong"),
            text: ctrans("Failed to update the note, try again."),
            type: "error"
        })
    }
}

const addServiceAction = computed(() => props.pageHead.actions?.find((action: any) => action?.key === 'add-service'))
const uploadExcelButton = computed(() => props.upload_excel ? props.pageHead.actions?.find((action: any) => action?.key === 'upload-add')?.button?.[0] : undefined)
const pageHeadWithUploadInAddGroup = computed(() => ({
    ...props.pageHead,
    actions: props.pageHead.actions?.filter((action: any) => action?.key !== 'upload-add'),
}))
const hasAddProductAction = computed(() => !!props.pageHead.actions?.some((action: any) => action?.key === 'add-product'))

const openModal = (action: any, itemType: string = 'product') => {
    currentAction.value = action
    currentModalItemType.value = itemType
    isModalProductListOpen.value = true
}

const onClickPayInvoice = (idSelectedPayment?: number) => {
    if (idSelectedPayment) {
        paymentData.value.payment_method = Number(idSelectedPayment)
    } else {
        paymentData.value.payment_method = null
    }
    isOpenModalPayment.value = true
    fetchPaymentMethod()
}

const isOpenModalRefund = ref(false)

function onClickPayRefund() {
    isOpenModalRefund.value = true
    fetchPaymentMethod()
}

const isModalUploadExcel = ref(false)

const last_payment = computed(() => {
    return Array.isArray(props.box_stats.payments) && props.box_stats.payments.length > 0 ? props.box_stats.payments[props.box_stats.payments.length - 1] : null
})


const generateRouteDeliveryNote = (slug: string) => {
    if (!slug) return ''

    return route(props.routes.delivery_note.deliveryNoteRoute.name, {
        ...props.routes.delivery_note.deliveryNoteRoute.parameters,
        deliveryNote: slug
    })
}

const cancelLoading = ref(false)
const isModalCancelOrder = ref(false)
const cancelOrderAction = ref<any>(null)
const cancelOrderData = ref<{ cancellation_reason: string | null, cancellation_notes: string, other_way: boolean, save_for_customer: boolean }>({
    cancellation_reason: null,
    cancellation_notes: '',
    other_way: false,
    save_for_customer: false
})

const openCancelOrderModal = (action) => {
    cancelOrderAction.value = action
    cancelOrderData.value = { cancellation_reason: null, cancellation_notes: '', other_way: false, save_for_customer: false }
    isModalCancelOrder.value = true
}

const onSubmitCancelOrder = () => {
    const action = cancelOrderAction.value
    if (!action) return

    router[action.route.method](
        route(action.route.name, action.route.parameters),
        {
            cancellation_reason: cancelOrderData.value.cancellation_reason,
            cancellation_notes: cancelOrderData.value.cancellation_notes,
            refund_instead: cancelOrderData.value.other_way ? (action.refund_to_card ? 'credit' : 'refund') : null,
            save_for_customer: cancelOrderData.value.other_way && cancelOrderData.value.save_for_customer,
        },
        {
            onStart: () => {
                cancelLoading.value = true
            },
            onFinish: () => {
                cancelLoading.value = false
            },
            onSuccess: () => {
                isModalCancelOrder.value = false
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully cancel order"),
                    type: "success",
                })
            },
            onError: () => {
                notify({
                    title: ctrans("Error"),
                    text: ctrans("Failed to cancel order"),
                    type: "error",
                })
            }
        }
    )
}

const sendUnpaidLoading = ref(false)
const isModalSendUnpaid = ref(false)
const sendUnpaidAction = ref<any>(null)
const sendUnpaidReason = ref('')

const openSendUnpaidModal = (action) => {
    sendUnpaidAction.value = action
    sendUnpaidReason.value = ''
    isModalSendUnpaid.value = true
}

const onSubmitSendUnpaid = () => {
    const action = sendUnpaidAction.value
    if (!action) return

    router[action.route.method](
        route(action.route.name, action.route.parameters),
        { reason: sendUnpaidReason.value },
        {
            onStart: () => {
                sendUnpaidLoading.value = true
            },
            onFinish: () => {
                sendUnpaidLoading.value = false
            },
            onSuccess: () => {
                isModalSendUnpaid.value = false
            },
            onError: (errors) => {
                notify({
                    title: ctrans("Error"),
                    text: Object.values(errors ?? {})[0] as string || ctrans("Failed to send the order to the warehouse"),
                    type: "error",
                })
            }
        }
    )
}

const changeToCashOnDeliveryLoading = ref(false)
const confirmChangeToCashOnDelivery = () => {
    const changeRoute = props.routes.change_to_cash_on_delivery
    if (!changeRoute || changeToCashOnDeliveryLoading.value) {
        return
    }
    confirm.require({
        message: ctrans('The customer will pay the courier. The cash on delivery charge is added to the order and the order goes to the warehouse now, without waiting for a payment.'),
        header: ctrans('Change to cash on delivery'),
        rejectProps: {
            label: ctrans('No')
        },
        acceptProps: {
            label: ctrans('Yes, cash on delivery')
        },
        accept: () => {
            if (changeToCashOnDeliveryLoading.value) {
                return
            }
            changeToCashOnDeliveryLoading.value = true
            router[changeRoute.method || 'patch'](
                route(changeRoute.name, changeRoute.parameters),
                {},
                {
                    preserveScroll: true,
                    onStart: () => {
                        changeToCashOnDeliveryLoading.value = true
                    },
                    onFinish: () => {
                        changeToCashOnDeliveryLoading.value = false
                    },
                    onError: (errors) => {
                        notify({
                            title: ctrans("Error"),
                            text: Object.values(errors ?? {})[0] as string || ctrans("Failed to change the order to cash on delivery"),
                            type: "error",
                        })
                    }
                }
            )
        },
    })
}

const invoiceOnlyLoading = ref(false)
const confirmInvoiceOnly = (action) => {
    confirm.require({
        message: ctrans('Generate the invoice and dispatch this order? It only contains services, no goods will be sent to the warehouse.'),
        header: ctrans('Invoice order'),
        rejectProps: {
            label: ctrans('No'),
            severity: 'secondary',
            outlined: true
        },
        acceptProps: {
            label: ctrans('Yes, invoice')
        },
        accept: () => {
            router[action.route.method](
                route(action.route.name, action.route.parameters),
                {},
                {
                    onStart: () => {
                        invoiceOnlyLoading.value = true
                    },
                    onFinish: () => {
                        invoiceOnlyLoading.value = false
                    },
                    onError: () => {
                        notify({
                            title: ctrans("Error"),
                            text: ctrans("Failed to invoice order"),
                            type: "error",
                        })
                    }
                }
            )
        },
    });
};

//start: collection feature
const isCollection = ref<boolean>(!!props.delivery_address_management.addresses.collection_address_id)
const isShippingExternal = ref<boolean>(!!props.delivery_address_management.addresses.is_shipping_by_external)
const collectionBy = ref<string>(props.box_stats?.shipping_notes ? 'thirdParty' : 'myself')
const textValue = ref<string | null>(props.box_stats?.shipping_notes)
const labelPercentage = ref("")
const updateCollection = async (e: Event) => {
    const target = e.target as HTMLInputElement
    const payload = {
        collection_address_id: target.checked ? props.delivery_address_management.addresses.shop_collection_address_id : null
    }
    try {
        router.patch(route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters), {
            ...payload
        })
    } catch (error) {
        console.error(error)
        notify({
            title: ctrans("Something went wrong."),
            text: ctrans("Failed to update to collection"),
            type: "error",
        })
    }
}

const recipientForm = ref({
    contact_name: props.box_stats?.recipient?.contact_name ?? '',
    company_name: props.box_stats?.recipient?.company_name ?? '',
})
const isRecipientDifferentFromCustomer = computed(() =>
    !!props.box_stats?.recipient && (
        (props.box_stats.recipient.contact_name ?? '') !== (props.box_stats.customer?.contact_name ?? '') ||
        (props.box_stats.recipient.company_name ?? '') !== (props.box_stats.customer?.company_name ?? '')
    )
)
const canEditRecipient = computed(() => !props.readonly && props.data?.data?.state !== 'dispatched')
const saveRecipient = () => {
    if (recipientForm.value.contact_name === (props.box_stats?.recipient?.contact_name ?? '')
        && recipientForm.value.company_name === (props.box_stats?.recipient?.company_name ?? '')) {
        return
    }
    router.patch(route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters), {
        contact_name: recipientForm.value.contact_name || null,
        company_name: recipientForm.value.company_name || null,
    }, {
        preserveScroll: true,
        onError: () => notify({ title: ctrans("Something went wrong."), text: ctrans("Failed to update recipient"), type: "error" }),
    })
}

const updateShippingExternal = async (e: boolean) => {
    // console.log('eee', e)
    // const target = e.target as HTMLInputElement
    // const payload = {
	// 	is_shipping_by_external: e
    // }
    try {
        router.patch(route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters), {
            is_shipping_by_external: e
        })
    } catch (error) {
        console.error(error)
        notify({
            title: ctrans("Something went wrong."),
            text: ctrans("Failed to update shipping method"),
            type: "error",
        })
    }
}

const updateCollectionType = () => {
    const payload: Record<string, any> = {
        collection_by: collectionBy.value,
    }

    if (collectionBy.value === 'myself') {
        payload.shipping_notes = null
        textValue.value = null // also clear in frontend
    }

    router.patch(
        route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters),
        payload,
        {
            preserveScroll: true,
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Collection type updated successfully"),
                    type: "success",
                })
            },
            onError: () => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update collection type"),
                    type: "error",
                })
            },
        }
    )
}

const updateCollectionNotes = () => {
    router.patch(
        route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters),
        { shipping_notes: textValue.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Text updated successfully"),
                    type: "success",
                })
            },
            onError: () => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update text"),
                    type: "error",
                })
            },
        }
    )
}
// end: collection feature

const onRedispatch = () => {
    if (!props.routes.redispatch) {
        return
    }

    router.patch(
        route(props.routes.redispatch.name, props.routes.redispatch.parameters),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                isLoadingButton.value = 'redispatch'
            },
            onFinish: () => {
                isLoadingButton.value = false
            },
            onError: () => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to dispatch the order"),
                    type: "error",
                })
            },
        }
    )
}

const replacementLoading = ref<boolean>(false)
const onCreateReplacement = (action: any) => {
    router[action.route.method](
        route(action.route.name, action.route.parameters),
        {}, {
        preserveScroll: true,
        onStart: () => {
            replacementLoading.value = true
        },
        onFinish: () => {
            replacementLoading.value = false
        },
        onError: () => {
            notify({
                title: ctrans("Something went wrong"),
                text: ctrans("Failed to create replacement"),
                type: "error",
            })
        },
    }
    )
}

// Section: Proforma Invoice
const isOpenModalProforma = ref(false)
const selectedCheck = ref<string[]>([])
const compSelectedDeck = computed(() => {
    const xxx = selectedCheck.value?.reduce((acc, curr) => {
        acc[curr] = true;
        return acc;
    }, {})

    return route(props.proforma_invoice.route_download_pdf.name, { ...props.proforma_invoice.route_download_pdf.parameters, ...xxx })
})
const isShowProforma = computed(() => {
    return props.proforma_invoice && !props.box_stats?.invoices?.length && !(['dispatched', 'cancelled'].includes(props.data?.data?.state))
})

const isVoucherAllowed = computed(() => {
    return ['creating', 'submitted', 'in_warehouse'].includes(props.data?.data?.state)
})

const labelToBePaid = (toBePaidValue: string) => {
    if (toBePaidValue.toLowerCase() === 'cash_on_delivery') {
        return 'COD'
    }

    if (toBePaidValue.toLowerCase() === 'bank_transfer' || toBePaidValue.toLowerCase() === 'bank') {
        return 'Bank Transfer'
    }

    return ''
}

// Section: Order charges (priority dispatch, extra packing, insurance)
const isPreOrderLocked = computed(() => !!props.pre_order?.lock?.is_locked_for_me)
const isEditLocked = computed(() => isPreOrderLocked.value || !props.can_edit)
const isChargeEditable = computed(() => !['finalised', 'dispatched', 'cancelled'].includes(props.data?.data?.state || '') && !isEditLocked.value)

const isShippingEditable = computed(() => {
    if (props.state === 'cancelled' || isEditLocked.value) {
        return false
    }

    return !['finalised', 'dispatched'].includes(props.state) || !props.box_stats?.invoices?.length
})

const isOrderAmountsProvisional = computed(() => ['in_warehouse', 'handling', 'handling_blocked'].includes(props.data?.data?.state || ''))

const isLoadingPriorityDispatch = ref(false)
const isLoadingExtraPacking = ref(false)
const isLoadingInsurance = ref(false)
const isLoadingGiftMessage = ref(false)

const chargeToggles = ref({
    is_premium_dispatch: props.data?.data?.is_premium_dispatch ?? false,
    has_extra_packing: props.data?.data?.has_extra_packing ?? false,
    has_insurance: props.data?.data?.has_insurance ?? false,
    has_gift_message: props.data?.data?.has_gift_message ?? false,
})

watch(() => props.data?.data, (orderData) => {
    chargeToggles.value.is_premium_dispatch = orderData?.is_premium_dispatch ?? false
    chargeToggles.value.has_extra_packing = orderData?.has_extra_packing ?? false
    chargeToggles.value.has_insurance = orderData?.has_insurance ?? false
    chargeToggles.value.has_gift_message = orderData?.has_gift_message ?? false
}, { deep: true })

const updateOrderCharge = (
    routeName: string,
    field: keyof typeof chargeToggles.value,
    val: boolean,
    loadingRef: typeof isLoadingPriorityDispatch,
    successText: string,
    errorText: string,
    extraData: Record<string, boolean> = {}
) => {
    const previousValue = chargeToggles.value[field]
    chargeToggles.value[field] = val

    router.patch(
        route(routeName, { order: props.data?.data?.id }),
        { [field]: val, ...extraData },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                loadingRef.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: successText,
                    type: "success"
                })
            },
            onError: () => {
                chargeToggles.value[field] = previousValue
                notify({
                    title: ctrans("Something went wrong"),
                    text: errorText,
                    type: "error"
                })
            },
            onFinish: () => {
                loadingRef.value = false
            },
        }
    )
}

const onChangePriorityDispatch = (val: boolean) => {
    updateOrderCharge(
        'grp.models.order.update_premium_dispatch',
        'is_premium_dispatch',
        val,
        isLoadingPriorityDispatch,
        val ? ctrans("The order is changed to priority dispatch!") : ctrans("The order is no longer on priority dispatch."),
        ctrans("Failed to update priority dispatch, try again.")
    )
}

const onGivePriorityDispatchFree = () => {
    updateOrderCharge(
        'grp.models.order.update_premium_dispatch',
        'is_premium_dispatch',
        true,
        isLoadingPriorityDispatch,
        ctrans("The order is changed to priority dispatch, free of charge."),
        ctrans("Failed to update priority dispatch, try again."),
        { free: true }
    )
}

const onChangeExtraPacking = (val: boolean) => {
    updateOrderCharge(
        'grp.models.order.update_extra_packing',
        'has_extra_packing',
        val,
        isLoadingExtraPacking,
        val ? ctrans("The order is changed to extra packing!") : ctrans("The order is no longer on extra packing."),
        ctrans("Failed to update extra packing, try again.")
    )
}

const onChangeInsurance = (val: boolean) => {
    updateOrderCharge(
        'grp.models.order.update_insurance',
        'has_insurance',
        val,
        isLoadingInsurance,
        val ? ctrans("The order has insurance!") : ctrans("The order no longer has insurance."),
        ctrans("Failed to update insurance, try again.")
    )
}

const onChangeGiftMessage = (val: boolean) => {
    updateOrderCharge(
        'grp.models.order.update_gift_message',
        'has_gift_message',
        val,
        isLoadingGiftMessage,
        val ? ctrans("The order is changed to gift message!") : ctrans("The order is no longer on gift message."),
        ctrans("Failed to update gift message, try again.")
    )
}

// Section: change shipping price (in Summary)
const isLoadingUpdateShippingTbcAmount = ref(false)
const updateShippingTbcAmount = (value: number, oldValue: number | null) => {
    if (value === null || (oldValue !== null && Number(value) === Number(oldValue))) {
        return
    }
    router.patch(
        route('grp.models.order.set_shipping_tbc_amount', {
            order: props.data?.data?.id
        }),
        {
            shipping_tbc_amount: value
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingUpdateShippingTbcAmount.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully update shipping amount"),
                    type: "success"
                })
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update shipping amount"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingUpdateShippingTbcAmount.value = false
            },
        }
    )
}
const _shipping_price_method = ref(null)
// A to-be-confirmed order already shows 0.00, so saving that same amount is what confirms it
const isManualShippingUnchanged = (fieldSummary) =>
    !get(fieldSummary, ['data', 'is_shipping_tbc'], false)
    && get(fieldSummary, ['data', 'new_shipping_amount'], null) == get(fieldSummary, ['data', 'shipping_amount'], null)
const isLoadingShippingManual = ref(false)
const setShippingManualAmount = (v: number) => {
    // Section: Submit
    router.patch(
        route('grp.models.order.set_shipping_engine_manual', {
            order: props.data?.data?.id
        }),
        {
            shipping_amount: v
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingShippingManual.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully change shipping method to manual"),
                    type: "success"
                })
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to set shipping method to manual"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingShippingManual.value = false
            },
        }
    )
}
const setShippingToAuto = (fieldSummary) => {
    // Section: Submit
    router.get(
        route('grp.models.order.set_shipping_engine_auto', {
            order: props.data?.data?.id
        }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingShippingManual.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully change shipping method to auto"),
                    type: "success"
                })
            },
            onError: errors => {
                set(fieldSummary, ['data', 'engine'], 'manual')
                notify({
                    title: ctrans("Something went wrong"),
                    text: errors?.message || ctrans("Failed to set shipping method to auto"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingShippingManual.value = false
            },
        }
    )
}

const isLoadingChangeShipper = ref(false)
const setOrderShipper = (shipperId: number) => {
    router.patch(
        route(props.routes.updateOrderRoute.name, props.routes.updateOrderRoute.parameters),
        {
            shipper_id: shipperId
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingChangeShipper.value = true
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: errors?.message || ctrans("Failed to change shipper"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingChangeShipper.value = false
            },
        }
    )
}

const isOpenEditAllPercentageModal = ref(false)
const editedAllPercentage = ref<number | null>(null)
const isLoadingSubmitNetAmount = ref(false)

const openEditAllPercentageModal = () => {
    // editedAllPercentage.value = box_stats?.products?.estimated_weight ?? 0
    isOpenEditAllPercentageModal.value = true
}

const closeEditAllPercentageModal = () => {
    isOpenEditAllPercentageModal.value = false
    editedAllPercentage.value = null
}
const isValidPercentage = (val: number | null) => {
    return val !== null && val >= 0 && val <= 100
}
const removeDiscount = async () => {
    const routeConfig = props.routes?.remove_discount

    if (!routeConfig) {
        notify({
            title: ctrans('Route not configured'),
            type: 'error',
        })
        return
    }

    router.patch(
        route(routeConfig.name, routeConfig.parameters),
        {
            discretionary_offer: editedAllPercentage.value,
            discretionary_offer_label: labelPercentage.value
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingSubmitNetAmount.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans('Success'),
                    text: ctrans('Successfully removed discount from all products'),
                    type: 'success',
                })
                closeEditAllPercentageModal()
            },
            onError: (errors) => {
                notify({
                    title: ctrans('Something went wrong'),
                    text:
                        errors?.discretionary_discount_percentage ||
                        ctrans('Failed to remove discount percentage from all products'),
                    type: 'error',
                })
            },
            onFinish: () => {
                isLoadingSubmitNetAmount.value = false
            },
        }
    )
}

const restoreAllDiscount = async () => {
    const routeConfig = props.routes?.update_discount

    if (!routeConfig) {
        notify({
            title: ctrans('Route not configured'),
            type: 'error',
        })
        return
    }

    router.patch(
        route(routeConfig.name, routeConfig.parameters),
        {
            discretionary_offer: 0,
            discretionary_offer_label: ''
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingSubmitNetAmount.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans('Success'),
                    text: ctrans('Successfully restore original discount data to all products'),
                    type: 'success',
                })
                closeEditAllPercentageModal()
            },
            onError: (errors) => {
                notify({
                    title: ctrans('Something went wrong'),
                    text:
                        errors?.discretionary_discount_percentage ||
                        ctrans('Failed to restore original discount data '),
                    type: 'error',
                })
            },
            onFinish: () => {
                isLoadingSubmitNetAmount.value = false
            },
        }
    )
}

const onSubmitEditAllPercentage = async () => {
    if (!isValidPercentage(editedAllPercentage.value)) {
        notify({
            title: ctrans('Invalid value'),
            text: ctrans('Percentage must be between 0 and 100'),
            type: 'warning',
        })
        return
    }

    const routeConfig = props.routes?.update_discount

    if (!routeConfig) {
        notify({
            title: ctrans('Route not configured'),
            type: 'error',
        })
        return
    }

    router.patch(
        route(routeConfig.name, routeConfig.parameters),
        {
            discretionary_offer: editedAllPercentage.value,
            discretionary_offer_label: labelPercentage.value
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingSubmitNetAmount.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans('Success'),
                    text: ctrans('Successfully applied discount to all products'),
                    type: 'success',
                })
                closeEditAllPercentageModal()
            },
            onError: (errors) => {
                notify({
                    title: ctrans('Something went wrong'),
                    text:
                        errors?.discretionary_discount_percentage ||
                        ctrans('Failed to apply discount'),
                    type: 'error',
                })
            },
            onFinish: () => {
                isLoadingSubmitNetAmount.value = false
            },
        }
    )
}



// Section: Edit Discretionary Charge
const isOpenModalDiscretionaryCharge = ref(false)
const chargesList = ref([])
const updateCharge = (charge: {}) => {
    // Section: Submit
    router.patch(
        route(
                'grp.models.transaction.update_charge_amount',
                {
                    transaction: charge.transaction_id
                }
            ),
            {
                amount: charge.net_amount
            },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                charge.isLoading = true
            },
            onSuccess: () => {
                charge.isRecentlySuccess = true
                setTimeout(() => {
                    charge.isRecentlySuccess = false
                }, 2000)
                notify({
                    title: ctrans("Success!"),
                    text: "Successfully edit net amount of the charge",
                    type: "success",
                })
                // fetchChargesList(true)
            },
            onError: errors => {
                notify({
                title: ctrans("Something went wrong"),
                text: error.message || ctrans("Please try again or contact administrator"),
                type: 'error'
            })
            },
            onFinish: () => {
                charge.isLoading = false
            },
        }
    )


    // try {
    //     charge.isLoading = true
    //     const response = await axios.patch(
    //         route(
    //             'grp.models.transaction.update_charge_amount',
    //             {
    //                 transaction: charge.transaction_id
    //             }
    //         ), {
    //             amount: charge.net_amount
    //         }
    //     )

    //     charge.isRecentlySuccess = true
    //     setTimeout(() => {
    //         charge.isRecentlySuccess = false
    //     }, 2000)
    //     notify({
    //         title: ctrans("Success!"),
    //         text: "Successfully edit net amount of the charge",
    //         type: "success",
    //     })

    //     console.log('Response axios:', response.data)
    // } catch (error: any) {
    //     notify({
    //         title: ctrans("Something went wrong"),
    //         text: error.message || ctrans("Please try again or contact administrator"),
    //         type: 'error'
    //     })
    // } finally {
    //     charge.isLoading = false
    // }
}
// const updateDebCharge = debounce((charge) => updateCharge(charge), 400)
// const addCharge = async (charge: {}) => {

//     notify({
//         title: ctrans("Something went wrong"),
//         text: "Route to add new charge is not available yet.",
//         type: "error",
//     })
// }
const isLoadingFetchCharges = ref(false)
const fetchChargesList = async (noLoading?: boolean) => {
    try {
        if (!noLoading) {
            isLoadingFetchCharges.value = true
        }

        const response = await axios.get(
            route(
                'grp.json.charges_in_order.index',
                {
                    order: props.data?.data?.id
                }
            ),
        )

        chargesList.value = response.data.data
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error.message || ctrans("Please try again or contact administrator"),
            type: 'error'
        })
    } finally {
        if (!noLoading) {
            isLoadingFetchCharges.value = false
        }
    }
}
watch(isOpenModalDiscretionaryCharge, async (val) => {
    if (val) {
        fetchChargesList()
    }
})
const isLoadingRemoveCharge = ref<number[]>([])
const onRemoveCharge = (charge) => {
    // Section: Submit
    router.delete(
        route('grp.models.transaction.delete', {
            transaction: charge.transaction_id
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingRemoveCharge.value.push(charge.transaction_id)
            },
            onSuccess: () => {
                // notifySuccess(ctrans("Charge :chargeLabel successfully removed", { chargeLabel: charge.label }))
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Charge :chargeLabel successfully removed", { chargeLabel: charge.label ?? '' }),
                    type: "success"
                })
                chargesList.value = chargesList.value.filter((item) => item.transaction_id !== charge.transaction_id)
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to remove charge :chargeLabel", { chargeLabel: charge.label ?? '' }),
                    type: "error"
                })
            },
            onFinish: () => {
                const idx = isLoadingRemoveCharge.value.indexOf(charge.transaction_id)
                if (idx !== -1) {
                    isLoadingRemoveCharge.value.splice(idx, 1)
                }
            },
        }
    )
}


// Section: add new charge
const isOpenModalAddCharges = ref(false)
const dataNewChargeToAdd = ref({
    label: '',
    amount: 0
})
const isLoadingAddNewCharge = ref(false)
const submitNewCharge = async () => {

    try {
        isLoadingAddNewCharge.value = true
        const response = await axios.post(
            route('grp.models.order.discretionary_charge_transaction', {
                order: props.data?.data?.id
            }),
            {
                amount: dataNewChargeToAdd.value.amount,
                label: dataNewChargeToAdd.value.label,
            }
        )

        fetchChargesList()
        dataNewChargeToAdd.value.label = ''
        dataNewChargeToAdd.value.amount = 0
        isOpenModalAddCharges.value = false
        notify({
            title: ctrans("Success"),
            text: ctrans("Successfully add new charge"),
            type: "success"
        })
        router.reload()
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: ctrans("Failed to add new charge"),
            type: "error"
        })
    } finally {
        isLoadingAddNewCharge.value = false
    }
}
const isLoadingRecalculateVat = ref(false);
const recalculateVat = async () => {
    isLoadingRecalculateVat.value = true;
    await axios.patch(route(props.route_recalculate_vat.name, props.route_recalculate_vat.parameters))
        .then(() => {
            notify({
                title: ctrans("Success"),
                text: ctrans("Done re-calculating order VAT Charge"),
                type: "success",
            })
        })
        .catch((response) => {
            notify({
                title: ctrans("Error"),
                text: ctrans("Failed to re-calculate order VAT Charge."),
                type: "error",
            })
        })
        .finally(() => {
            isLoadingRecalculateVat.value = false;
            router.reload()
        })
}


// Section: Get shipment from Faire/Tiktok
const getShipmentFromPlatform = (deliveryNote: {}) => {

    const faire = {
        label: ctrans('Get shipment from Faire'),
        routeShipment: {
            name: 'grp.models.delivery_note.shipment.store_faire',
            parameters: {
                deliveryNote: deliveryNote.id
            }
        }
    }

    const tiktok = {
        label: ctrans('Get shipment from Tiktok'),
        routeShipment: {
            name: 'grp.models.delivery_note.shipment.store_tiktok',
            parameters: {
                deliveryNote: deliveryNote.id
            }
        }
    }

    if (props.external_shop?.engine_value === 'faire') {
        return faire
    } else if (props.external_shop?.engine_value === 'tiktok') {
        return tiktok
    } else {
        return null
    }
}
</script>

<template>

    <Head :title="capitalize(title)" />
    <ConfirmDialog :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }">
        <template #container="{ message, acceptCallback, rejectCallback }">
            <div class="rounded-lg bg-white p-5">
                <div class="flex items-center gap-2 font-semibold text-gray-900">
                    <FontAwesomeIcon :icon="faExclamationTriangle" class="text-orange-500" fixed-width aria-hidden="true" />
                    {{ message.header }}
                </div>
                <p class="mt-3 text-sm text-gray-600">{{ message.message }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <Button type="tertiary" :label="message.rejectProps?.label ?? ctrans('Cancel')" @click="rejectCallback">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="tertiary" :label="message.acceptProps?.label ?? ctrans('Confirm')" @click="acceptCallback">
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </div>
        </template>
    </ConfirmDialog>

    <div v-if="send_to_warehouse_hold" class="m-3 flex flex-wrap items-center gap-4 rounded-lg border-2 border-amber-400 bg-amber-50 p-4 text-amber-900">
        <FontAwesomeIcon :icon="fadExclamationTriangle" class="text-3xl text-amber-500" fixed-width aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <div class="text-lg font-semibold">{{ ctrans("Can not be sent to the warehouse yet") }}</div>
            <div class="text-sm">{{ ctrans("Held: :reason", { reason: send_to_warehouse_hold.reason }) }}</div>
            <div v-if="sendDespiteHoldError" role="alert" class="mt-1 text-xs text-red-600">{{ sendDespiteHoldError }}</div>
        </div>
        <ButtonWithLink
            type="tertiary"
            icon="fal fa-exclamation-triangle"
            :label="ctrans('Send to warehouse anyway')"
            :tooltip="ctrans('Send it to the warehouse without waiting, the warehouse note will say who did it')"
            :routeTarget="send_to_warehouse_hold.route"
            :isWithError="false"
            @start="() => (sendDespiteHoldError = null)"
            @error="(errors: Record<string, string>) => (sendDespiteHoldError = Object.values(errors ?? {})[0] ?? ctrans('Could not send it, please try again'))"
        />
        <div v-if="send_to_warehouse_hold.other_warehouses?.length" class="flex w-full flex-wrap items-center gap-2">
            <template v-for="warehouse in send_to_warehouse_hold.other_warehouses" :key="warehouse.name">
                <ButtonWithLink
                    v-if="warehouse.can_ship"
                    type="tertiary"
                    icon="fal fa-warehouse"
                    :label="ctrans('Send to :warehouse', { warehouse: warehouse.name })"
                    :tooltip="ctrans(':warehouse can ship the whole order now', { warehouse: warehouse.name })"
                    :routeTarget="warehouse.route"
                    :isWithError="false"
                    @start="() => (sendDespiteHoldError = null)"
                    @error="(errors: Record<string, string>) => (sendDespiteHoldError = Object.values(errors ?? {})[0] ?? ctrans('Could not send it, please try again'))"
                />
                <span v-else class="text-xs text-amber-800">{{ ctrans(":warehouse cannot ship it whole: :shortfall", { warehouse: warehouse.name, shortfall: warehouse.shortfall ?? "" }) }}</span>
            </template>
        </div>
    </div>

    <div v-if="office_hold" class="m-3 flex flex-wrap items-center gap-4 rounded-lg border-2 border-amber-400 bg-amber-50 p-4 text-amber-900">
        <FontAwesomeIcon :icon="faHandPaper" class="text-3xl text-amber-500" fixed-width aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <div class="text-lg font-semibold">{{ ctrans("Waiting for the office") }}</div>
            <div class="text-sm">{{ ctrans("Held: :reason", { reason: office_hold }) }}</div>
            <div class="text-sm">{{ ctrans("When it is checked, press Send to warehouse.") }}</div>
        </div>
    </div>

    <OrderWarehouseRouter v-if="warehouse_router" :data="warehouse_router" />
    <OrderMoveWarehouse v-if="move_warehouse" :data="move_warehouse" />
    <div v-if="split_parts?.length" class="flex flex-wrap items-center gap-x-6 gap-y-1 m-3 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700">
        <div v-for="part in split_parts" :key="part.reference" class="flex items-center gap-2">
            <FontAwesomeIcon icon="fal fa-warehouse" class="text-gray-400" fixed-width aria-hidden="true" />
            <span v-if="part.kind === 'original'">{{ ctrans("Lines split off order") }}</span>
            <span v-else-if="part.warehouse">{{ part.lines === 1 ? ctrans("1 line ships from :warehouse on order", { warehouse: part.warehouse }) : ctrans(":count lines ship from :warehouse on order", { count: part.lines, warehouse: part.warehouse }) }}</span>
            <span v-else>{{ part.lines === 1 ? ctrans("1 line split into order") : ctrans(":count lines split into order", { count: part.lines }) }}</span>
            <Link :href="route(part.route.name, part.route.parameters)" class="whitespace-nowrap font-semibold hover:underline">{{ part.reference }}</Link>
        </div>
    </div>

    <PageHeading :data="pageHeadWithUploadInAddGroup">
        <template #button-add-product="{ action }">
            <div class="contents">
                <div v-if="!is_shop_external" class="flex items-stretch">
                    <Button v-if="uploadExcelButton" :style="uploadExcelButton.style" :label="uploadExcelButton.label" :icon="uploadExcelButton.icon"
                        :tooltip="uploadExcelButton.tooltip" class="!rounded-r-none" @click="() => isModalUploadExcel = true" />
                    <Button :style="action.style" :label="addServiceAction ? ctrans('Product') : action.label" :icon="addServiceAction ? 'fal fa-plus' : action.icon"
                        :tooltip="action.tooltip" @click="() => openModal(action, 'product')"
                        :class="[uploadExcelButton && '!rounded-l-none !border-l-0', addServiceAction && '!rounded-r-none']" />
                    <Button v-if="addServiceAction" :style="addServiceAction.style" :label="ctrans('Service')" icon="fal fa-plus" :tooltip="addServiceAction.tooltip"
                        class="!rounded-l-none !border-l-0" @click="() => openModal(addServiceAction, 'service')" />
                </div>
            </div>
        </template>

        <template #button-add-product-to-warehouse-order="{ action }">
            <Button v-if="currentTab === 'transactions'" :style="action.style" :label="action.label" :icon="action.icon" :tooltip="action.tooltip"
                @click="() => _refComponents?.openModal(action)" />
        </template>

        <template #button-invoice-only="{ action }">
            <div class="relative">
                <Button :style="action.style" :label="action.label" :icon="action.icon" :loading="invoiceOnlyLoading"
                    @click="() => confirmInvoiceOnly(action)" :key="`ActionButton${action.label}${action.style}`"
                    :tooltip="action.tooltip" />
            </div>
        </template>

        <template #button-invoice-shipping-tbc="{ action }">
            <Button :style="action.style" :label="action.label" :icon="action.icon" :tooltip="action.tooltip"
                @click="() => isOpenModalInvoiceShippingTbc = true" />
        </template>

        <template #button-add-service="{ action }">
            <div class="contents">
                <Button v-if="!is_shop_external && !hasAddProductAction" :style="action.style" :label="action.label" :icon="action.icon" @click="() => openModal(action, 'service')"
                    :key="`ActionButton${action.label}${action.style}`" :tooltip="action.tooltip" />
            </div>
        </template>

        <template #button-cancel="{ action }">
            <div class="relative" v-if="!is_faire_order">
                <Button :style="action.style" :label="action.label" :icon="action.icon" :loading="cancelLoading"
                    @click="() => openCancelOrderModal(action)" :key="`ActionButton${action.label}${action.style}`"
                    :tooltip="action.tooltip" />
            </div>
            <div class="relative" v-else>
            </div>
        </template>

        <template #button-send-unpaid-to-warehouse="{ action }">
            <div class="relative">
                <Button :style="action.style" :label="action.label" :icon="action.icon" :loading="sendUnpaidLoading"
                    @click="() => openSendUnpaidModal(action)" :key="`ActionButton${action.label}${action.style}`"
                    :tooltip="action.tooltip" />
            </div>
        </template>




        <template #other>
            <div v-if="can_edit && !is_shop_external && currentTab === 'attachments'" class="flex">
                <Button @click="() => isModalUploadOpen = true" label="Attach"
                    icon="upload" />
            </div>
            <Button v-if="email_customer" :label="ctrans('Email customer')" icon="fal fa-envelope" type="tertiary" @click="openEmailCustomer" />
            <StaffTaskPanel v-if="staff_task" :model-type="staff_task.model_type" :model-id="staff_task.model_id" :joined="!!(staff_chat?.audiences?.length || staff_chat?.chats?.length)">
                <StaffChatContextButtons v-if="staff_chat" :context="staff_chat" vops joined />
            </StaffTaskPanel>
        </template>

        <template #button-replacement="{ action }">
            <Button @click="() => onCreateReplacement(action)" :label="ctrans('Replacement')" xsize="xs" type="secondary"
                icon="fal fa-plus" key="1" :disabled="replacementLoading" :loading="replacementLoading"
                v-tooltip="ctrans('Create replacement')" />
        </template>

        <!-- Button Wrapped: Edit -->
        <template #wrapped-0="{ action }">
            <ButtonWithLink
                type="tertiary"
                :tooltip="ctrans('Edit the order reference')"
                full
                :routeTarget="action.route"
            >
                <template #button_default="{ isLoadingVisit }">
                    <div class="flex items-center justify-between w-full gap-x-2">
                        <div class="w-fit">
                            <LoadingIcon v-if="isLoadingVisit" />
                            <FontAwesomeIcon v-else icon="fal fa-pencil" class="" fixed-width aria-hidden="true" />
                        </div>
                        <div class="w-full">{{ ctrans('Edit') }}</div>
                    </div>
                </template>
            </ButtonWithLink>
        </template>

        <template #wrapped-return="{ action }">
            <ButtonWithLink
                type="tertiary"
                full
                icon="fal fa-exchange"
                :label="ctrans('Create return')"
                v-tooltip="ctrans('Process the return if the product is sent back to the warehouse due to failed delivery or other reasons')"
                :routeTarget="action.route"
                @error="(e) => notify({ title: ctrans('Failed to create return'), text: e?.delivery_note || ctrans('Please try again later or contact administrator'), type: 'error' })"
            />
        </template>

        <template #wrapped-add-note="{ action }">
            <!-- Button: Add Notes -->
            <div class="w-full">
                <Popover v-if="can_edit && !notes?.note_list?.some(item => !!(item?.note?.trim()))">
                    <template #button="{ open }">
                        <Button icon="fal fa-sticky-note" type="tertiary" full :label="ctrans('Add notes')" />
                    </template>
                    <template #content="{ close: closed }">
                        <div class="w-[350px]">
                            <span class="text-xs px-1 my-2">{{ ctrans("Select type note") }} <span class="text-red-500">*</span>: </span>
                            <div class="">
                                <PureMultiselect v-model="noteToSubmit.selectedNote"
                                    @update:modelValue="() => errorNote = ''" :placeholder="ctrans('Select type note')"
                                    required
                                    :options="[{ label: 'Public note', value: 'public_notes' }, { label: 'Private note', value: 'internal_notes' }]"
                                    valueProp="value" />
                            </div>
                            <div class="mt-3">
                                <span class="text-xs px-1 my-2">{{ ctrans("Note") }} <span class="text-red-500">*</span>: </span>
                                <PureTextarea v-model="noteToSubmit.value" :placeholder="ctrans('Note')"
                                    @keydown.enter="() => noteToSubmit.selectedNote && onSubmitNote(closed)" />
                            </div>
                            <p v-if="errorNote" class="mt-2 text-sm text-red-600">
                                *{{ errorNote }}
                            </p>
                            <div class="flex justify-end mt-3">
                                <Button @click="() => onSubmitNote(closed)" :style="'save'"
                                    :loading="isLoadingButton === 'submitNote'" :disabled="!noteToSubmit.value || !noteToSubmit.selectedNote" label="Save"
                                    full />
                            </div>
                            <div v-if="isLoadingButton === 'submitNote'"
                                class="bg-white/50 absolute inset-0 flex place-content-center items-center">
                                <FontAwesomeIcon icon="fad fa-spinner-third" class="animate-spin text-5xl" fixed-width
                                    aria-hidden="true" />
                            </div>
                        </div>
                    </template>
                </Popover>
            </div>

            <div class="w-48 flex flex-col gap-2">
                <!-- Button: Undispatched -->
                <ModalConfirmationDelete v-if="props.data?.data?.state === 'dispatched' && routes.rollback_dispatch"
                    :routeDelete="routes.rollback_dispatch"
                    :title="ctrans('Are you sure you want to rollback the Order??')"
                    :description="ctrans('The state of the Order will go back to finalised state.')" isFullLoading
                    :noLabel="ctrans('Yes, rollback')" noIcon="far fa-undo-alt">
                    <template #default="{ changeModel, isLoadingdelete }">
                        <Button @click="changeModel"
                            type="negative"
                            :tooltip="ctrans('Rollback the dispatch')"
                            full
                        >
                            <div class="flex items-center justify-between w-full gap-x-2">
                                <div class="w-fit">
                                    <LoadingIcon v-if="isLoadingdelete" />
                                    <FontAwesomeIcon v-else icon="fas fa-undo" class="" fixed-width aria-hidden="true" />
                                </div>
                                <div class="w-full">{{ ctrans('Undispatch') }}</div>
                            </div>
                        </Button>
                    </template>
                </ModalConfirmationDelete>

                <!-- Button: Dispatch -->
                <Button v-if="routes.redispatch" @click="onRedispatch"
                    type="save"
                    :loading="isLoadingButton === 'redispatch'"
                    :tooltip="isCollection ? ctrans('Set the order as collected') : ctrans('Dispatch the order')"
                    :label="isCollection ? ctrans('Set as collected') : ctrans('Dispatch')"
                    icon="fal fa-truck"
                    full />

                <!-- Button: Proforma Invoice -->
                <Button
                    v-if="proforma_invoice && !props.box_stats?.invoices?.length && !(['dispatched', 'cancelled'].includes(props.data?.data?.state))"
                    @click="() => isOpenModalProforma = true" type="tertiary"
                    full
                >
                    <div class="flex items-center justify-between w-full gap-x-2">
                        <div class="w-fit">
                            <FontAwesomeIcon icon="fal fa-download" class="" fixed-width aria-hidden="true" />
                        </div>
                        <div class="w-full">{{ ctrans('Proforma Invoice') }}</div>
                    </div>
                </Button>

            </div>

            <!-- Button: Undo to basket -->
            <ModalConfirmationDelete
                v-if="can_edit && data?.data?.state === 'submitted'"
                :description="ctrans('This will move the order back to basket, allowing customer to edit the order again. Are you sure?')"
                :title="ctrans('Undo Order back to basket?')"
                :noLabel="ctrans('Yes, send back to basket')"
                noIcon="fal fa-undo-alt"
                class="w-full"
                :routeDelete="{
                    name: 'grp.models.order.send_back_to_basket',
                    parameters: {
                        order: data?.data.id
                    },
                    method: 'patch'
                }">
                <template #default="{ changeModel, isLoadingdelete }">
                    <Button
                        v-tooltip="ctrans('Set the Order back to basket')"
                        @click="changeModel"
                        type="negative"
                        full
                    >
                        <div class="flex items-center justify-between w-full gap-x-2">
                            <div class="w-fit">
                                <LoadingIcon v-if="isLoadingdelete" />
                                <FontAwesomeIcon v-else icon="fal fa-undo-alt" class="" fixed-width aria-hidden="true" />
                            </div>
                            <div class="w-full">{{ ctrans('Send back to basket') }}</div>
                        </div>
                    </Button>
                </template>
            </ModalConfirmationDelete>
        </template>

        <template #afterTitle2>
            <FontAwesomeIcon v-if="data?.data.is_premium_dispatch" v-tooltip="ctrans('Priority dispatch')"
                icon="fas fa-star" class="text-yellow-500 animate-bounce" fixed-width aria-hidden="true" />
            <FontAwesomeIcon v-if="data?.data.has_extra_packing" v-tooltip="ctrans('Extra packing')"
                icon="fas fa-box-heart" class="text-yellow-500 animate-bounce" fixed-width aria-hidden="true" />
            <FontAwesomeIcon v-if="data?.data.has_insurance" v-tooltip="ctrans('Insurance')" icon="fas fa-shield-alt"
                class="text-yellow-500" fixed-width aria-hidden="true" />
            <FontAwesomeIcon v-if="data?.data.has_gift_message" v-tooltip="ctrans('Gift message')" icon="fas fa-gift"
                class="text-yellow-500 animate-bounce" fixed-width aria-hidden="true" />

            <span v-if="data?.data.is_dropshipping"
                v-tooltip="ctrans('Dropshipping order, came in through a customer sales channel')"
                class="rounded bg-fuchsia-100 border border-fuchsia-300 px-1 text-xs font-semibold text-fuchsia-700 leading-tight">DS</span>
        </template>
    </PageHeading>

    <ProductionReviewBar v-if="production_review" :review="production_review" />

    <div v-if="aurora_notice" class="m-3 flex items-center gap-4 rounded-lg border-4 border-red-600 bg-red-50 p-4 text-red-800">
        <FontAwesomeIcon :icon="fadExclamationTriangle" class="text-4xl text-red-600" fixed-width aria-hidden="true" />
        <div>
            <div class="text-xl font-bold uppercase">{{ ctrans("Process in Aurora") }}</div>
            <div class="text-base">{{ aurora_notice }}</div>
        </div>
    </div>

    <!-- Section: Pallet Warning -->
    <div v-if="alert?.status" class="p-2 pb-0">
        <AlertMessage :alert />
    </div>

    <!-- Section: API order held for payment -->
    <div v-if="pageHead.api_order?.held_unpaid" class="mx-2 mt-2 rounded-md border border-orange-300 bg-orange-50 px-3 py-2 text-sm text-orange-800">
        <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mr-1" fixed-width aria-hidden="true" />
        {{ pageHead.api_order.held_message }}
    </div>

    <!-- Section: Box Note -->
    <div class="relative">
        <Transition name="headlessui">
            <div xv-if="notes?.note_list?.some(item => !!(item?.note?.trim()))"
                class="p-2 grid grid-cols-2 sm:grid-cols-5 gap-y-2 gap-x-2 h-fit lg:max-h-64 w-full lg:justify-center border-b border-gray-300">
                <BoxNote v-for="(note, index) in notes.note_list" :key="index + note.label" :noteData="note"
                    :updateRoute="routes.updateOrderRoute" />
            </div>
        </Transition>
    </div>

    <PreOrderPanel v-if="pre_order" :pre_order :canEdit="pre_order.can_manage" />
    <div v-if="e_invoice_dic_missing" class="border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        {{ ctrans("This Slovak business customer has no DIČ, so its invoice cannot go out as an e-invoice. Add the DIČ before invoicing, the e-invoice must be sent the same day.") }}
        <Link :href="route(e_invoice_dic_missing.name, e_invoice_dic_missing.parameters)" class="ml-1 font-semibold underline">{{ ctrans("Add DIČ") }}</Link>
    </div>
    <div v-if="split_pre_order" class="border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        {{ ctrans("The pre-order items of this order were split into order :reference, sent when they arrive.", { reference: split_pre_order.reference }) }}
    </div>

    <div v-if="isCollection && !['dispatched', 'cancelled'].includes(props.data?.data?.state || '')"
        class="flex items-center gap-2 border-b border-pink-300 bg-pink-50 px-4 py-2 text-sm font-semibold text-pink-800">
        <FontAwesomeIcon icon="fal fa-map-marker-alt" fixed-width aria-hidden="true" />
        {{ ctrans("For collection: the customer collects this order at the warehouse. Do not dispatch it.") }}
    </div>

    <!-- Section: Timeline -->
    <div v-if="props.data?.data?.state != 'in_process' && currentTab != 'products'"
        class="mt-4 sm:mt-0 border-b border-gray-200 pb-2">
        <TimelineResponsive v-if="timelines" :options="timelines" :state="props.data?.data?.state" :slidesPerView="6"
            formatTime="EEE, do MMM yy, HH:mm" />
    </div>

    <div v-if="currentTab != 'products'"
        class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 border-b border-gray-200">
        <!-- start: Order Section -->
        <BoxStatPallet class="min-w-0 py-2 px-3" icon="fal fa-user">
            <div class="text-xs md:text-sm">
                <div class="font-semibold xmb-2 text-base">
                    {{ ctrans("Order") }}
                    <span v-if="salesChannel" v-tooltip="ctrans('This order is from :salesChannel', { salesChannel: salesChannel.name})" class="font-normal text-sm opacity-70">({{ salesChannel.name }} <FontAwesomeIcon :icon="salesChannel.icon" class="" fixed-width aria-hidden="true" />)</span>
                </div>

                <div class="space-y-1 pl-1">

                    <!-- Field: Client -->
                    <div v-if="box_stats?.customer_client" class="pl-1 xpb-2 flex items-center w-full gap-x-2">
                        <div v-tooltip="ctrans('Customer client')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-parachute-box" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </div>
                        <Link as="a" v-tooltip="ctrans('Customer client')"
                            :href="box_stats?.customer_client?.route?.name ? route(box_stats?.customer_client.route.name, box_stats?.customer_client.route.parameters) : '#'"
                            class="text-sm text-gray-500 cursor-pointer secondaryLink">
                            {{ box_stats?.customer_client.contact_name }}
                        </Link>
                        <CopyButton :text="box_stats?.customer_client.contact_name" />
                    </div>


                    <!-- Field: Reference Number -->
                    <div v-if="box_stats?.customer.reference || box_stats?.customer.name"
                        class="pl-1 flex items-center w-full gap-x-2">
                        <div v-tooltip="ctrans('Customer')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-user" class="text-gray-400" fixed-width aria-hidden="true" />
                        </div>
                        <Link as="a"
                            :href="box_stats?.customer?.route?.name ? route(box_stats?.customer.route.name, box_stats?.customer.route.parameters) : '#'"
                            class="text-sm text-gray-500 cursor-pointer primaryLink">
                            {{ box_stats?.customer.name }} (#{{ box_stats?.customer.reference }})
                        </Link>
                        <CopyButton :text="box_stats?.customer.name" />
                    </div>


                    <!-- Field: Contact name -->
                    <dl v-if="box_stats?.customer.contact_name" class="pl-1 flex items-center w-full gap-x-2">
                        <dt v-tooltip="ctrans('Contact name')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-id-card-alt" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <dd class="text-sm text-gray-500">{{ box_stats?.customer.contact_name }}</dd>
                        <CopyButton :text="box_stats?.customer.contact_name" />
                    </dl>

                    <!-- Field: Company name -->
                    <dl v-if="box_stats?.customer.company_name && box_stats?.customer.company_name != box_stats?.customer.name"
                        class="pl-1 flex items-center w-full gap-x-2">
                        <dt v-tooltip="ctrans('Company name')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-building" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <dd class="text-sm text-gray-500">{{ box_stats?.customer.company_name }}</dd>
                        <CopyButton :text="box_stats?.customer.company_name" />
                    </dl>

                    <!-- Field: Email -->
                    <dl v-if="box_stats?.customer.email" class="pl-1 flex items-center w-full gap-x-2">
                        <dt v-tooltip="ctrans('Customer email')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-envelope" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <a :href="`mailto:${box_stats?.customer.email}`" v-tooltip="'Click to send email'"
                            class="text-sm text-gray-500 hover:text-gray-700 truncate">{{
                                box_stats?.customer.email
                            }}</a>
                        <CopyButton :text="box_stats?.customer.email" />
                    </dl>

                    <!-- Field: Phone -->
                    <dl v-if="box_stats?.customer.phone" class="pl-1 flex items-center w-full gap-x-2">
                        <dt v-tooltip="ctrans('Customer phone')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-phone" class="text-gray-400" fixed-width aria-hidden="true" />
                        </dt>
                        <a :href="`tel:${box_stats?.customer.phone}`" v-tooltip="'Click to make a phone call'"
                            class="text-sm text-gray-500 hover:text-gray-700">{{ box_stats?.customer.phone }}</a>
                        <CopyButton :text="box_stats?.customer.phone" />
                    </dl>

                    <!-- Field: Billing Address -->
                    <dl v-if="box_stats?.customer?.addresses?.billing?.formatted_address !== box_stats?.customer?.addresses?.delivery?.formatted_address"
                        class="pl-1 flex items-start w-full flex-none gap-x-2">
                        <dt v-tooltip="ctrans('Billing address')" class="flex-none pt-2">
                            <FontAwesomeIcon icon="fal fa-dollar-sign" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <dd class="flex-1 text-gray-500 text-xs relative px-2.5 py-2 ring-1 rounded min-w-52"
                            :class="is_forbidden_billing ? 'bg-red-50 ring-red-300' : 'ring-gray-300'"
                        >
                            <div v-html="box_stats?.customer.addresses.billing.formatted_address"></div>
                            <div v-if="is_forbidden_billing" v-tooltip="ctrans('This billing address was banned (listed in Shop settings)')" class="absolute top-2 right-2">
                                <FontAwesomeIcon icon='fal fa-exclamation-triangle' class='text-red-500' fixed-width aria-hidden='true' />
                            </div>
                            <div v-if="!props.readonly && props.data?.data?.state !== 'dispatched' && billing_address_update_route && !isEditLocked"
                                @click="() => isModalBillingAddress = true"
                                class="w-fit pr-4 cursor-pointer underline text-gray-500 hover:text-blue-700 whitespace-nowrap">
                                <span>{{ ctrans("Edit") }}</span>
                            </div>
                        </dd>
                    </dl>

                    <!-- Collection Toggle -->
                    <div v-if="isChargeEditable && !is_shop_external && (isCollection || props.delivery_address_management.addresses.shop_collection_address_id)"
                        class="!mt-2 pl-1 flex items w-full flex-none gap-x-2 items-center">
                        <FontAwesomeIcon icon='fal fa-map-marker-alt' class='text-gray-400' fixed-width
                            aria-hidden='true' />
                        <ToggleSwitch v-model="isCollection" @change="updateCollection" :disabled="isEditLocked" />
                        <span class="text-sm text-gray-500">{{ ctrans("For collection") }}</span>
                    </div>

                    <div class="pl-1 pb-2 flex items-start w-full gap-x-2" v-if="box_stats?.customer?.tax_number?.number">
                        <FontAwesomeIcon :icon="faReceipt" class='text-gray-400 pt-1' fixed-width aria-hidden='true' v-tooltip="ctrans('Tax Number')"/>
                        <span class="text-sm text-gray-500 grid grid-cols-1">
                            <span>
                                {{ box_stats?.customer?.tax_number?.number }}
                            </span>
                            <span v-if="route_recalculate_vat.showButton && !isEditLocked" class='text-xs hover:text-gray-700 cursor-pointer' @click="recalculateVat()">
                                <span v-if="!isLoadingRecalculateVat">
                                    ({{ ctrans('Click here to re-calculate VAT Charge') }})
                                </span>
                                <span v-else>
                                    ({{ ctrans('Re-calculating') }})
                                    <LoadingIcon/>
                                </span>
                            </span>
                        </span>
                    </div>

                    <div class="pl-1.5">
                        <div v-if="isCollection" class="w-full">
                            <span class="block mb-1">{{ ctrans("Collection by:") }}</span>
                            <div class="flex space-x-4">
                                <label class="inline-flex items-center">
                                    <input type="radio" value="myself" v-model="collectionBy" :disabled="isEditLocked"
                                        @change="updateCollectionType" class="form-radio" />
                                    <span class="ml-2">{{ ctrans("My Self") }}</span>
                                </label>
                                <label class="inline-flex items-center">
                                    <input type="radio" value="thirdParty" v-model="collectionBy" :disabled="isEditLocked"
                                        @change="updateCollectionType" class="form-radio" />
                                    <span class="ml-2">{{ ctrans("Third Party") }}</span>
                                </label>
                            </div>

                            <div v-if="collectionBy === 'thirdParty'" class="mt-3">
                                <textarea v-model="textValue" @blur="updateCollectionNotes" rows="5" :readonly="isEditLocked"
                                    class="w-full border border-gray-300 rounded-md p-2"
                                    placeholder="Type additional notes..."></textarea>
                            </div>
                        </div>

                        <!-- Field: Recipient (only when it differs from the customer) -->
                        <dl v-if="!isCollection && isRecipientDifferentFromCustomer" class="mt-2 flex items-center w-full gap-x-2">
                            <dt v-tooltip="ctrans('Recipient on delivery label')" class="flex-none">
                                <FontAwesomeIcon icon="fal fa-id-card-alt" class="text-gray-400" fixed-width aria-hidden="true" />
                            </dt>
                            <dd class="text-sm text-gray-500">
                                {{ box_stats?.recipient?.contact_name || '-' }}
                                <span v-if="box_stats?.recipient?.company_name">({{ box_stats?.recipient?.company_name }})</span>
                            </dd>
                            <CopyButton :text="[box_stats?.recipient?.contact_name, box_stats?.recipient?.company_name].filter(Boolean).join(', ')" />
                        </dl>

                        <!-- Field: Shipping Address -->
                        <dl v-if="box_stats?.customer?.addresses?.delivery?.formatted_address !== box_stats?.customer?.addresses?.billing?.formatted_address && !isCollection"
                            class="mt-2 pt-1 flex items-start w-full flex-none gap-x-2">
                            <dt v-tooltip="ctrans('Shipping address')" class="flex-none pt-2">
                                <FontAwesomeIcon icon="fal fa-shipping-fast" class="text-gray-400" fixed-width
                                    aria-hidden="true" />
                            </dt>
                            <dd class="flex-1 text-gray-500 text-xs relative px-2.5 py-2 border rounded min-w-52"
                                :class="is_forbidden_delivery ? 'border-red-500 bg-red-50' : 'ring-gray-300'"
                            >
                                <div v-if="is_forbidden_delivery" v-tooltip="ctrans('Delivery to this address was banned (listed in Shop settings)') + ' ' + (state === 'creating' ? ctrans('You can submit the order anyway') : '')" class="absolute top-2 right-2">
                                    <FontAwesomeIcon icon='fal fa-exclamation-triangle' class='text-red-500' fixed-width aria-hidden='true' />
                                </div>
                                <div v-html="box_stats?.customer.addresses.delivery.formatted_address"></div>
                                <div v-if="!props.readonly && props.data?.data?.state !== 'dispatched' && !isEditLocked"
                                    @click="() => isModalAddress = true"
                                    class="whitespace-nowrap select-none text-gray-500 hover:text-gray-700 underline cursor-pointer">
                                    <span>{{ ctrans("Edit") }}</span>
                                </div>
                            </dd>
                        </dl>

                        <!-- Field: Shipping Address && Billing Address -->
                        <dl v-if="box_stats?.customer?.addresses?.delivery?.formatted_address === box_stats?.customer?.addresses?.billing?.formatted_address && !isCollection"
                            class="mt-2 flex items-start w-full flex-none gap-x-2">
                            <dt v-tooltip="ctrans('Shipping address and Billing address')"
                                class="flex-none flex flex-col gap-y-2 pt-2">
                                <FontAwesomeIcon icon="fal fa-shipping-fast" class="text-gray-400" fixed-width
                                    aria-hidden="true" />
                                <FontAwesomeIcon icon="fal fa-dollar-sign" class="text-gray-400" fixed-width
                                    aria-hidden="true" />
                            </dt>
                            <dd
                                class="flex-1 text-gray-500 text-xs relative px-2.5 py-2 ring-1 ring-gray-300 rounded bg-gray-50">
                                <div v-html="box_stats?.customer?.addresses?.delivery?.formatted_address"></div>
                                <div v-if="!props.readonly && props.data?.data?.state !== 'dispatched' && !isEditLocked" class="flex gap-x-3">
                                    <div @click="() => isModalAddress = true"
                                        class="whitespace-nowrap select-none text-gray-500 hover:text-gray-700 underline cursor-pointer">
                                        <span>{{ ctrans("Edit") }}</span>
                                    </div>
                                    <div v-if="billing_address_update_route" @click="() => isModalBillingAddress = true"
                                        class="whitespace-nowrap select-none text-gray-500 hover:text-gray-700 underline cursor-pointer">
                                        <span>{{ ctrans("Edit billing address") }}</span>
                                    </div>
                                </div>
                            </dd>
                            <CopyButton
                                :text="box_stats?.customer?.addresses?.delivery?.formatted_address?.replace(/<[^>]*>/g, '')" />
                        </dl>
                        <div v-if="!isCollection && delivery_address_management?.addresses?.earlier_delivery_address"
                            class="mt-2 ml-7 text-xs text-yellow-800 bg-yellow-50 border border-yellow-300 rounded px-2.5 py-2">
                            <template v-if="delivery_address_management.addresses.earlier_delivery_address.confirmed">
                                {{ ctrans("The customer confirmed this delivery address. Their last order (:reference) went to:", { reference: delivery_address_management.addresses.earlier_delivery_address.previous_order_reference }) }}
                            </template>
                            <template v-else>
                                {{ ctrans("This customer's last order (:reference) went to a different address:", { reference: delivery_address_management.addresses.earlier_delivery_address.previous_order_reference }) }}
                            </template>
                            <div class="mt-1" v-html="delivery_address_management.addresses.earlier_delivery_address.previous_address"></div>
                            <div v-if="!delivery_address_management.addresses.earlier_delivery_address.confirmed" class="mt-1">{{ ctrans("Check with the customer before this order is picked.") }}</div>
                        </div>

                        <OrderPackagingInserts v-if="packaging_inserts" :data="packaging_inserts" />
                    </div>

                </div>
            </div>
        </BoxStatPallet>
        <!-- end: Order Section -->

        <!-- Box: Payment/Invoices/Delivery Notes  -->
        <BoxStatPallet class="min-w-0 py-2 px-3 border-t border-gray-300 max-md:order-2 md:border-t-0 md:border-l" icon="fal fa-user">
            <div class="text-xs md:text-sm">
                <div class="">
                    <div v-if="is_shop_external" class="font-semibold xmb-2 text-base">
                        {{ ctrans("Delivery") }}
                        <span v-if="salesChannel" v-tooltip="ctrans('This order is from :salesChannel', { salesChannel: salesChannel.name})" class="font-normal text-sm opacity-70">({{ salesChannel.name }} <FontAwesomeIcon :icon="salesChannel.icon" class="" fixed-width aria-hidden="true" />)</span>
                    </div>

                    <!-- Toggle: Shipping External -->
                    <div v-if="props.data?.data?.state !== 'dispatched' && !isCollection && is_shop_external"
                        class="!mt-2 pl-1 flex items w-full flex-none gap-x-2 items-center">
                        <FontAwesomeIcon icon='fal fa-truck' class='text-gray-400' fixed-width aria-hidden='true' />
                        <Toggle
                            v-model="isShippingExternal"
                            :disabled="isEditLocked"
                            @update:modelValue="updateShippingExternal"
                        />
                        <span class="text-sm text-gray-500">{{ external_shop?.external_shipping_label }}</span>
                    </div>

                    <!-- Field: Billing -->
                    <dl v-if="!is_shop_external" class="mt-2 relative flex items-start w-full flex-none gap-x-1 py-1">
                        <!-- <dt class="flex-none pt-0.5 pl-1">
                            <FontAwesomeIcon icon="fal fa-dollar-sign" fixed-width aria-hidden="true"
                                class="text-gray-500" />
                        </dt> -->

                        <div v-if="data.data?.state === 'cancelled'" class="">
                            <div class="text-yellow-600 border-yellow-500 bg-yellow-200 border rounded-md px-3 py-2">
                                <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="" fixed-width
                                    aria-hidden="true" />
                                {{ ctrans("Order cancelled, payments returned to balance") }}

                                <div v-if="data.data?.cancellation?.label || data.data?.cancellation?.notes"
                                    class="mt-1 pt-1 border-t border-yellow-500/50 text-sm">
                                    <span class="font-medium">{{ ctrans("Reason") }}:</span>
                                    <span v-if="data.data?.cancellation?.label">{{ data.data.cancellation.label }}</span>
                                    <span v-if="data.data?.cancellation?.notes" class="italic">
                                        {{ data.data.cancellation.notes }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-else-if="data.data?.state !== 'creating' && box_stats.products.payment.pay_status != 'no_need' && (Number(box_stats.products.payment.total_amount) > 0 || Number(box_stats.products.excesses_payment?.amount) > 0)"
                            class="w-full">
                            <!-- Section: pay with balance (if order Submit without paid) -->
                            <div class="w-full rounded-md shadow pxb-2 isolate border max-md:rounded-none max-md:border-0 max-md:shadow-none" :class="[
                                Number(box_stats.products.payment.pay_amount) <= 0 ? 'border-green-300' : isOrderAmountsProvisional ? 'border-gray-300' : 'border-red-500',
                            ]">
                                <NeedToPayV2 :totalAmount="box_stats.products.payment.total_amount"
                                    :paidAmount="box_stats.products.payment.paid_amount"
                                    :payAmount="box_stats.products.payment.pay_amount"
                                    :writeOff="box_stats.products.payment.write_off"
                                    :balance="box_stats?.customer?.balance" :payments="payments_data"
                                    :currencyCode="currency.code" :toBePaidBy="data?.data?.to_be_paid_by"
                                    :order="data?.data" :handleTabUpdate="handleTabUpdate"
                                    :canPay="can_pay"
                                    :provisional="isOrderAmountsProvisional">
                                    <template #default>
                                    </template>
                                </NeedToPayV2>

                                <div v-if="box_stats.products.not_picked?.amount > 0"
                                    class="mt-2 pt-2 border-t-2 border-yellow-500 text-xs text-yellow-700 px-2.5 pb-2">
                                    <div class="flex justify-between">
                                        <span>{{ ctrans("Marked out of stock so far") }}</span>
                                        <strong>{{ locale.currencyFormat(currency.code, Number(box_stats.products.not_picked.amount)) }}</strong>
                                    </div>
                                    <div v-if="box_stats.products.not_picked.expected_return > 0" class="flex justify-between">
                                        <span>{{ ctrans("Expected back to balance when picking finishes") }}</span>
                                        <strong>{{ locale.currencyFormat(currency.code, Number(box_stats.products.not_picked.expected_return)) }}</strong>
                                    </div>
                                </div>



                                <!-- <div v-if="
                                    box_stats.products.payment.pay_amount > 0
                                    && box_stats.products.payment.pay_amount <= box_stats?.customer?.balance
                                    && props.data?.data?.state === 'submitted'
                                " class="-ml-2 text-xs py-2 border border-yellow-500 bg-yellow-200 rounded pl-4 pr-2">
                                    <div class="text-yellow-700">
                                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="" fixed-width aria-hidden="true" />
                                        {{ ctrans("Order :xorder is not paid yet", { xorder: data?.data?.reference }) }}
                                    </div>
                                    <div class="mt-2 whitespace-nowrap text-xs xtext-center">{{ ctrans("Customer balance") }}: <span class="font-bold text-xs">{{ locale.currencyFormat(currency.code, Number(box_stats?.customer?.balance)) }}</span></div>
                                    <div class="mt-1">
                                        <Button @click="() => onPayWithBalance()" :label="ctrans('Pay :xbalance with balance', { xbalance: locale.currencyFormat(currency.code, Number(box_stats.products.payment.pay_amount)) })" size="xxs" type="secondary" :loading="isLoadingPayWithBalance" />
                                    </div>

                                    <div v-if="isLoadingPayWithBalance" class="z-10 absolute inset-0 bg-black/50 flex items-center justify-center text-white text-3xl rounded">
                                        <LoadingIcon />
                                    </div>
                                </div> -->

                                <!-- Pay: Refund -->
                                <div v-if="false && box_stats.products.payment.pay_amount < 0 && !(props.data?.data?.state === 'creating' || props.data?.data?.state === 'cancelled')"
                                    class="pt-1 border-t border-green-300 text-xxs">
                                    <Button @click="() => onClickPayRefund()" :label="ctrans('Refund money')"
                                        type="secondary" size="xxs" />
                                </div>


                                <div v-if="can_pay && Number(box_stats.products.payment.pay_amount) > 0"
                                    class="my-2 xpt-2 xborder-t border-gray-300 text-xxs">
                                    <div v-if="isOrderAmountsProvisional" class="mb-1.5 px-2.5 text-center text-xs text-yellow-700">
                                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" fixed-width aria-hidden="true" />
                                        {{ ctrans("Total can change if items go out of stock or are changed during picking") }}
                                    </div>
                                    <div v-if="data?.data?.to_be_paid_by?.value"
                                        class="mx-auto w-fit flex items-center">
                                        <Button @click.prevent="() => onClickPayInvoice(data?.data?.to_be_paid_by?.id)"
                                            xtype="secondary"
                                            :label="ctrans('Mark :toBePaidBy as received', { toBePaidBy: labelToBePaid(data?.data?.to_be_paid_by?.value) })"
                                            size="sm" class="rounded-r-none !border-r-0" />
                                        <Button @click.prevent="() => onClickPayInvoice()" xtype="secondary"
                                            icon="far fa-ellipsis-v" xlabel="ctrans('Pay with other')" size="sm"
                                            class="rounded-l-none !border-l-0" />
                                    </div>
                                    <div v-else class="mx-auto w-fit flex items-center">
                                        <Button @click.prevent="() => onClickPayInvoice()" xtype="secondary"
                                            xicon="far fa-ellipsis-v" :label="ctrans('Pay')" size="sm"
                                            xclass="rounded-l-none !border-l-0" />
                                    </div>
                                    <div v-if="routes.change_to_cash_on_delivery" class="mx-auto mt-2 w-fit">
                                        <Button @click.prevent="confirmChangeToCashOnDelivery" type="tertiary" size="xs"
                                            :label="ctrans('Change to cash on delivery')"
                                            :loading="changeToCashOnDeliveryLoading">
                                            <template #icon>
                                                <FontAwesomeIcon :icon="faHandHoldingUsd" class="text-gray-500" fixed-width aria-hidden="true" />
                                            </template>
                                        </Button>
                                    </div>
                                </div>

                                <!-- Pay: excesses balance -->
                                <div v-if="box_stats.products.excesses_payment?.amount > 0"
                                    class="mt-2 pt-2 border-t-2 border-yellow-500 text-xs">
                                    <p class="text-yellow-600 mb-1 flex justify-between">
                                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="opacity-70"
                                            fixed-width aria-hidden="true" />
                                        <span class="">
                                            {{ ctrans("The order is overpaid") }}:
                                            <strong>{{ locale.currencyFormat(currency.code,
                                                Number(box_stats.products.excesses_payment?.amount)) }}</strong>
                                        </span>
                                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="opacity-70"
                                            fixed-width aria-hidden="true" />
                                    </p>

                                    <ButtonWithLink
                                        v-if="can_pay && box_stats.products.excesses_payment?.route_to_add_balance?.name"
                                        :routeTarget="box_stats.products.excesses_payment?.route_to_add_balance"
                                        :label="ctrans('Move :cus_balance to customer balance', { cus_balance: locale.currencyFormat(currency.code, Math.abs(Number(box_stats.products.excesses_payment?.amount))) })"
                                        size="xs" type="primary" full
                                        @error="(e) => {
                                            notify({
                                                title: ctrans('Something went wrong'),
                                                text: e.message || ctrans('Please try again later or contact administrator.'),
                                                type: 'error',
                                            })
                                        }"
                                    />
                                </div>
                            </div>
                        </div>

                        <div v-else-if="basket_customer_balance !== null && basket_customer_balance !== undefined"
                            class="w-full rounded-md border px-4 py-3 text-center"
                            :class="Number(basket_customer_balance) > 0 ? 'border-green-400 bg-green-50 text-green-800' : 'border-gray-200 text-gray-600'">
                            <div class="text-sm">{{ ctrans("Customer balance") }}</div>
                            <div class="text-2xl font-bold tabular-nums">{{ locale.currencyFormat(currency.code, Number(basket_customer_balance)) }}</div>
                            <div v-if="Number(basket_customer_balance) > 0" class="mt-1 text-xs">{{ ctrans("Used first when this order is paid, charge only the rest") }}</div>
                        </div>
                    </dl>

                    <p v-if="box_stats.products.excess_refund" class="mt-1 px-1 text-xs text-gray-600"
                        :class="{ 'text-amber-600': box_stats.products.excess_refund.state === 'failed' }">
                        <template v-if="['pending', 'unknown'].includes(box_stats.products.excess_refund.state)">
                            {{ ctrans('Refund to card not confirmed: check it in Checkout.com before refunding again') }}
                        </template>
                        <template v-else-if="box_stats.products.excess_refund.state === 'failed'">
                            {{ ctrans('Refund failed: :reason, kept as credit', { reason: box_stats.products.excess_refund.reason }) }}
                        </template>
                        <template v-else-if="box_stats.products.excess_refund.state === 'refunded' && box_stats.products.excess_refund.source === 'staff'">{{ ctrans('Refunded to card (chosen when cancelling)') }}</template>
                        <template v-else-if="box_stats.products.excess_refund.state === 'refunded' && box_stats.products.excess_refund.source === 'customer'">{{ ctrans('Refunded to card (customer setting)') }}</template>
                        <template v-else-if="box_stats.products.excess_refund.state === 'refunded'">{{ ctrans('Refunded to card (shop setting)') }}</template>
                        <template v-else-if="box_stats.products.excess_refund.source === 'customer'">{{ ctrans('Kept as credit (customer setting)') }}</template>
                        <template v-else>{{ ctrans('Kept as credit (shop setting)') }}</template>
                    </p>


                    <!-- Section: Delivery Notes -->
                    <div v-if="box_stats?.delivery_notes?.length"
                        class="mt-4 bg-white border-t border-gray-200 pt-4 md:border md:rounded-lg md:p-4 md:shadow-sm">
                        <!-- Section Title -->
                        <div class="flex items-center gap-2 border-b border-gray-200 pb-2 mb-3">
                            <div class="text-sm font-semibold text-gray-800">
                                {{ ctrans('Delivery Notes') }}
                            </div>
                        </div>

                        <!-- Delivery Note Items -->
                        <div v-for="(note, index) in box_stats?.delivery_notes" :key="index"
                            class="mb-3 pb-3 border-b border-dashed last:border-0 last:mb-0 last:pb-0">

                            <div class="flex items-center gap-2 text-sm text-gray-700 mb-1">
                                <FontAwesomeIcon :icon="faTruck"
                                    :class="note.type === 'replacement' ? 'text-red-500' : 'text-blue-500'"
                                    fixed-width />
                                <Link :href="generateRouteDeliveryNote(note?.slug)" class="secondaryLink">{{
                                    note?.reference
                                }}
                                </Link>
                                <a :href="route('grp.pdfs.packing-lists', { deliveryNote: note?.slug })" target="_blank" rel="noopener noreferrer"
                                    class="text-gray-400 hover:text-gray-700" v-tooltip="ctrans('Packing list')">
                                    <FontAwesomeIcon :icon="faFilePdf" class="text-red-500" fixed-width aria-hidden="true" />
                                </a>
                                <span class="ml-auto text-xs px-2 py-0.5 bg-gray-100 text-gray-600 rounded">
                                    {{ ctrans(note?.state_icon?.tooltip) }}
                                    <Icon :data="note?.state_icon" />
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
                                                    class="secondaryLink" v-tooltip="ctrans('Click to track shipment')">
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
                                        <div v-if="shipment.delivered_at" class="text-green-600">
                                            {{ ctrans('Delivered :date', { date: useFormatTime(shipment.delivered_at, { formatTime: 'short-datetime' }) }) }}
                                        </div>
                                    </li>
                                </ul>
                            </div>

                            <!-- Button: Get shipment from Faire/Tiktok -->
                            <div
                                v-if="note.shipments_routes?.can_work !== false && getShipmentFromPlatform(note) && ['packed', 'finalised', 'dispatched'].includes(note.state) && note.is_shipping_by_external && !note?.shipments?.length"
                                class="flex items-center gap-2 text-sm mb-1"
                            >

                                <ButtonWithLink
                                    :label="getShipmentFromPlatform(note)?.label"
                                    method="post"
                                    :url="(route(getShipmentFromPlatform(note)?.routeShipment?.name, getShipmentFromPlatform(note)?.routeShipment?.parameters) as string)"
                                    icon="fas fa-plus"
                                    size="xs"
                                    type="dashed"
                                    :bindToLink="{
                                        only: ['pageHead']
                                    }"
                                />
                            </div>

                            <!-- Section: Parcels -->
                            <div class="flex gap-x-1 py-0.5">
                                <FontAwesomeIcon v-tooltip="ctrans('Parcels')" icon='fas fa-cubes' class='text-base mt-1 text-gray-400 mr-1.5' fixed-width aria-hidden='true' />
                                <div class=" group w-full pl-px">
                                    <div class="leading-4 xtext-base flex justify-between w-full py-1">
                                        <div class="text-gray-500">{{ ctrans("Parcels") }} ({{ note?.parcels?.length ?? 0 }})</div>
                                    </div>

                                    <ul v-if="note?.parcels?.length" class="list-disc pl-4 ">
                                        <li v-for="(parcel, parcelIdx) in note?.parcels" :key="parcelIdx"
                                            class="tabular-nums">
                                            <span class="truncate">
                                                {{ parcel.weight ? `${parcel.weight} kg` : ctrans('not weighed') }}
                                            </span>

                                            <span class="text-gray-500 truncate">
                                                ({{ parcel.dimensions?.[0] }}x{{
                                                parcel.dimensions?.[1]
                                                }}x{{ parcel.dimensions?.[2] }}
                                                cm)
                                            </span>
                                            <span v-if="parcel.boxes" class="text-gray-500">
                                                · {{ ctrans(':count boxes', { count: parcel.boxes }) }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <dl v-if="['packed', 'finalised', 'dispatched'].includes(note?.state) && !note.is_shipping_by_external && note.shipments"
                                class="flex items-xcenter w-full pr-3 flex-none gap-x-1.5">
                                <dt class="flex-none mt-1">
                                    <FontAwesomeIcon v-tooltip="ctrans('Shipment')" icon="fal fa-shipping-fast" fixed-width aria-hidden="true" class="text-gray-500" />
                                </dt>
                                <dd class="text-gray-500 w-full">
                                    <ShipmentSection
                                        :shipping_fields="note.shipping_fields"
                                        :shipping_fields_update_route="note.shipping_fields_update_route"
                                        :shipments="note.shipments"
                                        :shipments_routes="note.shipments_routes"
                                        :shipper_directive="note.shipper_directive"
                                        :address="note.shipping_fields.address"
                                        :currencyCode="box_stats?.currency?.data.code"
                                        :external_shop="box_stats?.external_shop"
                                    />
                                </dd>
                            </dl>

                            <div v-if="['packed', 'finalised', 'dispatched'].includes(note?.state) && !note.is_shipping_by_external && note.shipments" class="pl-6 mt-1">
                                <CustomsExportLink :customsExport="note.customs_export" />
                            </div>

                            <!--                            <div v-else class="mt-1 text-xs italic text-gray-400">
                                {{ ctrans('No shipments') }}
                            </div>-->
                        </div>
                    </div>



                    <!-- Field: number of order -->
                    <!-- <dl class="mt-1 flex items-center w-full flex-none gap-x-1.5">
                        <dt zv-tooltip="ctrans('Weight')" class="flex-none pl-1">
                            <FontAwesomeIcon icon="fal fa-sort-numeric-down" fixed-width aria-hidden="true" class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500" v-tooltip="box_stats?.order_properties?.customer_order_ordinal_tooltip ?? ctrans('Customer order number')">
                            {{ box_stats?.order_properties?.customer_order_ordinal || 0 }}
                        </dd>
                    </dl> -->


                    <!-- Field: Invoices -->
                    <div v-if="props.box_stats?.invoices?.length"
                        class="pl-1 mt-1 flex items-start w-full flex-none justify-between gap-x-1">
                        <div v-tooltip="ctrans('Invoices')" class="flex-none mt-1">
                            <FontAwesomeIcon icon="fal fa-file-invoice-dollar" fixed-width aria-hidden="true"
                                class="text-gray-500" />
                        </div>

                        <ul class="w-full list-inside list-disc">
                            <li v-for="(invoice, index) in box_stats?.invoices" :key="index"
                                class="flex justify-between">
                                <div class="flex items-center gap-3 gap-x-1.5  cursor-pointer">
                                    <Link :href="route(invoice?.routes?.show?.name, invoice?.routes?.show.parameters)"
                                        class="text-gray-500 secondaryLink" v-tooltip="invoice?.type_label">
                                        {{ invoice?.reference }}
                                    </Link>
                                    <FontAwesomeIcon v-if="invoice?.in_process" icon="fal fa-seedling" fixed-width
                                        aria-hidden="true" class="text-green-500" v-tooltip="ctrans('In Process')" />

                                </div>

                                <a v-if="invoice?.routes?.download?.name"
                                    :href="route(invoice?.routes?.download?.name, invoice?.routes?.download.parameters)"
                                    as="a" target="_blank"
                                    class="flex items-center text-gray-400 hover:text-orange-600">
                                    <FontAwesomeIcon :icon="faFilePdf" class="text-red-500" fixed-width aria-hidden="true" />
                                </a>
                            </li>
                        </ul>
                    </div>





                </div>
            </div>
        </BoxStatPallet>

        <!-- Box: Order summary -->
        <BoxStatPallet class="min-w-0 pb-4 border-t border-gray-300 max-md:order-1 md:col-span-2 lg:col-span-1 lg:border-t-0 lg:border-l">
            <div class="text-xs md:text-sm">
                <div class="pt-2 px-3 flex justify-between items-center">
                    <div class="font-semibold xmb-2 text-base">
                        {{ ctrans("Summary") }}
                    </div>

                    <div class="flex flex-col sm:flex-row items-center gap-2">
                        <div v-if="props.box_stats?.voucher"
                            class="flex items-center gap-x-1.5 rounded bg-[--app-accent-soft] px-2 py-1 text-xs text-[--app-accent-strong]">
                            <span class="font-medium uppercase">{{ ctrans("Voucher") }}: {{ props.box_stats.voucher.voucher_code }}</span>
                            <button v-if="!isEditLocked" type="button" v-tooltip="ctrans('Remove voucher')"
                                :class="{ 'opacity-50 pointer-events-none': isLoadingRemoveVoucher }"
                                class="text-[--app-accent] hover:text-red-500" @click="submitRemoveVoucher">
                                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                            </button>
                        </div>

                        <div v-if="isVoucherAllowed && !props.box_stats?.voucher && !isEditLocked">
                            <Button
                                :label="ctrans('Add Voucher')"
                                size="xs"
                                type="tertiary"
                                icon="fal fa-plus"
                                @click="openAddVoucherModal"
                            />
                        </div>

                        <div v-if="(can_edit || can_pay) && props.external_shop?.engine_value === 'faire' && props.data?.data?.state !== 'cancelled'">
                            <ButtonWithLink
                                :label="ctrans('Refresh Faire data')"
                                size="xs"
                                type="tertiary"
                                key="2"
                                icon="fal fa-sync-alt"
                                :routeTarget="{
                                    name: 'grp.models.order.update_faire',
                                    parameters: {
                                        order: props.data?.data?.id
                                    },
                                    method: 'post'
                                }"
                            />
                        </div>
                    </div>
                </div>

                <section aria-labelledby="summary-heading" class="rounded-lg px-4 py-2 sm:px-4 lg:mt-0">
                    <div class="border-b border-gray-300 mb-2 pb-2">
                        <!-- Field: weight -->
                        <dl class="flex w-full items-center">
                            <div class="flex items-center gap-x-1.5 w-">
                                <dt v-tooltip="ctrans('Weight')" class="flex-none">
                                    <FontAwesomeIcon icon="fal fa-weight" fixed-width class="text-gray-500" />
                                </dt>

                                <dd class="text-gray-500 whitespace-nowrap">
                                    {{ box_stats?.products.estimated_weight || 0 }} {{ ctrans("kilogram") }}
                                </dd>
                            </div>
                            <!-- button edit all percentage -->
                            <template v-if="!(['finalised', 'dispatched', 'cancelled'].includes(data?.data?.state || 'xxxxxxxxx')) && !is_shop_external && !isEditLocked">
                                <div class="text-right text-purple-600 w-full mr-1">{{ ctrans('Global discount') }}</div>
                                <button
                                    class="ml-auto h-6 mr-2 text-purple-400 hover:text-purple-600" @click="openEditAllPercentageModal" aria-label="Edit Percentage"
                                    v-tooltip="ctrans('Apply discount to all products')">
                                    <FontAwesomeIcon :icon="faMoneyCheckEditAlt"
                                        class="h-4" fixed-width />
                                </button>
                                <button
                                    @click="() => {
                                        removeDiscount()
                                    }"
                                    v-tooltip="ctrans('Remove discount from all items under this order')" type="transparent" key="1"
                                    class="ml-auto h-6 mr-2 text-pink-400 hover:text-pink-600 w-max"
                                >
                                    <FontAwesomeLayers class="flex items-center justify-center w-[2rem]">
                                        <FontAwesomeIcon
                                            :icon="faTrash"
                                            class="!text-lg !w-fit" fixed-width
                                        />
                                        <FontAwesomeIcon
                                            :icon="faPercentage"
                                            class="text-xs !top-[25%]" fixed-width
                                        />
                                    </FontAwesomeLayers>
                                </button>
                                <button
                                    class="ml-auto h-6 mr-2 text-red-500 hover:text-red-700" @click="restoreAllDiscount" aria-label="Edit Percentage"
                                    v-tooltip="ctrans('Restore original discount to all products')">
                                    <FontAwesomeIcon :icon="falUndo"
                                        class="h-4" fixed-width />
                                </button>
                            </template>
                        </dl>

                        <Modal :isOpen="isOpenEditAllPercentageModal" @onClose="closeEditAllPercentageModal"
                            width="w-full max-w-md">
                            <div class="text-center mb-4">
                                <div class="font-semibold text-xl">
                                    {{ ctrans('Update all discretionary discount percentage') }}
                                </div>
                            </div>

                            <div class="flex flex-col gap-4">
                                <div>
                                    <label class="block text-sm font-medium mb-2">
                                        {{ ctrans('Discretionary discount percentage: (%)') }}
                                    </label>
                                    <InputNumber v-model="editedAllPercentage" :min="0" suffix="%" class="w-full" />
                                </div>


                                <!-- Input: Label -->
                                <div class="w-full "
                                    v-if="!(['finalised', 'dispatched', 'cancelled'].includes(data.data.state))">
                                    <label class="block text-sm font-medium mb-2">
                                        {{ ctrans("Discretionary discount Label") }}:
                                    </label>
                                    <InputText v-model="labelPercentage" :disabled="isLoadingSubmitNetAmount"
                                        class="w-full" />
                                </div>

                                <div class="flex gap-3 mt-4">
                                    <Button type="negative" icon="far fa-arrow-left"
                                        @click="closeEditAllPercentageModal" :label="ctrans('Cancel')" />

                                    <Button type="primary" icon="fad fa-save" :loading="isLoadingSubmitNetAmount"
                                        @click="onSubmitEditAllPercentage" full :label="ctrans('Save')" />
                                </div>
                            </div>
                        </Modal>
                    </div>

                    <!-- Section: Order charges (priority dispatch, extra packing, insurance, gift message) -->
                    <div v-if="charges?.premium_dispatch || charges?.extra_packing || charges?.insurance || charges?.gift_message"
                        class="border-b border-gray-300 mb-2 pb-2 space-y-1.5 pr-2">
                        <div v-for="charge in [
                                { key: 'premium_dispatch', data: charges?.premium_dispatch, active: chargeToggles.is_premium_dispatch, loading: isLoadingPriorityDispatch, onChange: onChangePriorityDispatch },
                                { key: 'extra_packing', data: charges?.extra_packing, active: chargeToggles.has_extra_packing, loading: isLoadingExtraPacking, onChange: onChangeExtraPacking },
                                { key: 'insurance', data: charges?.insurance, active: chargeToggles.has_insurance, loading: isLoadingInsurance, onChange: onChangeInsurance },
                                { key: 'gift_message', data: charges?.gift_message, active: chargeToggles.has_gift_message, loading: isLoadingGiftMessage, onChange: onChangeGiftMessage },
                            ]"
                            :key="charge.key">
                            <dl v-if="charge.data" class="flex items-center justify-between gap-x-2">
                                <dt class="flex items-center gap-x-1.5 text-gray-500">
                                    <InformationIcon v-if="charge.data.description" :information="charge.data.description" />
                                    <span>{{ charge.data.label ?? charge.data.name }}</span>
                                    <span class="text-gray-400" :class="charge.active ? '' : 'opacity-60'">({{ locale.currencyFormat(charge.data.currency_code, charge.data.amount) }})</span>
                                </dt>
                                <dd class="flex items-center gap-x-2">
                                    <Button
                                        v-if="charge.key === 'premium_dispatch' && !charge.active"
                                        type="tertiary"
                                        size="xxs"
                                        :label="ctrans('Free')"
                                        :disabled="charge.loading || !isChargeEditable"
                                        v-tooltip="ctrans('Priority dispatch without the charge, as a goodwill gesture')"
                                        @click="onGivePriorityDispatchFree">
                                        <template #icon>
                                            <FontAwesomeIcon icon="fal fa-gift" class="text-green-600" fixed-width aria-hidden="true" />
                                        </template>
                                    </Button>
                                    <Toggle
                                        :modelValue="charge.active"
                                        :disabled="charge.loading || !isChargeEditable"
                                        :loading="charge.loading"
                                        @update:modelValue="(e: boolean) => charge.onChange(e)"
                                        size="md"
                                    />
                                </dd>
                            </dl>
                        </div>
                    </div>

                    <OrderSummary :order_summary="box_stats.order_summary" :currency_code="currency.code">
                        <template #cell_items_margin_1="{ fieldSummary }">
                            <dt class="col-span-3 flex flex-col">
                                <div class="flex items-center leading-none" :class="fieldSummary.label_class">
                                    <span>{{ fieldSummary.label }}</span>
                                </div>
                            </dt>
                            <dd v-if="fieldSummary.margin" class="order-last col-span-7 mt-0.5 mb-1 flex flex-wrap items-center gap-x-2 gap-y-1.5 text-xs text-gray-400">
                                <span
                                    class="whitespace-nowrap tabular-nums"
                                    :class="{ 'text-red-600': fieldSummary.margin.status === 'danger', 'text-amber-600': fieldSummary.margin.status === 'warning' }"
                                    v-tooltip="fieldSummary.margin.thin">{{ fieldSummary.margin.margin_label }}</span>
                                <span aria-hidden="true">·</span>
                                <span v-tooltip="fieldSummary.margin.tooltip" class="inline-flex cursor-help items-center gap-0.5 whitespace-nowrap tabular-nums">
                                    <FontAwesomeIcon icon="fal fa-sack-dollar" fixed-width aria-hidden="true" />
                                    {{ fieldSummary.margin.profit_label }}
                                </span>
                                <span v-if="fieldSummary.margin.below" class="whitespace-nowrap rounded bg-red-50 px-2 py-0.5 text-red-600 ring-1 ring-inset ring-red-200">
                                    {{ fieldSummary.margin.below }}
                                </span>
                                <span v-if="fieldSummary.margin.without_cost" class="whitespace-nowrap rounded bg-yellow-50 px-2 py-0.5 text-yellow-700 ring-1 ring-inset ring-yellow-200">
                                    {{ fieldSummary.margin.without_cost }}
                                </span>
                            </dd>
                        </template>

                        <template #cell_tax_1="{ fieldSummary }">
                            <dt class="col-span-3 flex flex-col">
                                <div class="flex items-center leading-none" :class="fieldSummary.label_class">
                                    <span>{{ fieldSummary.label }}</span>
                                </div>
                                <span v-if="fieldSummary.information" class="text-xs text-gray-400 truncate">{{ fieldSummary.information }}</span>
                            </dt>
                            <dd v-if="export_proof" class="order-last col-span-7 mt-0.5 mb-1 flex items-start gap-x-1.5 text-xs text-gray-500">
                                <FontAwesomeIcon :icon="export_proof.is_attached ? faCheck : faExclamationTriangle" fixed-width aria-hidden="true"
                                    :class="export_proof.is_attached ? 'text-green-600 pt-0.5' : 'text-amber-500 pt-0.5'" />
                                <span v-if="export_proof.is_attached">
                                    {{ ctrans("Proof of export attached: the order is zero-rated") }}
                                </span>
                                <span v-else>
                                    {{ ctrans("Collected here, so local VAT is charged. It is zero-rated once the proof that the goods left the country is attached") }}
                                    <span v-if="can_edit && !isEditLocked" class="underline cursor-pointer hover:text-gray-700" @click="isModalUploadOpen = true">
                                        ({{ ctrans("Attach proof of export") }})
                                    </span>
                                    <span class="ml-0.5 inline-block cursor-help text-gray-400 hover:text-gray-500" @mouseenter="showExportProofHelp" @mouseleave="exportProofHelp?.hide()">
                                        <FontAwesomeIcon icon="fal fa-question-circle" fixed-width aria-hidden="true" />
                                    </span>
                                    <PrimePopover ref="exportProofHelp" class="pointer-events-none">
                                        <div class="w-[26rem] p-1 text-xs text-gray-600">
                                            <div class="mb-2 text-sm font-semibold text-gray-800">{{ ctrans("Accepted proof of export") }}</div>
                                            <p class="mb-1.5">{{ export_proof.documents.intro }}</p>
                                            <ul class="mb-3 list-disc space-y-1 pl-4">
                                                <li v-for="item in export_proof.documents.items" :key="item">{{ item }}</li>
                                            </ul>
                                            <div class="border-t border-gray-200 pt-2 text-gray-400">
                                                {{ ctrans("Legal basis") }}: <span class="text-gray-600">{{ export_proof.legal_basis }}</span>
                                            </div>
                                        </div>
                                    </PrimePopover>
                                </span>
                            </dd>
                        </template>
                        <template #cell_charges_1="{ fieldSummary }">
                            <dt class="col-span-3 flex flex-col">
                                <div class="flex items-center leading-none" :class="fieldSummary.label_class">
                                    <span>
                                        {{ fieldSummary.label }}
                                    </span>
                                    <span @click="isOpenModalDiscretionaryCharge = true"
                                        v-if="!['cancelled', 'dispatched', 'finalised'].includes(state) && !is_shop_external && !isEditLocked"
                                        v-tooltip="ctrans('Edit charges')"
                                        class="text-gray-500 hover:text-[--app-accent] cursor-pointer ml-2">
                                        <FontAwesomeIcon icon="fal fa-edit" class="" fixed-width aria-hidden="true" />
                                    </span>
                                </div>
                                <span v-if="fieldSummary.information" v-tooltip="fieldSummary.information"
                                    class="text-xs text-gray-400 truncate">{{ fieldSummary.information }}</span>

                            </dt>
                        </template>
                        <template #cell_shipping_1="{ fieldSummary }">
                            <dt class="col-span-3 flex flex-col">
                                <div class="flex items-center leading-none" :class="fieldSummary.label_class">
                                    <span v-if="fieldSummary.data.engine === 'manual'">
                                        <span>{{ fieldSummary.label }}</span>
                                        <span
                                            class="px-1 py-0.5 w-fit font-medium border rounded-sm bg-blue-100 text-blue-600 text-xxs align-middle">
                                            {{ ctrans('Manual') }}
                                        </span>
                                    </span>
                                    <span v-else>
                                        <span>{{ fieldSummary.label }}</span>
                                        <span v-if="fieldSummary.data.shipping_zone?.code"
                                            v-tooltip="ctrans('Shipping zone code')">
                                            ({{ fieldSummary.data.shipping_zone?.code }})
                                        </span>
                                    </span>
                                    <FontAwesomeIcon v-if="fieldSummary.information_icon" icon='fal fa-question-circle'
                                        v-tooltip="fieldSummary.information_icon"
                                        class='ml-1 cursor-pointer text-gray-400 hover:text-gray-500' fixed-width
                                        aria-hidden='true' />
                                    <FontAwesomeIcon v-if="is_faire_order" icon='fal fa-question-circle'
                                        @click="isOpenModalFaireShipping = true"
                                        v-tooltip="ctrans('How shipping works on a Faire order')"
                                        class='ml-1 cursor-pointer text-gray-400 hover:text-gray-500' fixed-width
                                        aria-hidden='true' />

                                    <span
                                        v-if="isShippingEditable"
                                        @click="_shipping_price_method?.toggle"
                                        v-tooltip="ctrans('Edit shipping method')"
                                        class="text-gray-500 hover:text-[--app-accent] cursor-pointer ml-2">
                                        <FontAwesomeIcon icon="fal fa-edit" class="" fixed-width aria-hidden="true" />
                                    </span>
                                </div>
                                <span v-if="fieldSummary.information" v-tooltip="fieldSummary.information"
                                    class="text-xs text-gray-400 truncate">{{ fieldSummary.information }}</span>

                                <!-- Shipper selection (multi-shipper) -->
                                <div v-if="fieldSummary.data?.shipper || fieldSummary.data?.shipping_options"
                                    class="flex items-center gap-1 text-xs text-gray-500 mt-0.5">
                                    <select
                                        v-if="!isEditLocked && routes.updateOrderRoute?.name && fieldSummary.data?.shipping_options?.length"
                                        :value="fieldSummary.data?.shipper?.id"
                                        :disabled="isLoadingChangeShipper"
                                        @change="(e) => setOrderShipper(Number((e.target as HTMLSelectElement).value))"
                                        class="text-xs border-none bg-transparent focus:ring-0 py-0 pr-6 cursor-pointer">
                                        <option v-for="option in fieldSummary.data.shipping_options" :key="option.shipper_id"
                                            :value="option.shipper_id">
                                            {{ option.name }}
                                        </option>
                                    </select>
                                    <span v-else-if="fieldSummary.data?.shipper">{{ fieldSummary.data.shipper.name }}</span>
                                </div>

                                <!-- Popover: Select shipping price method -->
                                <PopoverPrimevue  ref="_shipping_price_method">
                                    <div class="relative flex flex-col gap-2">
                                        <div class="text-sm">
                                            {{ ctrans("Select to change shipping price method") }}:
                                        </div>
                                        <div class="grid grid-cols-1 gap-2">
                                            <!-- Radio: Auto -->
                                            <div class="flex items-center gap-2">
                                                <input type="radio"
                                                    :checked="get(fieldSummary, ['data', 'engine'], null) === 'auto'"
                                                    @change="() => { set(fieldSummary, ['data', 'engine'], 'auto'); setShippingToAuto(fieldSummary); }"
                                                    id="ingredient1" name="pizza" value="auto"
                                                    class="focus:ring-0 focus:border-none" />
                                                <label for="ingredient1">{{ ctrans("Auto") }}</label>
                                            </div>

                                            <!-- Radio: Manual -->
                                            <div>
                                                <div class="flex items-start gap-2">
                                                    <input type="radio"
                                                        :checked="get(fieldSummary, ['data', 'engine'], null) === 'manual'"
                                                        @change="() => { set(fieldSummary, ['data', 'engine'], 'manual') }"
                                                        id="ingredient2" name="pizza" value="manual"
                                                        class="mt-1 focus:ring-0 focus:border-none" />
                                                    <div>
                                                        <label for="ingredient2" class="block">{{ ctrans("Manual")
                                                        }}</label>
                                                        <InputNumber
                                                            :modelValue="get(fieldSummary, ['data', 'new_shipping_amount'], get(fieldSummary, ['data', 'shipping_amount'], null))"
                                                            @update:modelValue="(v) => set(fieldSummary, ['data', 'new_shipping_amount'], v)"
                                                            @input="(v) => set(fieldSummary, ['data', 'new_shipping_amount'], v.value)"
                                                            inputId="currency-input" mode="currency"
                                                            :disabled="get(fieldSummary, ['data', 'engine'], null) !== 'manual'"
                                                            :currency="currency.code" locale="en-GB"
                                                            inputClass="w-20 !px-1.5 !py-0 !text-sm !rounded !text-right"
                                                            :minFractionDigits="0" :maxFractionDigits="2"
                                                            :min="0" />
                                                        <span
                                                            v-if="get(fieldSummary, ['data', 'engine'], null) === 'manual'"
                                                            @click="() =>
                                                                isManualShippingUnchanged(fieldSummary)
                                                                    ? false
                                                                    : setShippingManualAmount(get(fieldSummary, ['data', 'new_shipping_amount'], get(fieldSummary, ['data', 'shipping_amount'], 0)))
                                                            " class="cursor-pointer ml-1">
                                                            <LoadingIcon v-if="isLoadingShippingManual" />
                                                            <FontAwesomeIcon v-else icon="fad fa-save"
                                                                class="text-lg align-middle"
                                                                :style="{ '--fa-secondary-color': 'rgb(0, 255, 4)' }"
                                                                fixed-width aria-hidden="true"
                                                                :class="isManualShippingUnchanged(fieldSummary) ? 'grayscale opacity-50' : ''" />
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div v-if="isLoadingShippingManual"
                                                class="absolute inset-0 bg-black/50 text-white text-2xl flex items-center justify-center rounded">
                                                <LoadingIcon />
                                            </div>
                                        </div>
                                    </div>
                                </PopoverPrimevue>
                            </dt>
                        </template>

                        <template #cell_shipping_3="{ fieldSummary }">
                            <div v-if="fieldSummary.data?.engine === 'auto' && fieldSummary.data?.is_shipping_tbc" class="relative col-span-3 justify-self-end font-medium xoverflow-hidden">
                                <Transition name="spin-to-right">
                                    <div
                                        class="-mr-2"
                                        :class="get(fieldSummary, ['data', 'shipping_tbc_amount'], null) === null ? '' : ''">
                                        <span v-if="get(fieldSummary, ['data', 'shipping_tbc_amount'], null) === null"
                                            v-tooltip="get(fieldSummary, ['data', 'shipping_tbc_amount'], null) === null ? ctrans('Shipping amount need to be filled') : null">
                                            <FontAwesomeIcon icon="fal fa-exclamation-triangle"
                                                class="mr-1 text-red-500" fixed-width aria-hidden="true" />
                                        </span>
                                        <InputNumber
                                            :modelValue="get(fieldSummary, ['data', 'shipping_tbc_amount'], null)"
                                            @update:modelValue="(v) => updateShippingTbcAmount(v, get(fieldSummary, ['data', 'shipping_tbc_amount'], null))"
                                            inputId="currency-input" mode="currency" :currency="currency.code"
                                            locale="en-GB"
                                            :minFractionDigits="0" :maxFractionDigits="2"
                                            :inputClass="[
                                                'w-20 !px-1.5 !py-0 !text-sm !rounded !text-right',
                                                ['dispatched', 'finalised', 'cancelled'].includes(props.state) || isEditLocked ? '!text-gray-500 !border-none' : ''
                                            ]"
                                            :invalid="get(fieldSummary, ['data', 'shipping_tbc_amount'], null) === null"
                                            :min="0"
                                            :readonly="['dispatched', 'finalised', 'cancelled'].includes(props.state) || isEditLocked"
                                        />
                                    </div>
                                </Transition>
                            </div>
                        </template>
                    </OrderSummary>
                </section>
            </div>
        </BoxStatPallet>
    </div>

    <Tabs v-if="currentTab != 'products'" :current="currentTab" :navigation="tabs?.navigation" @update:tab="handleTabUpdate" />
    <div class="pb-12">
        <component :is="component" :data="props[currentTab as keyof typeof props]" :tab="currentTab"
            scrollOnMobile
            :updateRoute="routes.updateOrderRoute" :state="data?.data?.state" :modifyRoute="routes.modify"
            :detachRoute="attachmentRoutes.detachRoute" :fetchRoute="routes.products_list"
            :modalOpen="isModalUploadOpen" :action="currentAction" :readonly="props.readonly"
            @update:tab="handleTabUpdate" :ref="(e) => _refComponents = e"
            :routesProductsListModification="routes.products_list_modification"
            :is_shop_external
            :marketplace_price_source="external_shop?.engine_value === 'shopify' ? external_shop?.engine_label : undefined"
            :allow_order_modification
            :locked="isEditLocked"
        />
    </div>

    <ModalProductList v-model="isModalProductListOpen" :fetchRoute="currentModalItemType === 'service' ? routes.services_list : routes.products_list" :action="currentAction"
        :current="currentTab" v-model:currentTab="currentTab" :typeModel="currentModalItemType === 'service' ? 'service' : 'order'" />

    <!-- Section: address edit -->
    <Modal :isOpen="isModalAddress" @onClose="() => (isModalAddress = false)" width="w-full max-w-xl">
        <div v-if="canEditRecipient" class="mb-4">
            <div class="text-sm font-semibold mb-1">{{ ctrans("Recipient on delivery label") }}</div>
            <div class="grid grid-cols-2 gap-x-2">
                <input v-model="recipientForm.contact_name" @blur="saveRecipient" type="text" :placeholder="ctrans('Contact name')"
                    class="w-full text-sm border border-gray-300 rounded px-2 py-1" />
                <input v-model="recipientForm.company_name" @blur="saveRecipient" type="text" :placeholder="ctrans('Company name')"
                    class="w-full text-sm border border-gray-300 rounded px-2 py-1" />
            </div>
        </div>
        <AddressEditModal v-if="props.shop_type === 'b2b'" :addresses="delivery_address_management.addresses"
            :address="box_stats?.customer.addresses.delivery"
            :updateRoute="delivery_address_management.address_update_route" @submitted="() => (isModalAddress = false)"
            closeButton :copyAddress="contact_address">
            <template #copy_address="{ address, isEqual }">
                <div v-if="isEqual" class="text-gray-500 text-sm">
                    {{ ctrans("Same as the contact address") }}
                    <FontAwesomeIcon v-if="isEqual" v-tooltip="ctrans('Same as contact address')" icon="fal fa-check"
                        class="text-green-500" fixed-width aria-hidden="true" />
                </div>

                <div v-else class="underline text-sm text-gray-500 hover:text-blue-700 cursor-pointer">
                    {{ ctrans("Copy from contact address") }}
                </div>
            </template>
        </AddressEditModal>

        <DeliveryAddressManagementModal v-else :address_modal_title="delivery_address_management.address_modal_title"
            :addresses="delivery_address_management.addresses"
            :updateRoute="delivery_address_management.address_update_route" keyPayloadEdit="address"
            @onDone="() => (isModalAddress = false)" />
    </Modal>


    <!-- Section: billing address edit -->
    <Modal :isOpen="isModalBillingAddress" @onClose="() => (isModalBillingAddress = false)" width="w-full max-w-xl">
        <AddressEditModal v-if="billing_address_update_route" :addresses="delivery_address_management.addresses"
            :address="box_stats?.customer.addresses.billing" :title="ctrans('Billing address')"
            :updateRoute="billing_address_update_route" @submitted="() => (isModalBillingAddress = false)"
            closeButton />
    </Modal>

    <Modal :isOpen="isOpenModalFaireShipping" @onClose="isOpenModalFaireShipping = false" width="w-full max-w-xl">
        <div class="bg-white px-2 text-sm text-gray-700">
            <h2 class="text-lg font-bold tracking-tight mb-4">
                {{ ctrans("Shipping on a Faire order") }}
            </h2>
            <dl class="space-y-4">
                <div>
                    <dt class="font-semibold">{{ ctrans("Sent with our own carrier") }}</dt>
                    <dd>{{ ctrans("Type the shipping here before the label or tracking is made. When the label is made, Aiku sends that amount to Faire, so it does not have to be entered on Faire.") }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ ctrans("The label or tracking is already made") }}</dt>
                    <dd>{{ ctrans("The shipping can no longer be typed here. Enter the shipping cost on Faire, then press Refresh Faire data and it is copied to this order.") }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ ctrans("Sent with a Faire label") }}</dt>
                    <dd>{{ ctrans("Faire charges the retailer for shipping but does not say how much, so the shipping Faire invoiced is typed here before the order is invoiced. It must match the VAT on shipping that Faire gives, and it is not sent to Faire.") }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-gray-500">
                {{ ctrans("Every other amount on the order comes from Faire and can not be changed here.") }}
            </p>
        </div>
    </Modal>

    <Modal :isOpen="isOpenModalInvoiceShippingTbc" @onClose="isOpenModalInvoiceShippingTbc = false" width="w-full max-w-md">
        <div class="bg-white px-2 text-sm text-gray-700">
            <h2 class="text-lg font-bold tracking-tight mb-3">
                {{ ctrans("Can not invoice yet") }}
            </h2>
            <p>
                {{ ctrans("This order is going to a shipping zone with no fixed price, so the shipping is to be confirmed (TBC).") }}
            </p>
            <p class="mt-2">
                {{ ctrans("Enter the shipping amount agreed with the customer in the Shipping line of the order summary, then generate the invoice. Enter 0 if the shipping is free.") }}
            </p>
            <p class="mt-2 text-gray-500">
                {{ ctrans("Once invoiced the shipping can no longer be entered, and the warehouse can not add the shipment.") }}
            </p>
            <div class="mt-4 flex justify-end">
                <Button type="tertiary" :label="ctrans('Close')" @click="isOpenModalInvoiceShippingTbc = false" />
            </div>
        </div>
    </Modal>

    <!-- Modal: Add Voucher -->
    <Modal :isOpen="isOpenModalAddVoucher" @onClose="isOpenModalAddVoucher = false" width="w-full max-w-md">
        <div class="bg-white px-2">
            <div class="text-center mb-4">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Add Voucher") }}
                </h2>
                <p class="text-xs leading-5 text-gray-400">
                    {{ ctrans("Enter the voucher code to apply to this order") }}
                </p>
            </div>

            <div class="space-y-2">
                <label class="block text-sm font-medium leading-6">
                    <span class="text-red-500">*</span> {{ ctrans("Voucher code") }}
                </label>
                <PureInput v-model="voucherCode" :placeholder="ctrans('Enter voucher code')" :isError="!!(addVoucherError?.length)"
                    @keyup.enter="submitAddVoucher" />
                <Transition name="slide-to-right">
                    <p v-if="addVoucherError" class="text-sm text-red-500">
                        *{{ addVoucherError }}
                    </p>
                </Transition>
            </div>

            <div class="mt-6 flex justify-end gap-x-3">
                <Button :label="ctrans('Cancel')" type="cancel" @click="isOpenModalAddVoucher = false" />
                <Button :label="ctrans('Apply')" icon="fal fa-plus" :loading="isLoadingAddVoucher"
                    :disabled="!voucherCode.trim() || isLoadingAddVoucher" @click="submitAddVoucher" />
            </div>
        </div>
    </Modal>

    <!-- Modal: payment Invoice -->
    <Modal :isOpen="isOpenModalPayment" @onClose="isOpenModalPayment = false" width="w-[600px]">
        <div class="isolate bg-white px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Order Payment") }}</h2>
                <p class="text-xs leading-5 text-gray-400">
                    {{ ctrans("Information about payment from customer") }}
                </p>
            </div>

            <div class="mt-7 grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
                <div class="col-span-2">
                    <label for="first-name" class="block text-sm font-medium leading-6">
                        <span class="text-red-500">*</span> {{ ctrans("Select payment method") }}
                    </label>
                    <div class="mt-1">
                        <Select v-model="paymentData.payment_method" :options="payments_accounts" optionLabel="name"
                            optionValue="id" fluid :placeholder="ctrans('Select payment method')" />
                    </div>
                </div>

                <div class="col-span-2">
                    <label for="last-name" class="block text-sm font-medium leading-6">
                        {{ ctrans("Payment amount") }}
                    </label>
                    <div class="mt-1">
                        <InputGroup>
                            <InputGroupAddon>{{ locale.currencySymbol(currency.code) }}</InputGroupAddon>
                            <InputText v-model="paymentAmountText" @update:modelValue="onPaymentAmountTyped" inputmode="decimal" placeholder="0" />
                        </InputGroup>
                    </div>
                    <p v-if="Number(paymentData.payment_amount) > Number(box_stats.products.payment.pay_amount)" class="mt-1 text-xs text-amber-600">
                        {{ ctrans(":amount more than the order needs goes to the customer's balance", { amount: locale.currencyFormat(currency.code, Number(paymentData.payment_amount) - Number(box_stats.products.payment.pay_amount)) }) }}
                    </p>
                    <div class="space-x-1">
                        <span class="text-xxs text-gray-500">{{
                            ctrans("Need to pay")
                            }}: {{
                                locale.currencyFormat(currency.code,
                                    box_stats.products.payment.pay_amount)
                            }}</span>
                        <Button @click="() => paymentData.payment_amount = box_stats.products.payment.pay_amount"
                            :disabled="paymentData.payment_amount === box_stats.products.payment.pay_amount"
                            type="tertiary" :label="ctrans('Pay all')" size="xxs" />
                    </div>
                </div>

                <div class="col-span-2">
                    <label for="last-name" class="block text-sm font-medium leading-6">{{ ctrans("Reference") }}</label>
                    <div class="mt-1">
                        <PureInput v-model="paymentData.payment_reference" placeholder="#000000" />
                    </div>
                </div>

            </div>

            <div class="mt-6 mb-4 relative">
                <Button @click="() => onSubmitPayment()" label="Submit" :disabled="!(!!paymentData.payment_method)"
                    :loading="isLoadingPayment" full />
                <Transition name="spin-to-down">
                    <p v-if="errorPaymentMethod" class="absolute text-red-500 italic text-sm mt-1">*{{
                        errorPaymentMethod
                        }}</p>
                </Transition>
            </div>
        </div>
    </Modal>

    <!-- Modal: Refund -->
    <Modal :isOpen="isOpenModalRefund" @onClose="isOpenModalRefund = false" width="w-[600px]">
        <div class="isolate bg-white px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Return Payment") }}
                </h2>
            </div>

            <div class="mt-7 grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
                <div class="col-span-2">
                    <label for="first-name" class="block text-sm font-medium leading-6">
                        <span class="text-red-500">*</span> {{ ctrans("Select payment method") }}
                    </label>
                    <div class="mt-1">
                        <PureMultiselect v-model="paymentData.payment_method" :options="listPaymentMethod"
                            :isLoading="isLoadingFetch" label="name" valueProp="id" required caret />
                    </div>
                </div>

                <div class="col-span-2">
                    <label for="last-name" class="block text-sm font-medium leading-6">
                        {{ ctrans('Refund amount') }}
                    </label>
                    <div class="mt-1">
                        <InputGroup>
                            <InputGroupAddon>{{ locale.currencySymbol(currency.code) }}</InputGroupAddon>
                            <InputText v-model="paymentAmountText" @update:modelValue="onPaymentAmountTyped" inputmode="decimal" placeholder="0" />
                        </InputGroup>
                    </div>
                    <div class="space-x-1">
                        <span class="text-xxs text-gray-500">{{
                            ctrans("Need to refund")
                            }}: {{
                                locale.currencyFormat(currency.code,
                                    box_stats.products.payment.pay_amount)
                            }}</span>
                        <Button @click="() => paymentData.payment_amount = box_stats.products.payment.pay_amount"
                            :disabled="paymentData.payment_amount === box_stats.products.payment.pay_amount"
                            type="tertiary" :label="ctrans('Refund all payment')" size="xxs" />
                    </div>
                </div>

                <div class="col-span-2">
                    <label for="last-name" class="block text-sm font-medium leading-6">{{ ctrans("Reference") }}</label>
                    <div class="mt-1">
                        <PureInput v-model="paymentData.payment_reference" placeholder="#000000" />
                    </div>
                </div>

            </div>

            <div class="mt-6 mb-4 relative">
                <Button @click="() => onSubmitPayment(true)" label="Submit" :disabled="!(!!paymentData.payment_method)"
                    :loading="isLoadingPayment" full />
                <Transition name="spin-to-down">
                    <p v-if="errorPaymentMethod" class="absolute text-red-500 italic text-sm mt-1">
                        *{{ errorPaymentMethod }}</p>
                </Transition>
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalCancelOrder" @onClose="isModalCancelOrder = false" width="w-[600px]">
        <div class="isolate bg-white px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Cancel Order") }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ ctrans("The reason is shown to the customer in the store credit email, which is not sent when the money is refunded to the original payment method.") }}
                </p>
            </div>

            <div class="mt-7 space-y-4">
                <div>
                    <label class="block text-sm font-medium leading-6">
                        <span class="text-red-500">*</span> {{ ctrans("Reason for cancelling") }}
                    </label>
                    <div class="mt-1">
                        <PureMultiselect v-model="cancelOrderData.cancellation_reason"
                            :options="cancelOrderAction?.cancellation_reasons ?? []"
                            :placeholder="ctrans('Select a reason')" required caret />
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium leading-6">
                        {{ ctrans("Details") }}
                    </label>
                    <div class="mt-1">
                        <PureTextarea v-model="cancelOrderData.cancellation_notes" rows="3" full
                            :placeholder="ctrans('Add more detail for the customer, e.g. which item is out of stock')" />
                    </div>
                </div>

                <div v-if="cancelOrderAction?.is_paid">
                    <label class="block text-sm font-medium leading-6">
                        {{ ctrans("Paid amount") }}
                    </label>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ cancelOrderAction.refund_to_card
                            ? ctrans("Refunded to the card it was paid with, as the refund setting says")
                            : ctrans("Kept as store credit, the customer is emailed about the credit") }}
                    </p>
                    <div v-if="cancelOrderAction.refund_to_card || cancelOrderAction.can_refund_to_card"
                        class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                        <label class="flex items-center gap-x-1.5 cursor-pointer">
                            <Checkbox v-model="cancelOrderData.other_way" binary />
                            {{ cancelOrderAction.refund_to_card ? ctrans("Keep as store credit instead") : ctrans("Refund to card instead") }}
                        </label>
                        <label v-if="cancelOrderData.other_way" class="flex items-center gap-x-1.5 cursor-pointer">
                            <Checkbox v-model="cancelOrderData.save_for_customer" binary />
                            {{ ctrans("Save for this customer") }}
                        </label>
                    </div>
                </div>
            </div>

            <div class="mt-6 mb-4 flex justify-end gap-x-2">
                <Button type="tertiary" :label="ctrans('No')" @click="isModalCancelOrder = false" />
                <Button :label="ctrans('Yes, cancel order')" :disabled="!cancelOrderData.cancellation_reason"
                    :loading="cancelLoading" @click="onSubmitCancelOrder" />
            </div>
        </div>
    </Modal>

    <Modal :isOpen="isModalSendUnpaid" @onClose="isModalSendUnpaid = false" width="w-[600px]">
        <div class="isolate bg-white px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Send to warehouse unpaid") }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ ctrans("The order is not fully paid. Your name and the reason are saved in the order's internal notes.") }}
                </p>
            </div>

            <div class="mt-7">
                <label class="block text-sm font-medium leading-6">
                    <span class="text-red-500">*</span> {{ ctrans("Reason") }}
                </label>
                <div class="mt-1">
                    <PureTextarea v-model="sendUnpaidReason" rows="3" full
                        :placeholder="ctrans('e.g. customer on payment terms, bank transfer confirmed by phone')" />
                </div>
            </div>

            <div class="mt-6 mb-4 flex justify-end gap-x-2">
                <Button type="tertiary" :label="ctrans('No')" @click="isModalSendUnpaid = false" />
                <Button :label="ctrans('Send to warehouse')" :disabled="!sendUnpaidReason.trim()"
                    :loading="sendUnpaidLoading" @click="onSubmitSendUnpaid" />
            </div>
        </div>
    </Modal>

    <!-- Modal: Proforma -->
    <Modal v-if="proforma_invoice" :isOpen="isOpenModalProforma" @onClose="isOpenModalProforma = false"
        width="w-full max-w-lg">
        <div class="isolate bg-white px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center mb-4">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Proforma Invoice") }}
                </h2>
            </div>

            <div class="flex flex-col gap-2">
                <div>{{ ctrans("Select additional information to included:") }}</div>
                <div v-for="check of proforma_invoice.check_list" :key="check.key" class="flex items-center gap-2">
                    <Checkbox v-model="selectedCheck" :inputId="check.value" :name="check.value" :value="check.value" />
                    <label :for="check.value" class="cursor-pointer">{{ check.label }}</label>
                    <FontAwesomeIcon v-if="check.tooltip" v-tooltip="check.tooltip" icon="fal fa-info-circle" class="text-gray-400" fixed-width aria-hidden="true" />
                </div>
            </div>

            <a aclick="() => onClickProforma()" :href="compSelectedDeck" target="_blank" rel="noopener noreferrer"
                class="w-full block mt-6" xdownload>
                <Button full :label="ctrans('Download Proforma Invoice')" />
            </a>
        </div>
    </Modal>

    <!-- Modal: Charges list -->
    <Modal v-if="!is_shop_external" :isOpen="isOpenModalDiscretionaryCharge" @onClose="isOpenModalDiscretionaryCharge = false"
        width="w-full max-w-4xl " :isClosableInBackground="false" closeButton>
        <div class="isolate bg-white px-6 lg:px-8 relative">
            <div class="mx-auto max-w-2xl text-center mb-4">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Charges") }}
                </h2>
            </div>

            <div v-if="isLoadingFetchCharges" class="grid grid-cols-3 h-36 gap-x-4 gap-y-2">
                <div v-for="xxx in 9" class="skeleton rounded">

                </div>
            </div>

            <div v-else class="h-full max-h-[600px] overflow-y-scroll pr-2">
                <DataTable :value="chargesList" tableStyle="xmin-width: 50rem">
                    <Column field="name" header="Name">
                        <template #body="{ data }">
                            <div>
                                {{ data.name }} {{ data.transaction_label }}
                            </div>
                        </template>
                    </Column>
                    <Column field="net_amount" header="Net Amount">
                        <template #body="{ data }">
                            <div v-if="!data.is_editing_net_amount">
                                {{ locale.currencyFormat(currency.code, data.net_amount) }}
                                <span @click="data.is_editing_net_amount = true" class="opacity-60 hover:opacity-100 cursor-pointer">
                                    <FontAwesomeIcon icon="fal fa-pencil" class="" fixed-width aria-hidden="true" />
                                </span>
                            </div>

                            <div v-else class="flex gap-x-2">
                                <div class="grid">
                                    <InputNumber
                                        :modelValue="data.net_amount"
                                        @input="(val) => (data.net_amount = val.value)"
                                        :min="0"
                                        mode="currency"
                                        :currency="currency.code"
                                        :minFractionDigits="0"
                                        :maxFractionDigits="2"
                                        size="small"
                                        :inputClass="data.isRecentlySuccess ? '!border-green-500' : ''"
                                    />
                                    <span
                                        v-if="data.gross_amount != data.net_amount && !data.is_discretionary"
                                        @click="data.net_amount = data.gross_amount, updateCharge(data)"
                                        class="underline text-sm cursor-pointer opacity-70 hover:opacity-100 italic">
                                        {{ ctrans("reset to original") }} ({{ locale.currencyFormat(currency.code, data.gross_amount) }})
                                    </span>
                                </div>

                                <span v-if="data.isLoading">
                                    <LoadingIcon class="text-4xl leading-none" />
                                </span>
                                <span v-else @click="() => updateCharge(data)" class="cursor-pointer">
                                    <FontAwesomeIcon icon="fad fa-save" class="text-4xl leading-none" fixed-width aria-hidden="true" />
                                </span>

                                <span @click="data.is_editing_net_amount = false" class="mt-1 text-red-500 cursor-pointer underline inline-block ml-2">
                                    {{ ctrans("cancel") }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <!-- <Column field="discounts" header="">
                        <template #body="{ data }">
                            <div v-if="data.percentage_discount">
                                -{{ data.percentage_discount }}
                            </div>
                        </template>
                    </Column> -->

                    <Column field="actions" header="">
                        <template #body="{ data }">
                            <div>
                                <Button
                                    v-if="data.is_discretionary"
                                    @click="() => onRemoveCharge(data)"
                                    v-tooltip="ctrans('Remove Charge')"
                                    type="negative"
                                    icon="fal fa-trash-alt"
                                    key="l"
                                    :loading="isLoadingRemoveCharge.includes(data.transaction_id)"
                                    size="sm"
                                />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>

            <div class="absolute top-2 right-4">
                <Button @click="() => isOpenModalAddCharges = true" type="dashed" size="xs" label="Add discretionary charges" icon="fal fa-plus" full />
            </div>

            <div class="absolute top-2 left-4">
                <Button @click="() => isOpenModalDiscretionaryCharge = false" type="negative" size="xs" label="Close" icon="far fa-arrow-left" full />
            </div>

        </div>
    </Modal>

    <Dialog v-model:visible="isOpenModalAddCharges" modal :header="ctrans('Add Discretionary Charges')" class="w-full max-w-lg" xstyle="{ width: '25rem' }">
        <div class="isolate bg-white px-6 lg:px-8">
            <!-- <div class="mx-auto max-w-2xl text-center mb-4">
                <h2 class="text-lg font-bold tracking-tight sm:text-2xl">
                    {{ ctrans("Add Discretionary Charges") }}
                </h2>
            </div> -->

            <div class="mt-6 mb-6 xflex gap-x-6">
                <div class=" w-full col-span-2">
                    <label class="block text-sm font-medium mb-2">
                        {{ ctrans("Label") }}
                        <InformationIcon :information="ctrans('Label to show to customer')" />
                        :
                    </label>
                    <InputText
                        v-model="dataNewChargeToAdd.label"
                        :disabled="isLoadingSubmitNetAmount"
                        size="small"
                        class="w-full"
                    />
                </div>


                <div class="mt-6">
                    <label class="block text-sm font-medium mb-2">
                        {{ ctrans('Amount') }}
                        <InformationIcon :information="ctrans('Enter 0 to remove the charge')" />
                        :
                    </label>
                    <InputNumber
                        :modelValue="dataNewChargeToAdd.amount"
                        @input="(val) => (dataNewChargeToAdd.amount = val.value)"
                        :min="0"
                        mode="currency"
                        :currency="currency.code" :minFractionDigits="0" :maxFractionDigits="2"
                        class="w-full" size="small" />
                </div>
            </div>

            <div>
                <Button @click="submitNewCharge" label="Add Charge" full :loading="isLoadingAddNewCharge"
                    v-tooltip="dataNewChargeToAdd.amount <= 0 ? 'Amount can not be 0 or less' : ''"
                    :disabled="dataNewChargeToAdd.amount <= 0"
                />
            </div>
        </div>
    </Dialog>

    <!-- Modal: Add new discretionary Charges -->
    <!-- <Modal :isOpen="isOpenModalAddCharges" @onClose="isOpenModalAddCharges = false"
        width="w-full max-w-lg" :isClosableInBackground="false" closeButton>

    </Modal> -->

    <UploadExcel v-if="props.upload_excel && !is_shop_external" v-model="isModalUploadExcel" :title="upload_excel.title"
        :progressDescription="upload_excel.progressDescription" :upload_spreadsheet="upload_excel.upload_spreadsheet"
        :preview_template="upload_excel.preview_template" :propsRefreshAfterFinish="['transactions', 'box_stats']" />

    <UploadAttachment v-model="isModalUploadOpen" scope="attachment" :title="{
        label: 'Upload your file',
        information: 'The list of column file: customer_reference, notes, stored_items'
    }" :attachmentRoutes="attachmentRoutes" :options="[
        {
            name: ctrans('Other'),
            code: 'other'
        },
        {
            name: ctrans('Proof of export'),
            code: 'export_proof'
        }
    ]" />
    <EmailCustomerDialog v-if="email_customer" v-model:visible="isEmailCustomerOpen" :send-route="email_customer.route"
        :email="email_customer.email" :subject="email_customer.subject" :draft-key="`order-email:${email_customer.route.parameters.order}`"
        :out-of-stock-lines="email_customer_out_of_stock_lines" />
</template>

<style scoped>
.p-toggleswitch {
    --p-toggleswitch-checked-background: #3b82f6;
}
</style>
