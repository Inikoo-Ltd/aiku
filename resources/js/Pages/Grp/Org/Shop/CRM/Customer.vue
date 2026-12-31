 <!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 20 Jun 2023 20:46:53 Malaysia Time, Pantai Lembeng, Bali, Id
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { capitalize } from "@/Composables/capitalize"
import { useTabChange } from "@/Composables/tab-change"
import { computed, defineAsyncComponent, ref, inject, watch } from "vue"
import type { Component } from "vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import TableProducts from "@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue"
import CustomerShowcase from "@/Components/Showcases/Grp/CustomerShowcase.vue"
import CustomerTimeline from "@/Components/Showcases/Grp/CustomerTimeline.vue"
import CustomerCommunications from "@/Components/Showcases/Grp/CustomerCommunications.vue"
import CustomerJourney from "@/Components/Showcases/Grp/CustomerJourney.vue"
import CustomerRetinaDashboard from "@/Components/Showcases/Grp/CustomerRetinaDashboard.vue"
import TableWebUsers from "@/Components/Tables/Grp/Org/CRM/TableWebUsers.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import ModelDetails from "@/Components/ModelDetails.vue"
import TableOrders from "@/Components/Tables/Grp/Org/Ordering/TableOrders.vue"
import TableDispatchedEmails from "@/Components/Tables/TableDispatchedEmails.vue"
import RetinaTableApiRequests from "@/Components/Tables/Retina/RetinaTableApiRequests.vue"
import TableCustomerFavourites from "@/Components/Tables/Grp/Org/CRM/TableCustomerFavourites.vue"
import TableCustomerReorderProducts from "@/Components/Tables/Grp/Org/CRM/TableCustomerReorderProducts.vue"
import TableCustomerBespokeProducts from "@/Components/Tables/Grp/Org/CRM/TableCustomerBespokeProducts.vue"
import TableCustomerBackInStockReminders from "@/Components/Tables/Grp/Org/CRM/TableCustomerBackInStockReminders.vue"
import CustomerInsertFiles from "@/Components/CRM/CustomerInsertFiles.vue"
import TableAttachments from "@/Components/Tables/Grp/Helpers/TableAttachments.vue"
import UploadAttachment from "@/Components/Upload/UploadAttachment.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCodeCommit, faUsers, faGlobe, faGraduationCap, faMoneyBill, faPaperclip, faPaperPlane, faStickyNote, faTags, faCube, faCodeBranch, faShoppingCart, faHeart, faQuestionCircle, faLightbulbOn, faRoute, faBrowser, faHatWizard, faFingerprint, faFileImage } from "@fal"
import { routeType } from "@/types/route"
import { AddressManagement } from "@/types/PureComponent/Address"
import TableCreditTransactions from "@/Components/Tables/Grp/Org/Accounting/TableCreditTransactions.vue"
import TablePayments from "@/Components/Tables/Grp/Org/Accounting/TablePayments.vue"
import BoxNote from "@/Components/Pallet/BoxNote.vue"
import Modal from "@/Components/Utils/Modal.vue"
import type { CustomerEmailTemplate } from "@/Components/Chat/EmailCustomerDialog.vue"
import TableOffers from "@/Components/Shop/Offers/TableOffers.vue"
import TableShoppingAssistantConversations from "@/Components/Tables/Grp/Org/Web/TableShoppingAssistantConversations.vue"
import ModalCreateCustomerOffers from "@/Components/Offers/ModalCreateCustomerOffers.vue"
import ModalCreateCustomerProductFromArtefact from "@/Components/CRM/ModalCreateCustomerProductFromArtefact.vue"
import SelectableCardGrid from "@/Components/Utils/SelectableCardGrid.vue"
import { useForm } from "@inertiajs/vue3"
import LoadingOverlay from "@/Components/Utils/LoadingOverlay.vue"
import UpcomingTransactionsPanel from "@/Components/CRM/UpcomingTransactionsPanel.vue"
import StaffTaskPanel from "@/Components/Tasks/StaffTaskPanel.vue"
import Message from "@/Components/Pure/Message.vue"
import { providePageMessages } from "@/Composables/usePageMessages"

library.add(faStickyNote, faUsers, faGlobe, faMoneyBill, faGraduationCap, faTags, faCodeCommit, faPaperclip, faPaperPlane, faCube, faCodeBranch, faShoppingCart, faHeart, faQuestionCircle, faLightbulbOn, faRoute, faBrowser, faHatWizard, faFingerprint, faFileImage)

