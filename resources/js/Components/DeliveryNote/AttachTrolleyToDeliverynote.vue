<script setup lang="ts">
import { inject, ref, watch } from 'vue'
import Modal from '../Utils/Modal.vue'
import axios from 'axios'
import { routeType } from '@/types/route'
import { ctrans } from '@/Composables/useTrans'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import Button from '../Elements/Buttons/Button.vue'
import { Link, router } from '@inertiajs/vue3'
import LoadingIcon from '../Utils/LoadingIcon.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'

interface Trolley {
    id: number
    name: string
    current_delivery_note: {
        slug: string
        reference: string
    } | null
    current_picking_session: {
        slug: string
        reference: string
    } | null
}

const props = defineProps<{
    warehouse: {
        slug: string
    }
    deliveryNote?: {
        id: number
        slug: string
        reference: string
    }
    attachRoute?: routeType
    subtitle?: string
}>()
const layout = inject('layout', layoutStructure)

const isOpenModal = ref(false)
const errorMessage = ref<string | null>(null)

const listTrolleys = ref<Trolley[]>([])
const isLoadingFetch = ref(false)
const fetchTrolleysList = async () => {
    try {
        isLoadingFetch.value = true
        const response = await axios.get(
            route(
                'grp.json.available_trolleys.list',
                {
                    warehouse: props.warehouse.slug,
                }
            )
        )
        
        listTrolleys.value = response.data.data
    } catch (error: any) {
        errorMessage.value = error.message || ctrans("Please try again or contact administrator")
    } finally {
        isLoadingFetch.value = false
    }
}

const listUnavailableTrolleys = ref<Trolley[]>([])
const isLoadingFetchUnavailableTrolleys = ref(false)
const fetchUnavailableTrolleysList = async () => {
    try {
        isLoadingFetchUnavailableTrolleys.value = true
        const response = await axios.get(
            route(
                'grp.json.unavailable_trolleys.list',
                {
                    warehouse: props.warehouse.slug,
                }
            )
        )
        
        listUnavailableTrolleys.value = response.data.data
    } catch (error: any) {
        errorMessage.value = error.message || ctrans("Please try again or contact administrator")
    } finally {
        isLoadingFetchUnavailableTrolleys.value = false
    }
}

watch(isOpenModal, (newVal) => {
    if (newVal) {
        errorMessage.value = null
        fetchTrolleysList()
        fetchUnavailableTrolleysList()
    }
})

const selectedTrolley = ref<number | null>(null)
const isLoadingSubmitTrolley = ref<number|null|undefined>(undefined)
const submitSelectTrolley = (trolleyId?: number|null) => {
    // Section: Submit
    const url = props.attachRoute
        ? route(props.attachRoute.name, { ...props.attachRoute.parameters, trolley: trolleyId })
        : route('grp.models.delivery_note.trolleys.attach', { deliveryNote: props.deliveryNote?.id, trolley: trolleyId })

    router.patch(
        url,
        {
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                errorMessage.value = null
                isLoadingSubmitTrolley.value = trolleyId
            },
            onSuccess: () => {
                isOpenModal.value = false
            },
            onError: errors => {
                errorMessage.value = errors.trolley || ctrans("Failed to attach trolley")
            },
            onFinish: () => {
                isLoadingSubmitTrolley.value = undefined
            },
        }
    )
}

const getUrlPickingSession = (pickingSessionSlug: string) => {
    if (!pickingSessionSlug) {
        return '#'
    }

    return route('grp.org.warehouses.show.dispatching.picking_sessions.show', {
        organisation: layout.currentParams.organisation,
        warehouse: props.warehouse.slug,
        pickingSession: pickingSessionSlug
    })
}

const getUrlDeliveryNote = (deliveryNoteSlug: string) => {
    if (!deliveryNoteSlug) {
        return '#'
    }

    return route('grp.org.warehouses.show.dispatching.delivery_notes.show', {
        organisation: layout.currentParams.organisation,
        warehouse: props.warehouse.slug,
        deliveryNote: deliveryNoteSlug
    })
}
</script>

