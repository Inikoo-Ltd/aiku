<!--
    -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
    -  Github: aqordeon
    -  Created: Mon, 13 September 2024 11:24:07 Bali, Indonesia
    -  Copyright (c) 2024, Vika Aqordi
-->

<script setup lang="ts">
import { faArrowDown, faDebug, faClipboardListCheck, faUndoAlt, faHandHoldingBox, faListOl } from "@fal";
import { faSkull } from "@fas";
import { library } from "@fortawesome/fontawesome-svg-core";
import { onMounted } from "vue";
import BoxStatPallet from "@/Components/Pallet/BoxStatPallet.vue"
import ShipmentSection from "@/Components/Warehouse/DeliveryNotes/ShipmentSection.vue"
import StaffChatContextButtons from "@/Components/Messaging/StaffChatContextButtons.vue"
import { ctrans } from "@/Composables/useTrans"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faIdCardAlt, faEnvelope, faPhone, faGift, faBoxFull, faWeight, faCube, faBarcodeRead, faPrint } from "@fal"
import { faCubes, faPeopleArrows } from "@fas"
import { router, usePage } from "@inertiajs/vue3"
import { computed, inject, ref, toRaw } from "vue"
import { set } from 'lodash-es'
import { notify } from "@kyvg/vue3-notification"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import Skeleton from '@/Components/Pure/Skeleton.vue';
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Fieldset from "@/Components/Pure/Fieldset.vue"
import Select from "@/Components/Pure/Select.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import { parcelPresetsOf, findParcelPreset, applyParcelPreset } from "@/Composables/useParcelPresets"
import Icon from "@/Components/Icon.vue"
import axios from "axios"
import PageHeading from "./Headings/PageHeading.vue";

library.add(
    faIdCardAlt, faEnvelope, faPhone, faGift, faBoxFull, faWeight, faCube, faCubes,
    faPrint, faBarcodeRead, faSkull, faArrowDown, faDebug, faClipboardListCheck,
    faUndoAlt, faHandHoldingBox, faListOl, faPeopleArrows
);

const props = defineProps<{
    deliveryNote: {
        delivery_note_reference: any
        delivery_note_id: any
        delivery_note_state: any
        state: any
        delivery_note_private_warehouse_note?: string | null
    }
}>()

const emits = defineEmits<{
    (e: 'SuccsesUpdateState'): void
}>()

const data = ref(null)
const shipments = ref(null)
const isLoading = ref(true)
const locale = inject('locale', aikuLocaleStructure)

const pageHead = {
    title: props?.deliveryNote?.delivery_note_reference,
    model: "Delivery Note",
    icon: {
        icon: "fal fa-truck",
        title: "delivery note"
    },
}

// Section: Parcels
const isLoadingSubmitParcels = ref(false)
const isModalParcels = ref(false)
const parcelsCopy = ref()
const onDeleteParcel = (index: number) => {
    parcelsCopy.value.splice(index, 1)
}

// Parcel dimensions are needed to pack anything but dropshipping (HELP-3169), so they can be entered before packing too
const statesWithParcels = ['handling', 'picked', 'packing', 'packed', 'dispatched', 'finalised']
const statesWithEditableParcels = ['handling', 'picked', 'packing', 'packed']
const isCollection = computed(() => Boolean(data.value?.delivery_note?.is_collection))
const isDropshipping = computed(() => data.value?.delivery_note?.shop_type === 'dropshipping')
const newParcel = () => isDropshipping.value
    ? { weight: null, dimensions: [5, 5, 5] }
    : { weight: null, dimensions: [null, null, null] }
const isParcelMissingDimensions = (parcel) => !isDropshipping.value
    && ![0, 1, 2].every(index => Number(parcel?.dimensions?.[index]) > 0)
const isParcelsMissingForPacking = computed(() => !isDropshipping.value
    && ['handling', 'picked', 'packing'].includes(data.value?.delivery_note?.state)
    && (!data.value?.delivery_note?.parcels?.length || data.value.delivery_note.parcels.some(isParcelMissingDimensions)))
const onOpenModalParcels = () => {
    const parcels = (data.value?.delivery_note?.parcels || []).map(parcel => ({ ...parcel, dimensions: [...(parcel.dimensions || [null, null, null])] }))
    parcelsCopy.value = parcels.length ? parcels : [newParcel()]
    isModalParcels.value = true
}