const EmailCustomerDialog = defineAsyncComponent(() => import("@/Components/Chat/EmailCustomerDialog.vue"))


const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    staff_task?: { model_type: 'Product' | 'Customer' | 'Order' | 'DeliveryNote'; model_id: number }
    tabs: {
        current: string
        navigation: {}
    }
    showcase?: {
        address_management: {
            updateRoute: routeType
            addresses: AddressManagement
            address_update_route: routeType,
            address_modal_title: string
        }
    }
    orders?: {}
    sales_channels: Array<{ id: number, name: string, code: string, type: string, icon: string }>
    can_add_order: boolean
    can_email_customer?: boolean
    permissions: {
        edit: boolean
        edit_customer: boolean
        edit_address: boolean
        edit_subscriptions: boolean
        edit_balance: boolean
        edit_gift_opt_out: boolean
    }
    can_make_custom_product?: boolean
    custom_product_artefacts?: Array<{ id: number, code: string, name: string | null }>
    custom_product_artefact_id?: number | null
    emailCustomerRoute?: routeType
    email_templates?: CustomerEmailTemplate[]
    email_template_values?: Record<string, string>
    customer_email?: string | null
    products?: {}
    dispatched_emails?: {}
    communications?: {}
    api_requests?: {}
    web_users?: {}
    attachments?: {}
    inserts?: {}
    attachmentRoutes?: {}
    favourites?: {}
    reorders?: {}
    bespoke_products?: {}
    reminders?: {}
    timeline?: {}
    journey?: {}
    retina_dashboard?: {}
    history?: {}
    credit_transactions?: {}
    payments?: {}
    offers?: {}
    merlin?: {}
    merlin_meta?: { routes: { conversation: routeType }, currency: string, cost_currency: string } | null
    notes?: Record<string, any> | null
    updateRoute: routeType
    shop_data: {
        id: number
        customer_id: number
        name: string
        slug: string
        type: string
        organisation: string
        currency_code: string
        default_dates: {
            start: string
            end: string
        }
    }
    gr_data: {
        gr_label: string
        meter: number[]
        customer_is_gr: boolean
        shop_has_gr?: boolean
        is_gift_opted_out?: boolean
        route_gift_opt_out?: import('@/types/route').routeType
    }
}>()

let currentTab = ref(props.tabs.current)
const { messages: pageMessages, dismiss: dismissPageMessage } = providePageMessages()
const isModalUploadOpen = ref(false)
const isOrderModalOpen = ref(false)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const isEmailModalOpen = ref(false)
watch(isEmailModalOpen, (isOpen) => {
    if (isOpen && !props.email_templates) {
        router.reload({ only: ["email_templates", "email_template_values"] })
    }
})

