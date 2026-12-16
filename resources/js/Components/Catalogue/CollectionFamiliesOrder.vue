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
import { faInfoCircle, faCheck } from "@fal"

interface CollectionFamilyOrderItem {
    id: number
    slug: string
    code: string
    name: string | null
    position: number | null
    department_name: string | null
    number_products: number
    created_at: string
    image_thumbnail?: any
}

const props = defineProps<{
    data: {
        data: CollectionFamilyOrderItem[] | { data: CollectionFamilyOrderItem[] }
        editable: boolean
        number_uncurated: number
        payload_key: string
        route_save_order: routeType
        is_master?: boolean
        follows_master?: boolean
        shop_settings_route?: routeType
    }
}>()

const rowsOf = (resource?: CollectionFamilyOrderItem[] | { data: CollectionFamilyOrderItem[] }): CollectionFamilyOrderItem[] =>
    Array.isArray(resource) ? resource : (resource?.data ?? [])

const families = ref<CollectionFamilyOrderItem[]>(rowsOf(props.data?.data))

const sortOptions = computed(() => [
    { key: "created_at", label: ctrans("New arrivals"), type: "date" as const, defaultDirection: "desc" as const },
    { key: "code", label: ctrans("Code"), type: "string" as const },
    { key: "name", label: ctrans("Name"), type: "string" as const },
    { key: "number_products", label: ctrans("Products"), type: "number" as const, defaultDirection: "desc" as const },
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
            { [props.data.payload_key]: families.value.map((family) => family.id) }
        )

        saveActive.value = false
        isSaved.value = true
    } catch (error: any) {
        errorMessage.value = error?.response?.data?.message || ctrans("Failed to save the families order")
    } finally {
        loadingOrder.value = false
    }
}

const onOrderChanged = (event: CollectionFamilyOrderItem[]) => {
    families.value = event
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
                        {{ ctrans("Families order in website") }}
                    </h3>
                    <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600 tabular-nums">{{ families.length }}</span>
                    <FontAwesomeIcon :icon="faInfoCircle" class="text-xs text-gray-400 hover:text-gray-600" fixed-width
                        v-tooltip="props.data?.is_master
                            ? ctrans('The order below is what the family blocks on the collection webpages of every shop following the master show. Families with no position follow in their department order.')
                            : ctrans('The order below is what the family blocks on the collection webpage show. Families with no position follow in their department order.')" />

                    <span v-if="props.data?.number_uncurated" class="text-xs text-gray-400">
                        · {{ ctrans(":count without position", { count: String(props.data.number_uncurated) }) }}
                    </span>
                </div>

                <div v-if="props.data?.follows_master" class="mt-1 text-xs text-amber-600">
                    {{ ctrans("This collection takes its families order from its master collection, so this list is read only. Turn off :setting in the shop settings to order it here.", { setting: ctrans("Collection Order In Website Follow Master") }) }}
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
                    data-track="action:collection_families_order_save"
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
                :data="families"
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
                        <span v-if="item.department_name" class="ml-1 text-xs text-gray-300">· {{ item.department_name }}</span>
                    </div>

                    <div class="hidden sm:block w-20 shrink-0 text-right text-xs text-gray-500 tabular-nums">
                        {{ item.number_products }} {{ ctrans("products") }}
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
                            {{ ctrans("No families found") }}
                        </div>
                        <div class="text-xs text-gray-500 mt-1 max-w-xs">
                            {{ ctrans("This collection has no active families yet.") }}
                        </div>
                    </div>
                </template>
            </SetOrderingPositionOfProduct>
        </div>
    </div>
</template>
