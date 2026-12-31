<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 10 Sept 2025 14:19:16 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router, Link } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import {
    faSmileWink,
    faRecycle,
    faCube,
    faChair,
    faHandPaper,
    faExternalLink,
    faFolder,
    faBoxCheck,
    faPrint,
    faExchangeAlt,
    faUserSlash,
    faTired,
    faFilePdf,
    faExclamationTriangle
} from "@fal";
import { faArrowRight, faCheck, faSave } from "@fas";
import PageHeading from "@/Components/Headings/PageHeading.vue";
import { capitalize } from "@/Composables/capitalize";
import { PageHeadingTypes } from "@/types/PageHeading";
import { Tabs as TSTabs } from "@/types/Tabs";
import AlertMessage from "@/Components/Utils/AlertMessage.vue";
import { computed, provide, ref, onMounted, inject } from "vue";
import type { Component } from "vue";
import { useTabChange } from "@/Composables/tab-change";
import BoxStatsDeliveryNote from "@/Components/Warehouse/DeliveryNotes/BoxStatsDeliveryNote.vue";
import TableDeliveryNoteItemsForReplacement from "@/Components/Warehouse/DeliveryNotes/TableDeliveryNoteItemsForReplacement.vue";
import TablePickings from "@/Components/Warehouse/DeliveryNotes/TablePickings.vue";
import { routeType } from "@/types/route";
import Tabs from "@/Components/Navigation/Tabs.vue";
import type { DeliveryNote } from "@/types/warehouse";
import Button from "@/Components/Elements/Buttons/Button.vue";
import { ctrans } from "@/Composables/useTrans";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { notify } from "@kyvg/vue3-notification";
import Message from '@/Components/Pure/Message.vue';
import { debounce } from "lodash-es";
import BoxNote from "@/Components/Pallet/BoxNote.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Select from "@/Components/Pure/Select.vue"
import axios from "axios"


library.add(faSmileWink, faRecycle, faTired, faFilePdf, faFolder, faBoxCheck, faPrint, faExchangeAlt, faUserSlash, faCube, faChair, faHandPaper, faExternalLink, faArrowRight, faCheck, faSave);

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    tabs: TSTabs
    items?: {}
    pickings?: {}
    warning?: {
        text: string
        picking_sessions: routeType
    }
    alert?: {
        status: string
        title?: string
        description?: string
    }
    delivery_note: DeliveryNote
    is_collection: boolean
    replacement_reasons: { value: string; label: string }[]
    send_with?: {
        route: routeType
        orders: { id: number; reference: string; state: string }[]
    } | null
    notes?: {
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

    box_stats: {}
    routes: {
        update: routeType
    }
    address: {
        delivery: {}
        options: {
            countriesAddressData: {
                id: number
                name: string
                code: string
            }[]
        }
    }
    warehouse: {
        slug: string
    }
}>();

const layout = inject('layout',{})
const currentTab = ref(props.tabs?.current);
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab);
const component = computed(() => {
    const components: Component = {
        items: TableDeliveryNoteItemsForReplacement,
        pickings: TablePickings
    };

    return components[currentTab.value];
});



const listError = ref({
    box_stats_parcel: false
});
provide("listError", listError.value);

const showWarningMessage = ref(true);

const sendMode = ref<'now' | 'with_order'>('now')
const sendWithOrderId = ref<number | null>(props.send_with?.orders.length === 1 ? props.send_with.orders[0].id : null)
const sendWithError = ref<string | null>(null)
const sentWith = ref<string | null>(null)
const sendModeOptions = [
    { label: ctrans("Send now"), value: 'now' as const, help: ctrans("A replacement delivery note, picked first") },
    { label: ctrans("Send with an open order"), value: 'with_order' as const, help: ctrans("Added free to the customer's open order and packed with it, in that order's place in the queue") },
]


const debReloadPage = debounce(() => {
    router.reload({
        except: ['auth', 'breadcrumbs', 'flash', 'layout', 'localeData', 'pageHead', 'ziggy']
    })
}, 1200)

const selectSocketBasedPlatform = (porto) => {
    return {
        event: `grp.dn.${porto.id}`,
        action: '.dn-note-update'
    }
}

