<script lang="ts">
import axios from "axios"

type PrinterOption = { label: string, value: string | number }

const printerRequests = new Map<string, Promise<PrinterOption[]>>()

const fetchPrinters = (url: string): Promise<PrinterOption[]> => {
  if (!printerRequests.has(url)) {
    printerRequests.set(url, axios.get(url).then(({ data }) => data).finally(() => printerRequests.delete(url)))
  }

  return printerRequests.get(url) as Promise<PrinterOption[]>
}
</script>

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown } from '@fas'
import { library } from "@fortawesome/fontawesome-svg-core"
import { ref, computed, onMounted } from "vue"
import Dialog from '@/Components/Utils/Dialog.vue'
import Tag from '@/Components/Tag.vue'
import InputText from '@/Components/Pure/InputText.vue'
import { ctrans } from "@/Composables/useTrans"

library.add(faChevronDown)

const props = defineProps<{
  form: any
  fieldName: any
  options: { label: string, value: string }[]
  fieldData: {
    placeholder?: string
    required?: boolean
    mode?: "multiple" | "single" | "tags"
    searchable?: boolean
    readonly?: boolean
    fetchRoute?: { name: string, parameters?: Record<string, unknown> }
  }
}>()

const fetchedOptions = ref<PrinterOption[] | null>(null)
const isLoadingOptions = ref(false)
const loadError = ref<string | null>(null)
const printerOptions = computed<PrinterOption[]>(() => fetchedOptions.value ?? props.options ?? [])

const loadOptions = async () => {
  if (!props.fieldData?.fetchRoute || fetchedOptions.value || isLoadingOptions.value) {
    return
  }
  isLoadingOptions.value = true
  loadError.value = null
  try {
    fetchedOptions.value = await fetchPrinters(route(props.fieldData.fetchRoute.name, props.fieldData.fetchRoute.parameters ?? {}))
  } catch {
    loadError.value = ctrans("The printers could not be loaded, open the list to try again")
  } finally {
    isLoadingOptions.value = false
  }
}

const showModal = ref(false)
const searchQuery = ref("")

onMounted(() => {
  loadOptions()
  if (props.fieldData?.required && !props.form[props.fieldName]) {
    props.form[props.fieldName] = props.fieldData.mode === "multiple"
      ? []
      : props.options?.[0]?.value
  }
})

const openModal = () => {
  showModal.value = true
  loadOptions()
}

const closeModal = () => {
  showModal.value = false
  searchQuery.value = ""
}

const filteredOptions = computed(() => {
  if (!searchQuery.value.trim()) return printerOptions.value
  return printerOptions.value.filter(option =>
    option.label.toLowerCase().includes(searchQuery.value.toLowerCase())
  )
})

const selectOption = (val: string) => {
  if (props.fieldData.mode === "multiple" || props.fieldData.mode === "tags") {
    const current = props.form[props.fieldName] || []
    if (current.includes(val)) {
      props.form[props.fieldName] = current.filter(v => v !== val)
    } else {
      props.form[props.fieldName] = [...current, val]
    }
  } else {
    props.form[props.fieldName] = val
    closeModal()
  }
}
</script>

<template>
  <div>
    <!-- Card view -->
    <div
      class="border rounded-lg p-4 flex justify-between items-center cursor-pointer hover:shadow-md transition"
      :class="form.errors[fieldName] ? 'border-red-500' : 'border-gray-300'"
      @click="openModal"
    >
      <div class="flex flex-wrap gap-2">
        <template v-if="Array.isArray(form[fieldName]) && form[fieldName].length">
          <Tag
            v-for="(val, idx) in form[fieldName]"
            :key="idx"
            :label="(printerOptions.find(o => o.value === val) || {}).label || val"
            :stringToColor="true"
            size="sm"
          />
        </template>
        <template v-else-if="form[fieldName]">
          {{ (printerOptions.find(o => o.value === form[fieldName]) || {}).label || form[fieldName] }}
        </template>
        <span v-else class="text-gray-400">{{ fieldData.placeholder ?? ctrans('Select an option') }}</span>
      </div>
      <FontAwesomeIcon icon="fas fa-chevron-down" class="text-gray-500" fixed-width />
    </div>

    <p v-if="form.errors[fieldName]" class="mt-2 text-sm text-red-600">
      {{ form.errors[fieldName] }}
    </p>
    <p v-else-if="loadError" class="mt-2 text-xs text-red-600">
      {{ loadError }}
    </p>

    <!-- PrimeVue Dialog -->
    <Dialog
      v-model:visible="showModal"
      modal
      :header="ctrans('Select printer')"
      :style="{ width: '35rem' }"
    >
    <div class="py-2">
      <InputText v-model="searchQuery" :placeholder="ctrans('Search...')" class="w-full mb-3" />

      <p v-if="isLoadingOptions && !printerOptions.length" class="py-6 text-center text-sm text-gray-500">{{ ctrans("Loading printers…") }}</p>
      <p v-else-if="loadError" class="py-6 text-center text-xs text-red-600">{{ loadError }}</p>

      <!-- Options list -->
      <div class="grid gap-2 overflow-y-auto" style="max-height: 300px;">
        <button
          v-for="option in filteredOptions"
          :key="option.value"
          @click="selectOption(option.value)"
          class="p-3 border rounded-md text-left hover:bg-gray-100 flex justify-between items-center"
          :class="{
            'bg-gray-100 border-gray-400':
              Array.isArray(form[fieldName])
                ? form[fieldName].includes(option.value)
                : form[fieldName] === option.value
          }"
        >
          <span>{{ option.label }}</span>
          <span
            v-if="Array.isArray(form[fieldName])
              ? form[fieldName].includes(option.value)
              : form[fieldName] === option.value"
            class="text-gray-700 font-bold"
          >
            ✔
          </span>
        </button>
      </div>

    </div>
      

      <template #footer>
        <button
          class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300"
          @click="closeModal"
        >
          {{ ctrans("Close") }}
        </button>
      </template>
    </Dialog>
  </div>
</template>