const onSubmitParcels = () => {
    router.patch(route('grp.models.delivery_note.update', {
        deliveryNote: props?.deliveryNote?.delivery_note_id
    }), {
        parcels: parcelsCopy.value,
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => isLoadingSubmitParcels.value = true,
        onSuccess: () => {
            isModalParcels.value = false
            data.value.delivery_note.parcels = parcelsCopy.value
            set(listError, 'box_stats_parcel', false)
        },
        onError: () => {
            notify({
                title: ctrans("Something went wrong."),
                text: ctrans("Failed to add Shipment. Please try again or contact administrator."),
                type: "error",
            })
        },
        onFinish: () => isLoadingSubmitParcels.value = false
    })
}

const listError = inject('listError', {})

const getDataDeliveryNote = async () => {
    if (props.deliveryNote?.delivery_note_id) {
        isLoading.value = true
        try {
            const response = await axios.get(route('grp.json.mini_delivery_note', {
                deliveryNote: props.deliveryNote.delivery_note_id,
            }), {
                headers: { Accept: 'application/json' },
            })
            data.value = response.data
            parcelsCopy.value = response.data.delivery_note.parcels || []
        } catch (error) {
            console.error('❌ Error:', error)
        } finally {
            isLoading.value = false
        }
    }
}

const getDataShipment = async () => {
    if (props.deliveryNote?.delivery_note_id) {
        isLoading.value = true
        try {
            const response = await axios.get(route('grp.json.mini_delivery_note_shipments', {
                deliveryNote: props.deliveryNote.delivery_note_id,
            }), {
                headers: { Accept: 'application/json' },
            })
            shipments.value = response.data
        } catch (error) {
            console.error('❌ Error:', error)
        } finally {
            isLoading.value = false
        }
    }
}

const onSuccessPacked = () => {
    props.deliveryNote.delivery_note_state = 'packed'
    getDataDeliveryNote()
    getDataShipment()
}

// 🔁 Finalise + Packed Button Logic (router)
const loadingFinal = ref(false)

const handleFinaliseAndDispatch = (routeName = 'grp.models.delivery_note.state.finalise_and_dispatch') => {
    if (!props.deliveryNote?.delivery_note_id) return

    loadingFinal.value = true
    router.patch(
        route(routeName, {
            deliveryNote: props.deliveryNote.delivery_note_id,
        }),
        {},
        {
            onError: (e) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: e.message || ctrans("Please try again later or contact administrator."),
                    type: "error",
                })
            },
            onFinish: () => loadingFinal.value = false,
            onSuccess: () => emits('SuccsesUpdateState'),
        }
    )
}


const handleSetAsPacked = async () => {
    if (!props.deliveryNote?.delivery_note_id) return

    loadingFinal.value = true
    try {
        await axios.patch(
            route('grp.models.delivery_note.state.packed', {
                deliveryNote: props.deliveryNote.delivery_note_id,
            }),
            {},
            {
                headers: {
                    Accept: 'application/json',
                },
            }
        )

        onSuccessPacked()
    } catch (error) {
        console.error('❌ Failed to set as packed:', error)
        notify({
            type: "error",
            title: ctrans("Failed"),
            text: error?.response?.data?.message ?? ctrans("Unable to set delivery note as packed."),
        })
    } finally {
        loadingFinal.value = false
    }
}


onMounted(() => {
    getDataDeliveryNote()
    getDataShipment()
})
</script>

