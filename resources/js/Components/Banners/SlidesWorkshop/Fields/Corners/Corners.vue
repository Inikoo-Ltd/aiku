<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { ref, computed, inject, watch } from "vue"
import { get, isNull, cloneDeep } from "lodash-es"
import { faLock } from "@fas"
import { faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import CornersType from "./CornersType.vue"
import type { BlueprintFieldFocus } from "@/Composables/useBlueprintFieldFocus"

library.add(faLock, faTimes)

const props = defineProps<{
    modelValue: any
    fieldName: string | string[]
    options?: any
    fieldData?: {
        placeholder: string;
        readonly: boolean;
        copyButton: boolean;
    };
    common?: any;
}>();

const emits = defineEmits(["update:modelValue"])


const getNestedValue = (obj: any, keys: string[]) => {
    return keys.reduce((acc, key) => {
        if (acc && typeof acc === "object" && key in acc) return acc[key]
        return null
    }, obj)
}

const getFormValue = (data: any, fieldName: string | string[]) => {
    if (Array.isArray(fieldName)) return getNestedValue(data, fieldName)
    return data?.[fieldName]
}


const cornersValue = computed({
    get() {
        return props.modelValue || {}
    },
    set(val) {
        emits("update:modelValue", val)
    }
})



const section = ref<any>(null)


const cornersSection = computed(() => [
    {
        label: ctrans("Top left"),
        valueForm: get(cornersValue.value, "topLeft"),
        id: "topLeft",
    },
    {
        label: ctrans("Top middle"),
        valueForm: get(cornersValue.value, "topMiddle"),
        id: "topMiddle",
    },
    {
        label: ctrans("Top right"),
        valueForm: get(cornersValue.value, "topRight"),
        id: "topRight",
    },
    {
        label: ctrans("Bottom left"),
        valueForm: get(cornersValue.value, "bottomLeft"),
        id: "bottomLeft",
    },
    {
        label: ctrans("Bottom middle"),
        valueForm: get(cornersValue.value, "bottomMiddle"),
        id: "bottomMiddle",
    },
    {
        label: ctrans("Bottom right"),
        valueForm: get(cornersValue.value, "bottomRight"),
        id: "bottomRight",
    },
])

const cornerSideClick = (value: any) => {
    section.value = cloneDeep(value)
}

const isCornerLocked = (id: string) => {
    return Boolean(props.common && get(props.common, ["corners", id]) && !isNull(props.common.corners[id]))
}

/**
 * Opens the corner the user clicked on the banner instead of leaving them to
 * find it in the grid.
 */
const fieldFocus = inject<BlueprintFieldFocus | null>("bannerFieldFocus", null)

watch(
    () => fieldFocus?.token,
    () => {
        const cornerId = fieldFocus?.path?.split(".").pop()
        if (!cornerId) return

        const corner = cornersSection.value.find((item) => item.id === cornerId)
        if (!corner || isCornerLocked(corner.id)) return

        cornerSideClick(corner)
    },
    { immediate: true }
)

const updateFormValue = (newValue: any) => {
    if (!section.value) return;
    const newCorners = {
        ...cornersValue.value,
        [section.value.id]: newValue,
    }
    cornersValue.value = newCorners
}

const clear = (sec: any) => {
    const newCorners = cloneDeep(cornersValue.value)
    delete newCorners[section.value.id]

    cornersValue.value = newCorners
    section.value = null
}

</script>

<template>
    <div class="space-y-6">
        <!-- grid container -->
        <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <div class="grid grid-cols-3 gap-2">
                <div v-for="cornerSection in cornersSection" :key="cornerSection.id"
                    class="relative flex items-center justify-center rounded-lg border text-sm font-medium h-20 transition-all duration-150 select-none"
                    :class="[
                        isCornerLocked(cornerSection.id)
                            ? 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed opacity-70'
                            : get(section, 'id') === cornerSection.id
                                ? 'bg-amber-100 border-amber-400 text-amber-700 shadow-inner'
                                : 'bg-gray-50 border-gray-200 text-gray-500 hover:bg-amber-50 hover:border-amber-300 hover:text-gray-700 cursor-pointer'
                    ]" @click="isCornerLocked(cornerSection.id) ? null : cornerSideClick(cornerSection)">
                    <!-- locked -->
                    <div v-if="isCornerLocked(cornerSection.id)" class="flex flex-col items-center gap-1 text-xs">
                        <font-awesome-icon :icon="['fas', 'lock']" class="text-gray-400" fixed-width />
                        <span class="italic">{{ ctrans("Used in common") }}</span>
                    </div>

                    <!-- label -->
                    <span v-else class="capitalize tracking-wide">
                        {{ cornerSection.label }}
                    </span>
                </div>
            </div>
        </div>

        <!-- editor -->
        <div v-if="section" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <CornersType :modelValue="modelValue?.[section.id] || {}" :fieldData="fieldData"
                @update:modelValue="updateFormValue" @clear="clear" />
        </div>
    </div>
</template>