<template>
    <div>
        <slot name="default" :setOpenModal="() => isOpenModal = !isOpenModal">
            <Button
                :label="ctrans('Attach trolley')"
                @click="() => isOpenModal = true"
                icon="far fa-plus"
                type="dashed"
                size="xxs"
            />
        </slot>

        <Modal :isOpen="isOpenModal" width="w-full max-w-2xl" @onClose="isOpenModal = false">
            <div class="font-bold text-xl text-center">
                {{ ctrans("Select trolley to attach") }}
            </div>

            <div class="italic opacity-50 text-xs text-center" :class="errorMessage ? 'mb-3' : 'mb-8'">
                {{ subtitle ?? `${ctrans("Delivery Note")} ${deliveryNote?.reference}` }}
            </div>

            <div v-if="errorMessage" class="mb-5 text-center text-xs text-red-600">
                {{ errorMessage }}
            </div>

            <div class="mb-1">
                {{ ctrans("Available trolleys") }} ({{ isLoadingFetch ? '-' : listTrolleys.length }}):
            </div>
            <div class="h-64 overflow-y-auto border-b border-dashed border-gray-300 pb-4">
                <div class="grid grid-cols-6 gap-2">
                    <div
                        v-if="isLoadingFetch"
                        v-for="trolley in 6"
                        class="h-10 cursor-pointer py-0.5 px-2 border border-gray-300 text-sm rounded skeleton"
                        
                    />

                    <template v-else-if="listTrolleys.length">
                        <div
                            v-for="trolley in listTrolleys"
                            :key="trolley.id"
                            @click="() => submitSelectTrolley(trolley.id)"
                            class="cursor-pointer flex justify-between items-center py-0.5 px-2 border border-gray-300 text-sm rounded"
                            :class="isLoadingSubmitTrolley == trolley.id ? 'bg-[var(--theme-color-0)] opacity-70 text-[var(--theme-color-1)]' : 'bg-gray-50 hover:bg-gray-200'"
                        >
                            {{ trolley.name }}
                            <LoadingIcon v-if="isLoadingSubmitTrolley == trolley.id" />
                        </div>
                    </template>
                    
                    <!-- Section: no trolleys found -->
                    <div v-else class="flex items-center justify-center w-full col-span-3 pt-3">
                        <div class="text-center border-gray-200 p-14">
                            <h3 class="text-lg font-semibold tracking-wide pb-2">{{ ctrans("No trolleys found") }}</h3>
                            <a :href="route('grp.org.warehouses.show.dispatching.trolleys.create', {
                                    organisation: layout.currentParams.organisation,
                                    warehouse: props.warehouse.slug
                                })"
                                target="_blank"
                            >
                                <Button :label="ctrans('Create Trolley')" icon="fas fa-plus" size="xs" type="secondary" key="4">

                                </Button>
                            </a>

                        </div>
                    </div>
                </div>
            </div>

            <!-- Section: unavailable trolleys -->
            <div class="my-1 text-red-500 text-sm">
                {{ ctrans("Unavailable trolleys") }} ({{ isLoadingFetchUnavailableTrolleys ? '-' : listUnavailableTrolleys.length }}):
            </div>
            <div class="xh-64">
                <div class="grid grid-cols-4 gap-2">
                    <div
                        v-if="isLoadingFetchUnavailableTrolleys"
                        v-for="trolley in 6"
                        class="h-10 py-0.5 px-1 border border-gray-300 rounded-sm skeleton"
                    />

                    <template v-else-if="listUnavailableTrolleys.length">
                        <div
                            v-for="trolley in listUnavailableTrolleys"
                            :key="trolley.id"
                            class="py-0.5 px-1 bg-gray-300 border border-gray-400 text-xs rounded-sm whitespace-nowrap truncate"
                        >
                            {{ trolley.name }}
                            <span v-if="trolley.current_delivery_note" class="whitespace-nowrap">(<FontAwesomeIcon icon="fal fa-truck" class="opacity-70 mr-0.5" fixed-width aria-hidden="true" /><Link :href="getUrlDeliveryNote(trolley.current_delivery_note.slug)" class="font-bold opacity-60 hover:opacity-100 cursor-pointer">{{ trolley.current_delivery_note.reference }}</Link>)</span>
                            <span v-else-if="trolley.current_picking_session" class="whitespace-nowrap">(<Link :href="getUrlPickingSession(trolley.current_picking_session.slug)" class="font-bold opacity-60 hover:opacity-100 cursor-pointer">{{ trolley.current_picking_session.reference }}</Link>)</span>
                            <LoadingIcon v-if="isLoadingSubmitTrolley == trolley.id" />
                        </div>
                    </template>
                </div>
            </div>
        </Modal>
    </div>
</template>