const orderForm = useForm({
    sales_channel_id: null as number | null
})
const submitOrder = () => {
    const customerId = props.updateRoute.parameters.customer
    orderForm.post(route('grp.models.customer.submitted_order.store', { customer: customerId }), {
        onSuccess: () => {
            isOrderModalOpen.value = false
            orderForm.reset()
        }
    })
}
const component = computed(() => {
    const components: Component = {
        showcase: CustomerShowcase,
        timeline: CustomerTimeline,
        communications: CustomerCommunications,
        journey: CustomerJourney,
        retina_dashboard: CustomerRetinaDashboard,
        products: TableProducts,
        orders: TableOrders,
        details: ModelDetails,
        history: TableHistories,
        dispatched_emails: TableDispatchedEmails,
        api_requests: RetinaTableApiRequests,
        web_users: TableWebUsers,
        favourites: TableCustomerFavourites,
        reorders: TableCustomerReorderProducts,
        bespoke_products: TableCustomerBespokeProducts,
        reminders: TableCustomerBackInStockReminders,
        attachments: TableAttachments,
        credit_transactions: TableCreditTransactions,
        payments: TablePayments,
        offers: TableOffers,
        inserts: CustomerInsertFiles,
    }

    return components[currentTab.value]
});
const layout = inject('layout')
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #other>
            <ModalCreateCustomerOffers v-if="currentTab === 'offers'" :shop_data="props.shop_data" :customer_id="props.shop_data.customer_id" />
            <Button v-if="currentTab === 'attachments'" @click="() => isModalUploadOpen = true" :label="ctrans('Attach')"
                icon="upload" />
            <ModalCreateCustomerProductFromArtefact v-if="can_make_custom_product" :customer-id="shop_data.customer_id"
                :currency-code="shop_data.currency_code" :artefacts="custom_product_artefacts"
                :preselected-artefact-id="custom_product_artefact_id" />
            <Button v-if="can_add_order" @click="isOrderModalOpen = true" :label="ctrans('Add Order')" style="create"
                icon="plus" />
            <StaffTaskPanel v-if="staff_task" :model-type="staff_task.model_type" :model-id="staff_task.model_id" class="mr-2" />
        </template>
    </PageHeading>

    <div v-if="pageMessages.length" role="alert" class="mx-3 mt-3 space-y-2">
        <Message v-for="message in pageMessages" :key="message.id" :severity="message.severity" closable @close="dismissPageMessage(message.id)">
            <span class="text-sm"><span v-if="message.title" class="font-medium">{{ message.title }}: </span>{{ message.text }}</span>
        </Message>
    </div>

    <!-- Section: Box Note -->
    <div v-if="shop_data.type !== 'external'" class="relative">
        <Transition name="headlessui">
            <div xv-if="notes?.note_list?.some(item => !!(item?.note?.trim()))"
                class="p-2 grid grid-cols-2 sm:grid-cols-3 gap-y-2 gap-x-2 h-fit lg:max-h-64 w-full lg:justify-center border-b border-gray-300">
                <BoxNote
                    v-for="(note, index) in notes?.note_list"
                    :key="index + note.label"
                    :noteData="note"
                    :updateRoute="updateRoute"
                />
                <UpcomingTransactionsPanel
                    v-if="props.showcase?.upcoming_transaction_route && shop_data.type !== 'external'"
                    :routes="props.showcase?.upcoming_transaction_route"
                    :canEdit="permissions.edit"
                    :shopSlug="props.showcase.shop.slug"
                    :temporaryNote="notes?.temporary_note"
                    :hideButton="true"
                    :openModal="isModalOpen"
                >
                    <template #buttonSlot="{ openListModal}">
                        <BoxNote
                            :key="notes?.temporary_note?.label"
                            :noteData="notes?.temporary_note"
                            :updateRoute="notes?.temporary_note?.updateRoute"
                            :disableModal=true
                            @click="openListModal()"
                        />
                    </template>
                </UpcomingTransactionsPanel>
            </div>
        </Transition>
    </div>

    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />

    <TableShoppingAssistantConversations
        v-if="currentTab === 'merlin' && merlin_meta"
        :data="props.merlin"
        :tab="currentTab"
        :routes="merlin_meta.routes"
        :currency="merlin_meta.currency"
        :costCurrency="merlin_meta.cost_currency"
    />

    <component
        v-else
        :is="component"
        :data="props[currentTab as keyof typeof props]"
        :tab="currentTab"
        :gr_data
        :handleTabUpdate
        :openEmailCustomer="can_email_customer ? () => (isEmailModalOpen = true) : undefined"
        :timeline="props.timeline"
        :detachRoute="attachmentRoutes.detachRoute"
        :temporaryNote="notes?.temporary_note"
    />

  <UploadAttachment v-model="isModalUploadOpen" scope="attachment" :title="{
        label: 'Upload your file',
        information: 'The list of column file: customer_reference, notes, stored_items'
    }" progressDescription="Adding Pallet Deliveries" :attachmentRoutes="attachmentRoutes" />

    <EmailCustomerDialog v-if="can_email_customer && emailCustomerRoute" v-model:visible="isEmailModalOpen" :send-route="emailCustomerRoute"
        :email="customer_email" :draft-key="`customer-email:${shop_data.customer_id}`"
        :templates="email_templates" :template-values="email_template_values" />

    <Modal :isOpen="isOrderModalOpen" @onClose="isOrderModalOpen = false; orderForm.clearErrors()" width="w-full max-w-5xl">
        <div class="p-6 relative">
            <LoadingOverlay :is-loading="orderForm.processing" position="absolute" />
            <h2 class="text-lg font-medium text-gray-900">{{ capitalize('Select Sales Channel') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ capitalize('Please select a sales channel to create a new order.')}}</p>
            <div class="mt-6">
                <SelectableCardGrid :options="sales_channels" :model-value="orderForm.sales_channel_id"
                    @update:model-value="(val) => { orderForm.sales_channel_id = val; submitOrder() }" />
            </div>
            <div v-if="orderForm.hasErrors" class="mt-4 rounded bg-red-500 p-3 text-sm text-white">
                <p v-for="message in Object.values(orderForm.errors)" :key="message">{{ message }}</p>
            </div>
        </div>
    </Modal>
</template>