onMounted(() => {
    const socketConfig = selectSocketBasedPlatform(props.delivery_note)

    if (!socketConfig) {
        console.warn('Socket config not found for platform:', props.delivery_note.id)
        return
    }

    const channel = window.Echo
        .private(socketConfig.event)
        .listen(socketConfig.action, (eventData: any) => {
            debReloadPage()
        })
})

// Section: Handle quantity to resend changes
const quantityToResendData = ref<{ [key: string]: number }>({});
const validationErrorsData = ref<{ [key: string]: boolean }>({});
const loadingCreateReplacement = ref(false)

// Trigger for replace all functionality
const replaceAllTrigger = ref(0);

const handleQuantityToResendUpdate = (itemId: string | number, value: number) => {
    quantityToResendData.value[itemId] = value;
};

const reasonData = ref<{ [key: string]: string }>({});
const warehouseNote = ref("");

const handleReasonUpdate = (itemId: string | number, value: string) => {
    reasonData.value[itemId] = value;
};

const isReasonMissing = computed(() =>
    Object.entries(quantityToResendData.value).some(([itemId, quantity]) => quantity > 0 && !reasonData.value[itemId])
);

const handleValidationError = (itemId: string | number, hasError: boolean) => {
    if (hasError) {
        validationErrorsData.value[itemId] = true;
    } else {
        delete validationErrorsData.value[itemId];
    }
};

// Computed property to check if the replacement button should be disabled
const isReplacementDisabled = computed(() => {
    const quantities = Object.values(quantityToResendData.value);
    const hasValidationErrors = Object.keys(validationErrorsData.value).length > 0;
    
    // Disable if:
    // 1. No quantities or all quantities are 0
    // 2. There are validation errors
    return (quantities.length === 0 || quantities.every(quantity => quantity === 0)) || hasValidationErrors;
});

// Section: Replace All functionality
const onReplaceAll = () => {
    // Only trigger replace all if we're on the items tab
    if (currentTab.value === 'items') {
        // Increment trigger to notify child component
        replaceAllTrigger.value++;
    }
};

// Section: Create Replacement
const onCreateReplacement = (action: any) => {
    loadingCreateReplacement.value = true
    // Filter items have quantity > 0
    const delivery_note_items = Object.entries(quantityToResendData.value)
        .filter(([itemId, quantity]) => quantity > 0)
        .map(([itemId, quantity]) => ({
            id: parseInt(itemId),
            quantity: quantity,
            reason: reasonData.value[itemId]
        }));

    if (delivery_note_items.length === 0) {
        notify({
            title: ctrans("No items selected"),
            text: ctrans("Please select at least one item with quantity to resend"),
            type: "warning"
        });
        return;
    }

    if (sendMode.value === 'with_order' && props.send_with) {
        sendWithError.value = null
        if (!sendWithOrderId.value) {
            sendWithError.value = ctrans("Choose the order to send it with")
            loadingCreateReplacement.value = false
            return
        }
        axios.post(route(props.send_with.route.name, props.send_with.route.parameters), {
            delivery_note_items,
            reason: delivery_note_items[0]?.reason,
            private_notes: warehouseNote.value,
            send_with_order_id: sendWithOrderId.value,
        }).then(() => {
            const order = props.send_with?.orders.find(candidate => candidate.id === sendWithOrderId.value)
            sentWith.value = order?.reference ?? null
            quantityToResendData.value = {}
        }).catch((error) => {
            const errors = error.response?.data?.errors ?? {}
            sendWithError.value = Object.values(errors).flat()[0] as string ?? error.response?.data?.message ?? ctrans("Something went wrong")
        }).finally(() => {
            loadingCreateReplacement.value = false
        })
        return
    }

    const payload = { delivery_note_items, private_warehouse_note: warehouseNote.value };


    // Submit replacement request
    router[action.route.method](
        route(action.route.name, action.route.parameters),
        payload,
        {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Replacement delivery note created successfully"),
                    type: "success"
                });
                // Reset quantity data after successful submission
                quantityToResendData.value = {};
                loadingCreateReplacement.value = false
            },
            onError: (error) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: error.delivery_note_items || error.message || ctrans("Failed to create replacement delivery note"),
                    type: "error"
                });
            }, 
            onFinish: () => {
                loadingCreateReplacement.value = false
            }
        }
    );
};

