<script setup lang="ts">
import { ctrans } from '@/Composables/useTrans'

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faDotCircle, faUnlink, faExclamationTriangle, faUndo, faPlus, faSeedling, faTrash } from "@fal"
import { faBan, faDotCircle as fasDotCircle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ref, inject, nextTick } from 'vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { router } from '@inertiajs/vue3'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import PureMultiselectInfiniteScroll from '@/Components/Pure/PureMultiselectInfiniteScroll.vue'
import { StockLocation, StockManagementRoutes } from '@/types/Inventory/StocksManagement'
import { notify } from '@kyvg/vue3-notification'
import { stockLocation } from '@/types/StockLocation'
library.add(faDotCircle, fasDotCircle, faUnlink, faExclamationTriangle, faUndo, faPlus, faSeedling, faTrash)

const layout = inject('layout', layoutStructure)

const props = defineProps<{
    locations: StockLocation[]
    routes: StockManagementRoutes
}>()

const emits = defineEmits(['close'])

const isLoadingAddNewLocation = ref(false)
const onAddNewLocation = () => {
    // Section: Submit
    router.post(
        route(props.routes.associate_location_route.name, {
            ...props.routes.associate_location_route.parameters,
            location: newLocation.value?.id
        }),
        {
            
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => { 
                isLoadingAddNewLocation.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully add new location :xlocation", { xlocation: newLocation.value?.code || 'no_code' }),
                    type: "success"
                })
                newLocation.value = null
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to add new location"),
                    type: "error"
                })
            },
            onFinish: () => {
                emits('close')
                isLoadingAddNewLocation.value = false
            },
        }
    )
}

const newLocation = ref<stockLocation | null>(null)

const locationSelectRef = ref()

const focusLocationSelect = async () => {
    await nextTick()

    const multiselect = locationSelectRef.value?.multiselectRef

    if (!multiselect?.$el) return

    const input = multiselect.$el.querySelector('.multiselect-search')

    input?.focus()
}

defineExpose({
    focusLocationSelect
})
</script>

<template>
    <div class="flex flex-col min-h-0 max-h-[65vh]">
        <!-- V-FOR 1: Existing locations -->
        <div class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden flex flex-col gap-y-3 pr-4 pb-3">
            <template v-if="props.locations.length > 0">
                <div class="grid grid-cols-7 gap-x-3 items-center gap-2 border-b pb-2 pt-1 font-semibold sticky top-0 z-10 bg-white">
                    <div class="col-span-2 flex items-center gap-x-2 font-semibold">
                        {{ ctrans("Location code") }}
                    </div>
                    <div class="col-span-5 text-end font-semibold">
                        {{ ctrans("Current stock") }}
                    </div>
                </div>
                <div v-for="(loc, idx) in props.locations" :key="'existing-' + loc.id"
                    class="grid grid-cols-7 gap-x-3 items-center gap-2 border-b pb-2">
                    <div class="col-span-2 flex items-center gap-x-2">
                        {{ loc.code }}
                    </div>
                    <div class="col-span-5 text-end tabular-nums">
                        {{ Number(loc.quantity) }}
                    </div>
                </div>
            </template>
            <div
                v-else
                class="flex flex-col items-center justify-center text-center py-10 border border-dashed border-gray-300 rounded-lg"
            >
                <div class="text-gray-600 font-medium">
                    {{ ctrans("No locations available") }}
                </div>

                <div class="text-sm text-gray-400 mt-1">
                    {{ ctrans("You haven't added any locations yet") }}
                </div>
            </div>
        </div>

        <hr class="shrink-0 border-t border-gray-300 border-dashed mt-4">

        <!-- Add new location section -->
        <div class="shrink-0 border-gray-200 mt-3">
            <div class="text-sm font-medium text-gray-600 mb-2">{{ ctrans("Add New Location") }}</div>
            <div class="flex gap-x-2 items-center">
                <div class="flex-1">
                    <PureMultiselectInfiniteScroll
                        ref="locationSelectRef"
                        v-model="newLocation"
                        :fetchRoute="routes.location_route"
                        object
                        labelProp="code"
                        autofocus
                    />
                </div>

                <Button
                    @click="() => onAddNewLocation()"
                    :disabled="!newLocation"
                    :loading="isLoadingAddNewLocation"
                    :label="ctrans('Add')"
                    icon="fal fa-plus"
                    size="lg"
                />
            </div>
        </div>
        <!-- Section: buttons -->
        <div class="shrink-0 relative flex gap-x-2 isolate z-30 pt-3 mt-4 border-t bg-white">
            <Button :label="ctrans('Cancel')" type="tertiary" icon="far fa-arrow-left" @click="() => emits('close')" />
        </div>

    </div>
</template>