<template>
    <div class="min-h-[350px]  max-h-[500px] overflow-auto">

    <PageHeading v-if="props.deliveryNote" :data="pageHead" isButtonGroupWithBorder :key="props.deliveryNote?.state">
        <template #other>
            <StaffChatContextButtons
                v-if="props.deliveryNote?.delivery_note_id"
                :context="{
                    context_type: 'DeliveryNote',
                    context_id: Number(props.deliveryNote.delivery_note_id),
                    audiences: [{ key: 'crm', label: ctrans('Ask CRM') }],
                }"
                class="mr-3"
            />

            <Button v-if="data?.delivery_note?.can_work && props.deliveryNote?.delivery_note_id && props.deliveryNote.delivery_note_state === 'packed'"
                type="save" :label="isCollection ? ctrans('Finalise for collection') : ctrans('Finalise and Dispatch')" :loading="loadingFinal"
                @click="() => isCollection ? handleFinaliseAndDispatch('grp.models.delivery_note.state.finalised') : handleFinaliseAndDispatch()" />

            <Button v-if="data?.delivery_note?.can_work && isCollection && props.deliveryNote?.delivery_note_id && props.deliveryNote.delivery_note_state === 'finalised'"
                type="save" :label="ctrans('Set as collected')" :loading="loadingFinal" @click="() => handleFinaliseAndDispatch('grp.models.delivery_note.state.dispatched')" />

            <Button v-if="data?.delivery_note?.can_work && props.deliveryNote?.delivery_note_id && (props.deliveryNote.delivery_note_state === 'handling' || props.deliveryNote.delivery_note_state === 'picked' || props.deliveryNote.delivery_note_state === 'packing')"
                type="save" :label="ctrans('Set as packed')" size="sm" class="mx-3 whitespace-nowrap" :loading="loadingFinal"
                @click="handleSetAsPacked" />
        </template>
    </PageHeading>

    <div v-if="props.deliveryNote?.delivery_note_private_warehouse_note?.trim()"
        class="my-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-gray-800">
        <div class="text-sm font-semibold">{{ ctrans("Note from customer service") }}</div>
        <div class="whitespace-pre-line break-words text-base">{{ props.deliveryNote.delivery_note_private_warehouse_note.trim() }}</div>
    </div>

    <div v-if="isLoading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 gap-4 py-4">
        <div v-for="n in 2" :key="n" class="p-4 border border-gray-200 rounded-lg shadow-sm space-y-4">
            <Skeleton height="1.25rem" width="60%" class="rounded" />
            <Skeleton height="1.25rem" width="80%" class="rounded" />
            <Skeleton height="1.25rem" width="80%" class="rounded" />
            <Skeleton height="1.25rem" width="80%" class="rounded" />
        </div>
    </div>

    <div v-if="!isLoading && data" class="grid grid-cols-1 md:grid-cols-2 gap-4 border-t border-gray-200 pt-4">
        <!-- Box 1: Shipping -->
        <BoxStatPallet class="p-4 space-y-2 border rounded-lg shadow-sm bg-white">
            <h3 class="text-base font-semibold text-gray-800 mb-2">{{ ctrans("Shipping") }}</h3>

            <div v-if="isCollection" class="border border-purple-300 p-4 rounded-lg bg-purple-50 text-sm font-semibold text-purple-700 flex items-center gap-2">
                <FontAwesomeIcon icon="fas fa-people-arrows" fixed-width aria-hidden="true" />
                {{ ctrans("For Collection, do not ship") }}
            </div>

            <div v-else-if="data.delivery_note?.delivery_address">
                <div class="border border-gray-300 p-4 rounded-lg bg-gray-50 space-y-2 text-sm text-gray-700">
                    <div v-if="data.delivery_note.customer_client">
                        <p><strong>{{ ctrans("Name") }}:</strong> {{ data.delivery_note.customer_client.contact_name || data.delivery_note.customer_client.name }}</p>
                        <p v-if="data.delivery_note.customer_client.email"><strong>{{ ctrans("Email") }}:</strong> {{ data.delivery_note.customer_client.email }}</p>
                        <p v-if="data.delivery_note.customer_client.phone"><strong>{{ ctrans("Phone") }}:</strong> {{ data.delivery_note.customer_client.phone }}</p>
                    </div>
                    <div v-html="data.delivery_note.delivery_address.formatted_address" class="text-gray-600 text-sm"></div>
                </div>
            </div>

            <div v-else class="text-gray-500 italic">
                {{ ctrans("No shipping information available.") }}
            </div>

            <div class="border-t border-gray-200 pt-3 mt-3 text-sm">
                <div class="flex justify-between py-1">
                    <span>{{ ctrans("Company Name") }}:</span>
                    <span class="font-medium">{{ data.delivery_note?.customer.company_name }}</span>
                </div>
                <div class="flex justify-between py-1">
                    <span>{{ ctrans("Customer") }}:</span>
                    <span class="font-medium text-right">
                        {{ data.delivery_note?.customer.contact_name }}
                        <span v-if="data.delivery_note?.customer.reference" class="text-gray-500">
                            #{{ data.delivery_note.customer.reference }}
                        </span>
                    </span>
                </div>
            </div>
        </BoxStatPallet>

        <!-- Box 2: Delivery Note -->
        <BoxStatPallet class="p-4 space-y-2 border rounded-lg shadow-sm bg-white">
            <h3 class="text-base font-semibold text-gray-800 mb-2">{{ ctrans("Delivery Note") }}</h3>

            <div class="space-y-1 text-sm text-gray-700">
                <div v-if="data.delivery_note?.picker?.contact_name">
                    <dl class="border-l-4 border-indigo-300 bg-indigo-100 pl-2 py-1">
                        <dt>{{ ctrans("Picker") }}:</dt>
                        <dd class="text-gray-600">{{ data.delivery_note.picker.contact_name }}</dd>
                    </dl>
                </div>

                <dl class="flex items-center gap-2">
                    <dt><Icon :data="data.delivery_note?.state_icon" /></dt>
                    <dd class="text-gray-600">{{ data.delivery_note.state_label }}</dd>
                </dl>

                <dl class="flex items-center gap-2">
                    <dt><FontAwesomeIcon icon="fal fa-cube" class="text-gray-500" fixed-width /></dt>
                    <dd>{{ locale.number(data.delivery_note.products?.number_items || 0) }} items</dd>
                </dl>

                <dl class="flex items-center gap-2">
                    <dt><FontAwesomeIcon icon="fal fa-weight" class="text-gray-500" fixed-width /></dt>
                    <dd>{{ locale.number(data.delivery_note?.products.estimated_weight) || '-' }} kg</dd>
                </dl>

                <div v-if="statesWithParcels.includes(data.delivery_note?.state)">
                    <div class="flex justify-between items-center text-sm">
                        <div class="font-medium text-gray-700">
                            {{ ctrans("Parcels") }} ({{ data.delivery_note?.parcels?.length ?? 0 }})
                        </div>
                        <div v-if="data.delivery_note?.can_work && statesWithEditableParcels.includes(data.delivery_note?.state)"
                            class="text-gray-500 cursor-pointer hover:text-gray-700"
                            @click="onOpenModalParcels">
                            {{ data.delivery_note?.parcels?.length ? ctrans("Edit") : ctrans("Add") }}
                            <FontAwesomeIcon :icon="data.delivery_note?.parcels?.length ? 'fal fa-pencil' : 'fas fa-plus'" size="sm" fixed-width />
                        </div>
                    </div>
                    <ul class="list-disc pl-4 mt-1 text-gray-600 text-xs space-y-0.5">
                        <li v-for="(parcel, idx) in data.delivery_note?.parcels" :key="idx">
                            {{ parcel.weight ? `${parcel.weight} kg` : ctrans('not weighed') }}
                            <span v-if="isParcelMissingDimensions(parcel)" class="text-red-500">({{ ctrans("dimensions missing") }})</span>
                            <span v-else>({{ parcel.dimensions?.join('×') }} cm)</span>
                        </li>
                    </ul>
                    <div v-if="isParcelsMissingForPacking" class="mt-1 text-xs text-red-500">
                        {{ ctrans("Add parcels with their dimensions before setting as packed") }}
                    </div>
                </div>

                <div v-if="!isCollection && ['packed', 'dispatched', 'finalised'].includes(data.delivery_note?.state) && props.deliveryNote">
                    <div :class="usePage()?.props?.errors?.shipment ? 'errorShake' : ''">
                        <ShipmentSection
                            :shipments="shipments?.shipment?.shipments ?? []"
                            :shipments_routes="shipments?.shipment?.shipments_routes"
                            :shipper_directive="shipments?.shipment?.shipper_directive"
                            :address="data?.delivery_note?.address"
                            @addSuccsess="getDataShipment()"
                            @editAddressSuccsess="getDataDeliveryNote()"
                            @deleteSuccsess="getDataShipment()"
                            :shipping_fields_update_route="{
                                name: 'grp.models.delivery_note.update_shipping_fields_retry_store_shipping',
                                parameters: {
                                    deliveryNote: props.deliveryNote.delivery_note_id
                                }
                            }"
                        />
                    </div>
                    <p v-if="usePage()?.props?.errors?.shipment" class="mt-2 text-red-500 text-xs italic">
                        *{{ usePage()?.props?.errors?.shipment }}
                    </p>
                </div>
            </div>
        </BoxStatPallet>
    </div>