</script>

<template>

    <Head :title="capitalize(title)" />

    <PageHeading :data="pageHead" isButtonGroupWithBorder>
        <template #button-action-replacement="{action}">
            <Button v-tooltip="isReplacementDisabled ? ctrans('Unable to save, some quantity is invalid') : isReasonMissing ? ctrans('Select a reason for each item') : ''" @click="() => onCreateReplacement(action)" :label="action.label" :icon="action.icon"
                :type="action.type" :disabled="isReplacementDisabled || isReasonMissing" :loading="loadingCreateReplacement" />
        </template>
    </PageHeading>

    <div v-if="alert?.status" class="p-2 pb-0">
        <AlertMessage :alert />
    </div>
    

    <div v-if="warning && showWarningMessage" class="p-1">
        <Message severity="warn" class="p-1 rounded-md border-l-4 border-yellow-500 bg-yellow-50 text-yellow-800"
            :closable="true" @close="showWarningMessage = false">
            <div class="flex items-start gap-3">
                <!-- Icon -->
                <FontAwesomeIcon :icon="faExclamationTriangle" class="text-yellow-500 w-4 h-4 flex-shrink-0" fixed-width />

                <!-- Main Content -->
                <div class="flex gap-2 flex-wrap items-center">
                    <!-- Warning Text -->
                    <div class="text-sm font-medium">
                        {{ warning?.text }}
                    </div>

                    <!-- Session Links in One Line -->
                    <div class="flex flex-wrap items-center gap-2 font-bold underline">
                        <template v-for="(item, idx) in warning?.picking_sessions" :key="idx">
                            <Link :href="route(item.route.name, item.route.parameters)" class="text-sm hover:underline">
                                {{ item.reference }}
                            </Link>
                        </template>
                    </div>
                </div>
            </div>
        </Message>
    </div>

    <div v-if="layout?.app?.environment === 'local'" class="relative">
        <Transition name="headlessui">
            <div class="p-2 grid grid-cols-2 sm:grid-cols-4 gap-y-2 gap-x-2 h-fit lg:max-h-64 w-full lg:justify-center border-b border-gray-300">
                <BoxNote v-for="(note, index) in notes?.note_list" :key="index + note.label" :noteData="note"
                    :updateRoute="routes.update" />
            </div>
        </Transition>
    </div>



    <BoxStatsDeliveryNote v-if="box_stats" :boxStats="box_stats" :routes :deliveryNote="delivery_note"
        :updateRoute="routes.update" :shipments @replace-all="onReplaceAll"
        isShowButtonReplaceAll
    />

    <div v-if="send_with" class="px-4 pt-3 flex flex-wrap items-center gap-3">
        <SegmentedToggle v-model="sendMode" :options="sendModeOptions" :aria-label="ctrans('How to send')" />
        <Select v-if="sendMode === 'with_order'" v-model="sendWithOrderId" :options="send_with.orders" optionValue="id"
            :optionLabel="(order) => `${order.reference} · ${order.state}`" :placeholder="ctrans('Choose order')" size="small" class="min-w-56" />
        <span v-if="sendWithError" class="text-sm text-red-600">{{ sendWithError }}</span>
        <span v-if="sentWith" class="text-sm text-green-700">
            <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
            {{ ctrans("Added to order :reference", { reference: sentWith }) }}
        </span>
    </div>

    <div class="px-4 pt-3">
        <label class="text-sm font-medium text-gray-700">{{ ctrans("Note to warehouse") }}</label>
        <textarea v-model="warehouseNote" rows="2" maxlength="4000" class="mt-1 w-full rounded-md border-gray-300 text-sm" :placeholder="ctrans('Leave empty to keep the order note')" />
    </div>

    <Tabs :current="currentTab" :navigation="tabs?.navigation" @update:tab="handleTabUpdate" />

    <div class="pb-12">
        <component :is="component" 
            :data="props[currentTab as keyof typeof props]" :tab="currentTab" :routes
            :state="delivery_note.state" :triggerReplaceAll="replaceAllTrigger" :reasons="replacement_reasons"
            @update:reason="handleReasonUpdate"
            @update:quantity-to-resend="handleQuantityToResendUpdate" 
            @validation-error="handleValidationError" />
    </div>


</template>
