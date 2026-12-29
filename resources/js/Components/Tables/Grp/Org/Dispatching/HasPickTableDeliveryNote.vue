<!--
  Updated DeliveryNotesTable.vue - Now using the reusable NotesDisplay component
-->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { DeliveryNote } from "@/types/delivery-note"
import { DialogTitle } from "@headlessui/vue"
import type { Table as TableTS } from "@/types/Table"
import { inject, ref } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useFormatTime } from '@/Composables/useFormatTime'
import Icon from "@/Components/Icon.vue"
import { useLocaleStore } from "@/Stores/locale";
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import Modal from "@/Components/Utils/Modal.vue"
import { notify } from "@kyvg/vue3-notification"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
// Import the new NotesDisplay component
import NotesDisplay from "@/Components/NotesDisplay.vue"
import TableRowSelectCheckbox from "@/Components/Table/TableRowSelectCheckbox.vue"
import { faCertificate } from "@fas"
import { faMapMarkerAlt } from "@fal"

const props = defineProps<{
    data: TableTS,
    tab?: string
    selectedDeliveryNotes: Set<number>
}>()

const locale = useLocaleStore();
const layout = inject('layout', layoutStructure)

// Pick modal related code (unchanged)
const isModalPick = ref(null)
const isLoadingPick = ref(false)
const isErrorPicker = ref<string | null>(null)

const onClickPick = () => {
    if (!isModalPick.value?.employee_pick_route?.name) {
        console.error("No route name found for employee pick")
        return
    }

    router.patch(
        route(isModalPick.value.employee_pick_route.name, isModalPick.value.employee_pick_route.parameters),
        {},
        {
            onStart: () => {
                isLoadingPick.value = true
            },
            onError: (errors) => {
                isErrorPicker.value = errors.messages
                notify({
                    title: ctrans("Something went wrong"),
                    text: isErrorPicker.value,
                    type: "error",
                })
            },
            onSuccess: () => {
                isModalPick.value = null
            },
            onFinish: () => {
                isLoadingPick.value = false
            }
        }
    )
}

const onCheckedAll = ({ data, allChecked }) => {
    for (const row of data) {
        if (allChecked) {
            props.selectedDeliveryNotes.add(row.id)
        } else {
            props.selectedDeliveryNotes.delete(row.id)
        }
    }
}

// Route functions (unchanged)
const routeCurrent = route().current()
const routeParams = route().params
function deliveryNoteRoute(deliveryNote: DeliveryNote) {
    switch (routeCurrent) {
        case "shops.show.orders.show":
            return route(
                "shops.show.orders.show.delivery-notes.show",
                [routeParams["shop"], routeParams["order"], deliveryNote.slug])
        case "orders.show":
            return route(
                "orders.show,delivery-notes.show",
                [routeParams["order"], deliveryNote.slug])
        case "shops.show.delivery-notes.index":
            return route(
                "shops.show.delivery-notes.show",
                [deliveryNote.shop_id, deliveryNote.slug])
        case "grp.org.warehouses.show.dispatching.delivery-notes":
            return route(
                "grp.org.warehouses.show.dispatching.delivery_notes.show",
                [routeParams["organisation"], routeParams["warehouse"], deliveryNote.slug])
        case "grp.org.shops.show.ordering.delivery-notes.index":
            return route(
                "grp.org.shops.show.ordering.delivery-notes.show",
                [routeParams["organisation"], routeParams["shop"], deliveryNote.slug])
        case "grp.org.shops.show.ordering.orders.index":
            return route(
                "grp.org.shops.show.ordering.show.delivery-note.show",
                [routeParams["organisation"], routeParams["shop"], deliveryNote.slug])
        case "grp.org.shops.show.ordering.orders.show":
            return route(
                "grp.org.shops.show.ordering.orders.show.delivery-note",
                [routeParams["organisation"], routeParams["shop"], routeParams["order"], deliveryNote.slug])
        case "grp.org.shops.show.crm.customers.show.delivery_notes.index":
            return route(
                "grp.org.shops.show.crm.customers.show.delivery_notes.show",
                [routeParams["organisation"], routeParams["shop"], routeParams["customer"], deliveryNote.slug])
        case "grp.org.shops.show.crm.customers.show.orders.show":
            return route(
                "grp.org.shops.show.crm.customers.show.delivery_notes.show",
                [routeParams["organisation"], routeParams["shop"], routeParams["customer"], deliveryNote.slug])
        case "grp.overview.ordering.delivery_notes.index":
            return route(
                "grp.org.shops.show.crm.customers.show.delivery_notes.show",
                [deliveryNote.organisation_slug, deliveryNote.shop_slug, deliveryNote.customer_slug, deliveryNote.slug])
        default:
            return route(
                "grp.org.warehouses.show.dispatching.delivery_notes.show",
                [routeParams["organisation"], routeParams["warehouse"], deliveryNote.slug]);
    }
}

function pickingSessionRoute(id) {
    return route(
        "grp.majordomo.redirect_picking_session",
        [id])
}

function customerRoute(deliveryNote: DeliveryNote) {
    if (!deliveryNote.customer_slug) {
        return '#'
    }

    switch (routeCurrent) {
        case "grp.overview.ordering.delivery_notes.index":
            return route(
                "grp.org.shops.show.crm.customers.show",
                [deliveryNote.organisation_slug, deliveryNote.shop_slug, deliveryNote.customer_slug])
        case "grp.org.warehouses.show.dispatching.delivery-notes":
            return route(
                "grp.org.shops.show.crm.customers.show",
                [routeParams["organisation"], deliveryNote.shop_slug, deliveryNote.customer_slug])
        default:
            return route(
                "grp.org.shops.show.crm.customers.show",
                [routeParams["organisation"], deliveryNote.shop_slug, deliveryNote.customer_slug])
    }
}

