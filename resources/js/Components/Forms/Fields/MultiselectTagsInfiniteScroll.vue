<script setup lang="ts">
import MultiSelect from '@/Components/Pure/MultiSelect.vue'
import { ref, computed } from 'vue'
import { ctrans } from '@/Composables/useTrans'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { library } from '@fortawesome/fontawesome-svg-core'
import Button from '@/Components/Elements/Buttons/Button.vue'
import Tag from '@/Components/Tag.vue'
import { faPlus } from '@fas'
import { faTrashAlt } from '@fal'

library.add(faPlus, faTrashAlt)

const props = defineProps<{
    form: any
    fieldName: string
    fieldData?: {
        options?: any[] | Record<string, any>
        labelProp?: string
        valueProp?: string
        descriptionProp?: string
        placeholder?: string
    }
}>()

// Modal ref
const _multiselect_tags = ref(null)

// Normalisasi options → selalu array
const normalizedOptions = computed(() => {
    const opts = props.fieldData?.options
    const labelProp = props.fieldData?.labelProp || 'name'
    const valueProp = props.fieldData?.valueProp || 'id'
    const descriptionProp = props.fieldData?.descriptionProp

    if (!opts) return []

    // Sudah array
    if (Array.isArray(opts)) return opts

    // Kalau object, ubah jadi array
    return Object.keys(opts).map(key => ({
        [valueProp]: opts[key][valueProp],
        [labelProp]: opts[key][labelProp],
        ...(descriptionProp ? { [descriptionProp]: opts[key][descriptionProp] } : {}),
    }))
})

// Attach/Detach options langsung di parent form
const formSelectedTags = computed({
    get: () => props.form[props.fieldName] || [],
    set: (val) => {
        props.form[props.fieldName] = val
    },
})

const filterFields = computed(() =>
    [props.fieldData?.labelProp || 'name', props.fieldData?.descriptionProp].filter(Boolean) as string[]
)

// Cari option by ID
const findTagById = (id: number | string) => {
    const valueProp = props.fieldData?.valueProp || 'id'
    return normalizedOptions.value.find((t) => String(t[valueProp]) === String(id))
}
</script>

<template>
    <div class="w-full max-w-md xpy-4">
        <!-- Selected tags -->
        <div v-if="formSelectedTags.length" class="flex flex-wrap mb-2 gap-x-2 gap-y-1">
            <Tag
                v-for="tagId in formSelectedTags"
                :key="tagId"
                :label="findTagById(tagId)?.[fieldData?.labelProp || 'name']"
                stringToColor
                style="cursor: pointer"
            >
                <template #closeButton>
                    <div
                        @click="formSelectedTags = formSelectedTags.filter((id) => id !== tagId)"
                        class="cursor-pointer bg-white/60 hover:bg-black/10 px-1 text-red-500 rounded-sm"
                    >
                        <FontAwesomeIcon icon="fal fa-trash-alt" class="text-xs" fixed-width aria-hidden="true" />
                    </div>
                </template>
            </Tag>
        </div>

        <!-- Multiselect -->
        <div v-if="normalizedOptions.length" class="w-full max-w-64">
            <MultiSelect
                ref="_multiselect_tags"
                v-model="formSelectedTags"
                :options="normalizedOptions"
                :optionLabel="fieldData?.labelProp || 'name'"
                :optionValue="fieldData?.valueProp || 'id'"
                :placeholder="fieldData?.placeholder || ctrans('Select Tags')"
                :maxSelectedLabels="3"
                :selectedItemsLabel="ctrans('{0} items selected')"
                filter
                :filterFields="filterFields"
                class="w-full md:w-80"
            >
                <template v-if="fieldData?.descriptionProp" #option="{ option }">
                    <div class="flex flex-col leading-tight">
                        <span>{{ option[fieldData?.labelProp || 'name'] }}</span>
                        <span v-if="option[fieldData.descriptionProp]" class="text-xs text-gray-500">
                            {{ option[fieldData.descriptionProp] }}
                        </span>
                    </div>
                </template>
                <template #footer>
                    <div class="cursor-pointer border-t border-gray-300 p-2 flex justify-center items-center text-center">
                        <Button
                            @click="() => (_multiselect_tags?.hide())"
                            :label="ctrans('Close')"
                            full
                            type="tertiary"
                        />
                    </div>
                </template>
            </MultiSelect>
        </div>

        <!-- Empty state -->
        <div v-else class="text-gray-400 text-sm italic">
            {{ ctrans('No options available') }}
        </div>
    </div>
</template>
