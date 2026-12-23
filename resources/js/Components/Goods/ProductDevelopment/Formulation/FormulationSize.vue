<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Modal from "@/Components/Utils/Modal.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import PureInputNumber from "@/Components/Pure/PureInputNumber.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faPencil, faTimes } from "@fal"

export interface ScalableIngredient {
    id: number
    code: string
    description: string | null
    unit: string
    quantity: number
    is_whole: boolean
}

export interface Size {
    volume: number | null
    weight: number | null
    can_edit: boolean
    ingredients: ScalableIngredient[]
    route: routeType
}

const props = defineProps<{
    size: Size
    code: string
    only: string[]
}>()

const label = computed(() => [props.size.volume ? `${props.size.volume} ml` : null, props.size.weight ? `${props.size.weight} g` : null].filter(Boolean).join(" · "))

const isOpen = ref(false)
const volume = ref<number | null>(null)
const weight = ref<number | null>(null)
const scaled = ref<Record<number, boolean>>({})
const saving = ref(false)
const errors = ref<Record<string, string>>({})

const measure = computed<"volume" | "weight">(() => props.size.volume ? "volume" : "weight")
const factor = computed(() => {
    const before = props.size[measure.value]
    const after = measure.value === "volume" ? volume.value : weight.value

    return before && after && before !== after ? after / before : null
})

const unitLabels: Record<string, string> = { kilogram: "kg", liter: "L" }
const formatQuantity = (quantity: number) => Number(quantity.toFixed(6)).toString()
const scaledIds = computed(() => factor.value === null ? [] : props.size.ingredients.filter((ingredient) => scaled.value[ingredient.id]).map((ingredient) => ingredient.id))

function open() {
    volume.value = props.size.volume
    weight.value = props.size.weight
    scaled.value = Object.fromEntries(props.size.ingredients.map((ingredient) => [ingredient.id, !ingredient.is_whole]))
    errors.value = {}
    isOpen.value = true
}

function save() {
    router.patch(route(props.size.route.name, props.size.route.parameters), {
        net_volume: volume.value || null,
        net_weight: weight.value || null,
        scale_raw_material_ids: scaledIds.value,
    }, {
        preserveScroll: true,
        only: props.only,
        onStart: () => { saving.value = true; errors.value = {} },
        onFinish: () => saving.value = false,
        onSuccess: () => isOpen.value = false,
        onError: (validationErrors) => errors.value = validationErrors,
    })
}
</script>

<template>
    <div class="mt-0.5 flex items-center gap-1 text-sm text-gray-600">
        <span class="whitespace-nowrap">{{ ctrans("Size of one unit") }}: <span v-if="label" class="font-medium text-gray-900">{{ label }}</span><span v-else class="text-amber-700">{{ ctrans("not set") }}</span></span>
        <button v-if="size.can_edit" type="button" class="flex h-6 w-6 items-center justify-center rounded text-gray-400 hover:bg-gray-100 hover:text-gray-700" :aria-label="ctrans('Change the size of :sku', { sku: code })" data-track="action:formulation-size" @click="open">
            <FontAwesomeIcon :icon="faPencil" class="text-xs" fixed-width aria-hidden="true" />
        </button>

        <Modal :isOpen="isOpen" width="w-full max-w-md" @onClose="isOpen = false">
            <form class="space-y-4 text-sm" @submit.prevent="save">
                <h3 class="text-sm font-semibold text-gray-600">{{ ctrans("Size of one unit of :sku", { sku: code }) }}</h3>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Volume") }}</span>
                        <PureInputNumber v-model="volume" suffix="ml" :minValue="0" step="1" autofocus />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Weight without packaging") }}</span>
                        <PureInputNumber v-model="weight" suffix="g" :minValue="0" step="1" />
                    </label>
                </div>
                <p class="text-xs text-gray-600">{{ ctrans("Enter one or both. It is the size on the label and on the product.") }}</p>
                <div v-if="size.ingredients.length && factor !== null">
                    <p class="mb-1.5">{{ ctrans("Tick the ingredients that change with the size (× :factor)", { factor: String(Number(factor.toFixed(4))) }) }}</p>
                    <div class="max-h-64 divide-y divide-gray-100 overflow-y-auto rounded border border-gray-200">
                        <label v-for="ingredient in size.ingredients" :key="ingredient.id" class="flex cursor-pointer items-center gap-2 px-2 py-1.5">
                            <PureCheckbox v-model="scaled[ingredient.id]" />
                            <span class="min-w-0 flex-1 truncate"><span class="font-medium text-gray-900">{{ ingredient.code }}</span> <span class="text-gray-600">{{ ingredient.description }}</span></span>
                            <span class="whitespace-nowrap tabular-nums text-gray-700">
                                <template v-if="scaled[ingredient.id]"><span class="text-gray-400 line-through">{{ formatQuantity(ingredient.quantity) }}</span> {{ formatQuantity(ingredient.quantity * factor) }}</template>
                                <template v-else>{{ formatQuantity(ingredient.quantity) }}</template>
                                {{ unitLabels[ingredient.unit] ?? ingredient.unit }}
                            </span>
                        </label>
                    </div>
                    <p v-if="scaledIds.length" class="mt-1 text-xs text-amber-700">{{ ctrans("The recipe changes, so an approved formulation needs a new trial run.") }}</p>
                </div>
                <p v-if="Object.keys(errors).length" class="text-xs text-red-600">{{ Object.values(errors)[0] }}</p>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                        <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Save')" :loading="saving" :disabled="!volume && !weight" nativeType="submit">
                        <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </form>
        </Modal>
    </div>
</template>