const warehouseDaysClass = (days?: number | null) => {
    if (days == null) return 'text-gray-400'

    if (days <= 3) return 'text-gray-900'
    if (days <= 6) return 'text-amber-500 font-semibold'
    return 'text-red-600 font-bold'
}
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5" :isCheckBox="true" @onCheckedAll="(data) => onCheckedAll(data)"
        checkboxKey='id'>
        <template #checkbox="data">
            <div v-if="data?.data?.picking_sessions_count > 0">
                <span class="text-gray-400 text-center block">—</span>
            </div>

            <TableRowSelectCheckbox v-else :rowKey="data.data.id" :selection="selectedDeliveryNotes" />
        </template>


        <template #disable-checkbox>
            <div></div>
        </template>

        <template #cell(status)="{ item: deliveryNote }">
            <Icon :data="deliveryNote.state_icon" />
        </template>

        <template #cell(effective_weight)="{ item: deliveryNote }">
            {{ deliveryNote.effective_weight }}
        </template>

        <template #cell(reference)="{ item: deliveryNote }">
            <div class="flex flex-rows gap-2">
                <div class="flex gap-2 flex-wrap items-center">
                    <Link :href="deliveryNoteRoute(deliveryNote)" class="primaryLink">
                        {{ deliveryNote["reference"] }}
                    </Link>
                    <span
                        v-if="deliveryNote.handled_in_aurora"
                        v-tooltip="ctrans('Submitted in Aurora: process it in Aurora, not here')"
                        class="rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white">
                        {{ ctrans("Aurora") }}
                    </span>
                    <FontAwesomeIcon v-if="deliveryNote.is_premium_dispatch" v-tooltip="ctrans('Priority dispatch')"
                        icon="fas fa-star" class="text-yellow-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon
                        v-if="deliveryNote.is_customer_vip"
                        v-tooltip="ctrans('VIP Customer')"
                        :icon="faCertificate"
                        color="#191970"
                        fixed-width
                    />
                    <FontAwesomeIcon v-if="deliveryNote.has_extra_packing" v-tooltip="ctrans('Extra packing')"
                        icon="fas fa-box-heart" class="text-yellow-500" fixed-width aria-hidden="true" />
                    <NotesDisplay :item="deliveryNote" reference-field="reference" />
                    
                </div>
                <span
                    v-if="deliveryNote.is_collection"
                    class="border border-pink-500 text-pink-500 py-[0.15rem] px-[0.25rem] rounded-md ml-auto text-xs my-auto whitespace-nowrap"
                >
                    {{ ctrans('For collection') }}
                    <FontAwesomeIcon 
                        :icon="faMapMarkerAlt"
                        class="text-pink-500" fixed-width
                    />
                </span>
                <template v-if="deliveryNote.picking_sessions_count > 0 && deliveryNote.picking_session_ids">
                    <Link v-for="id in deliveryNote.picking_session_ids.split(',')" :key="id"
                        :href="pickingSessionRoute(id)" class="secondaryLink">
                        <FontAwesomeIcon icon="fab fa-stack-overflow" class="text-yellow-500" fixed-width
                            aria-hidden="true" />
                    </Link>
                </template>
            </div>
        </template>

        <template #cell(date)="{ item }">
            {{ useFormatTime(item.date, { formatTime: 'short-datetime' }) }}

            <span v-tooltip.top="item.number_of_days_in_warehouse + ' days in warehouse'" :class="[
                'inline-block w-8 text-right tabular-nums',
                warehouseDaysClass(item.number_of_days_in_warehouse)
            ]">
                [{{ item.number_of_days_in_warehouse }}]
            </span>
        </template>

        <template #cell(customer_name)="{ item: deliveryNote }">
            <Link :href="customerRoute(deliveryNote)" class="secondaryLink">
                {{ deliveryNote["customer_name"] }}
            </Link>
        </template>

        <template #cell(action)="{ item: deliveryNote }">
            <Button v-if="!deliveryNote.handled_in_aurora" @click="() => isModalPick = deliveryNote" type="secondary" :label="ctrans('Pick')" size="xs" />
        </template>
    </Table>

    <!-- Pick Modal (unchanged) -->
    <Modal :isOpen="!!isModalPick" @close="isModalPick = null, isErrorPicker = null" width="w-full max-w-lg">
        <div class="sm:flex sm:items-start w-full">
            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                <DialogTitle as="h3" class="text-base font-semibold">
                    {{ ctrans("Are you sure to pick the delivery?") }}
                </DialogTitle>
                <div class="mt-2">
                    <p class="text-sm text-gray-500">
                        {{ ctrans("This action will pick the delivery note") }} <strong>{{ isModalPick?.reference
                        }}</strong>
                        {{ ctrans('with') }} {{ isModalPick?.number_items }} {{ ctrans('items') }}
                    </p>
                </div>

                <div class="mt-5 sm:flex sm:flex-row-reverse gap-x-2">
                    <Button :loading="isLoadingPick" @click="() => onClickPick()" :label="ctrans('Yes')" full />
                    <Button type="tertiary" icccon="far fa-arrow-left" :label="ctrans('cancel')"
                        @click="() => (isModalPick = null)" />
                </div>

                <p v-if="isErrorPicker" class="mt-2 text-xs text-red-500 italic">
                    *{{ isErrorPicker }}
                </p>
            </div>
        </div>
    </Modal>
</template>
