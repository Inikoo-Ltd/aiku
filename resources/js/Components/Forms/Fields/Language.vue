<script setup lang="ts">
import { computed } from "vue"
import DataTable from "primevue/datatable"
import Column from "primevue/column"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"

library.add(faCheck)

interface LanguageOption {
    id: number
    code: string
    name: string
    native_name?: string | null
    flag?: string | null
}

const props = defineProps<{
    form: any
    fieldName: string
    options: Record<number, LanguageOption> | LanguageOption[]
    fieldData?: {
        noSaveButton?: boolean
    }
    submit?: () => void
}>()

const languages = computed(() => Object.values(props.options ?? {}).sort((a, b) => a.name.localeCompare(b.name)))
const selected = computed(() => languages.value.find((language) => language.id === Number(props.form[props.fieldName])) ?? null)

const pick = (language: LanguageOption) => {
    if (props.form.processing) {
        return
    }
    props.form[props.fieldName] = language.id
    if (props.fieldData?.noSaveButton) {
        props.submit?.()
    }
}
</script>

<template>
    <div class="w-full max-w-xl">
        <DataTable :value="languages" :selection="selected" selectionMode="single" dataKey="id" size="small"
            class="w-full text-sm" :pt="{ thead: { class: 'whitespace-nowrap' } }"
            @row-click="(event) => pick(event.data)">
            <Column :header="ctrans('Language')">
                <template #body="{ data }">
                    <span class="flex items-center gap-2 whitespace-nowrap font-medium" :lang="data.code">
                        <img v-if="data.flag" :src="`/flags/${data.flag}`" alt="" class="h-3 w-4 rounded-sm object-cover" />
                        <span v-else class="inline-block w-4" />
                        {{ data.native_name || data.name }}
                    </span>
                </template>
            </Column>
            <Column field="name" :header="ctrans('In English')" bodyClass="whitespace-nowrap text-gray-500" />
            <Column bodyClass="w-8 text-right">
                <template #body="{ data }">
                    <template v-if="selected?.id === data.id">
                        <LoadingIcon v-if="form.processing" />
                        <FontAwesomeIcon v-else icon="fas fa-check" class="text-green-600" fixed-width :aria-label="ctrans('Selected')" />
                    </template>
                </template>
            </Column>
        </DataTable>
        <p v-if="form.errors[fieldName]" class="mt-2 text-xs text-red-600">{{ form.errors[fieldName] }}</p>
    </div>
</template>
