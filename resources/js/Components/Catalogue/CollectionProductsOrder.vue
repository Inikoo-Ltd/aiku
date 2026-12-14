<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { Link } from "@inertiajs/vue3"
import SetOrderingPositionOfProduct from "@/Components/Master/SetOrderingPositionOfProduct.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@common/Components/Image.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle, faCheck, faFolder } from "@fal"

interface CollectionProductOrderItem {
    id: number
    slug: string
    code: string
    name: string | null
    position: number | null
    is_direct: boolean
    family_code: string | null
    available_quantity: number | null
    is_for_sale: boolean
    created_at: string
    image_thumbnail?: any
}

const props = defineProps<{
    data: {
        data: CollectionProductOrderItem[] | { data: CollectionProductOrderItem[] }
        editable: boolean
        number_uncurated: number
        payload_key: string
        route_save_order: routeType
        is_master?: boolean
        follows_master?: boolean
        shop_settings_route?: routeType
    }
}>()

const rowsOf = (resource?: CollectionProductOrderItem[] | { data: CollectionProductOrderItem[] }): CollectionProductOrderItem[] =>
    Array.isArray(resource) ? resource : (resource?.data ?? [])

const products = ref<CollectionProductOrderItem[]>(rowsOf(props.data?.data))

const sortOptions = computed(() => [
    { key: "created_at", label: ctrans("New arrivals"), type: "date" as const, defaultDirection: "desc" as const },
    ...(props.data?.is_master ? [] : [{ key: "available_quantity", label: ctrans("Stock"), type: "number" as const, defaultDirection: "desc" as const }]),
    { key: "code", label: ctrans("Code"), type: "string" as const },
    { key: "name", label: ctrans("Name"), type: "string" as const },
])

const saveActive = ref(false)
const loadingOrder = ref(false)
const isSaved = ref(false)
const errorMessage = ref<string | null>(null)

const saveOrder = async () => {
    if (!props.data?.editable) {
        return
    }

    loadingOrder.value = true
    errorMessage.value = null

    try {
        await axios.patch(
            route(props.data.route_save_order.name, props.data.route_save_order.parameters),
            { [props.data.payload_key]: products.value.map((product) => product.id) }
        )

        saveActive.value = false
        isSaved.value = true
    } catch (error: any) {
        errorMessage.value = error?.response?.data?.message || ctrans("Failed to save the products order")
    } finally {
        loadingOrder.value = false
    }
}

const onOrderChanged = (event: CollectionProductOrderItem[]) => {
    products.value = event
    saveActive.value = true
    isSaved.value = false
    errorMessage.value = null
}
</script>

<template>
    <div class="p-3 space-y-2">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-base font-semibold text-gray-700">
                        {{ ctrans("Products order in website") }}
                    </h3>
                    <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600 tabular-nums">{{ products.length }}</span>
                    <FontAwesomeIcon :icon="faInfoCircle" class="text-xs text-gray-400 hover:text-gray-600" fixed-width
                        v-tooltip="props.data?.is_master
                            ? ctrans('The order below is what the collection webpages of every shop following the master show under Recommended, their default sort. Products with no position follow, newest first.')
                            : ctrans('The order below is what the collection webpage shows under Recommended, its default sort. Products with no position follow, newest first.')" />

                    <span v-if="props.data?.number_uncurated" class="text-xs text-gray-400">
                        · {{ ctrans(":count without position", { count: String(props.data.number_uncurated) }) }}
                    </span>
                </div>

                <div v-if="props.data?.follows_master" class="mt-1 text-xs text-amber-600">
                    {{ ctrans("This collection takes its products order from its master collection, so this list is read only. Turn off :setting in the shop settings to order it here.", { setting: ctrans("Collection Product Order In Website Follow Master") }) }}
                    <Link
                        v-if="props.data?.shop_settings_route"
                        :href="route(props.data.shop_settings_route.name, props.data.shop_settings_route.parameters)"
                        class="underline">
                        {{ ctrans("Open shop settings") }}
                    </Link>
                </div>
            </div>

            <div v-if="props.data?.editable" class="flex flex-col items-end gap-1">
                <Button
                    :label="isSaved ? ctrans('Saved') : ctrans('Save')"
                    :disabled="!saveActive"
                    :loading="loadingOrder"
                    type="tertiary"
                    size="sm"
                    data-track="action:collection_products_order_save"
                    @click="saveOrder"
                >
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <p v-if="errorMessage" class="text-xs text-red-500">{{ errorMessage }}</p>
            </div>
        </div>

        <div class="bg-white border rounded-lg">
            <SetOrderingPositionOfProduct
                :data="products"
                :sort-options="sortOptions"
                :disabled="!props.data?.editable"
                list-max-height="60vh"
                dense
                @update:data="onOrderChanged"
            >
                <template #list-content="{ item }">
                    <Image :src="item.image_thumbnail" class="w-7 h-7 shrink-0 object-cover rounded" />

                    <div class="flex-1 min-w-0 truncate text-sm">
                        <span class="font-medium text-gray-800 whitespace-nowrap">{{ item.code }}</span>
                        <span class="ml-2 text-xs text-gray-400">{{ item.name }}</span>
                    </div>

                    <span v-if="!item.is_direct && item.family_code"
                        v-tooltip="ctrans('In the collection through its family')"
                        class="hidden sm:inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full bg-[var(--app-accent-soft)] px-2 py-0.5 text-[11px] text-[var(--app-accent-deep)]">
                        <FontAwesomeIcon :icon="faFolder" class="text-[9px]" fixed-width aria-hidden="true" />
                        {{ item.family_code }}
                    </span>

                    <span v-if="!item.is_for_sale" class="hidden sm:inline shrink-0 text-[11px] text-amber-600">
                        {{ ctrans("Not for sale") }}
                    </span>

                    <div v-if="item.available_quantity !== null" class="hidden sm:block w-16 shrink-0 text-right text-xs tabular-nums"
                        :class="item.available_quantity > 0 ? 'text-gray-500' : 'text-red-500'">
                        {{ item.available_quantity }}
                    </div>

                    <div class="hidden md:block w-24 shrink-0 text-right text-xs text-gray-400">
                        {{ useFormatTime(item.created_at) }}
                    </div>
                </template>

                <template #image-card="{ item }">
                    <Image :src="item.image_thumbnail" class="w-full h-20 object-cover rounded mb-1" />
                </template>

                <template #empty>
                    <div class="flex flex-col items-center justify-center text-center py-10 px-6 border border-dashed rounded-lg bg-gray-50">
                        <div class="text-sm font-semibold text-gray-700">
                            {{ ctrans("No products found") }}
                        </div>
                        <div class="text-xs text-gray-500 mt-1 max-w-xs">
                            {{ ctrans("This collection has no active products yet.") }}
                        </div>
                    </div>
                </template>
            </SetOrderingPositionOfProduct>
        </div>
    </div>
</template>