</div>


    <Modal :isOpen="isModalParcels" @onClose="isModalParcels = false" width="w-full max-w-xl">
        <div class="text-center font-bold mb-4">
            {{ ctrans('Add shipment') }}
        </div>

        <div>
            <Fieldset :legend="`${ctrans('Parcels')} (${parcelsCopy?.length})`">
                <!-- Header Row -->
                <div class="grid grid-cols-12 items-center gap-x-6 mb-2">
                    <div class="flex justify-center">
                    </div>

                    <div class="col-span-2 flex items-center space-x-1">
                        <FontAwesomeIcon icon="fal fa-weight" class="" fixed-width aria-hidden="true" />
                        <span>kg</span>
                    </div>
                    <div class="col-span-9 flex items-center space-x-1">
                        <FontAwesomeIcon icon="fal fa-ruler-triangle" class="" fixed-width aria-hidden="true" />
                        <span>cm</span>
                    </div>
                </div>

                <!--  -->
                <div class="grid gap-y-1 max-h-64 overflow-y-auto pr-2">
                    <TransitionGroup v-if="parcelsCopy?.length" name="list">
                        <div v-for="(parcel, parcelIndex) in parcelsCopy" :key="parcelIndex"
                            class="grid grid-cols-12 items-center gap-x-6">
                            <div @click="() => onDeleteParcel(parcelIndex)" class="flex justify-center">
                                <FontAwesomeIcon icon="fal fa-trash-alt"
                                    class="text-red-400 hover:text-red-600 cursor-pointer" fixed-width
                                    aria-hidden="true" />
                            </div>
                            <div class="col-span-2 flex items-center space-x-2">
                                <InputNumber :min="0.001" v-model="parcel.weight" class="w-16" size="small"
                                    placeholder="0" fluid />
                            </div>
                            <div class="col-span-9 flex items-center gap-x-1 font-light">
                                <InputNumber :min="0.001" v-model="parcel.dimensions[0]" class="w-16" size="small"
                                    placeholder="0" fluid />
                                <div class="text-gray-400">x</div>
                                <InputNumber :min="0.001" v-model="parcel.dimensions[1]" class="w-16" size="small"
                                    placeholder="0" fluid />
                                <div class="text-gray-400">x</div>
                                <InputNumber :min="0.001" v-model="parcel.dimensions[2]" class="w-16" size="small"
                                    placeholder="0" fluid />
                                <Select
                                    :modelValue="findParcelPreset(parcel.dimensions, parcelPresetsOf(shipments?.shipment?.parcel_presets))"
                                    :options="parcelPresetsOf(shipments?.shipment?.parcel_presets)"
                                    optionLabel="label"
                                    :placeholder="ctrans('Preset size')"
                                    size="small"
                                    class="ml-1 w-36 shrink-0 text-xs"
                                    @change="(e) => applyParcelPreset(parcel, e.value)"
                                />
                            </div>
                        </div>
                    </TransitionGroup>
                    <div v-else class="text-center text-gray-400">
                        {{ ctrans('No parcels') }}
                    </div>
                </div>

                <!-- Repeat for more rows -->
                <div class=" grid grid-cols-12 mt-2">
                    <div></div>
                    <div @click="() => parcelsCopy.push(newParcel())"
                        class="hover:bg-gray-200 cursor-pointer border border-dashed border-gray-400 col-span-11 text-center py-1.5 text-xs rounded">
                        <FontAwesomeIcon icon="fas fa-plus" class="text-gray-500" fixed-width aria-hidden="true" />
                        {{ ctrans("Add another parcel") }}
                    </div>
                </div>
            </Fieldset>

            <div v-if="parcelsCopy?.some(isParcelMissingDimensions)" class="mt-3 text-xs text-red-500">
                {{ ctrans("Enter length, width and height of every parcel, they are needed to set as packed") }}
            </div>
            <div class="flex justify-end mt-3">
                <Button :style="'save'" :loading="isLoadingSubmitParcels" :label="'save'" xdisabled="
							!formTrackingNumber.shipping_id || !(formTrackingNumber.shipping_id.api_shipper ? true : formTrackingNumber.tracking_number)
						" full @click="() => onSubmitParcels()" />
            </div>
        </div>
    </Modal>

</template>
