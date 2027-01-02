<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { ref, computed } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTimes, faCheck } from "@fal"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faTimes, faCheck)

const props = defineProps<{
  show: boolean
}>()

const emit = defineEmits<{
  (e: "close"): void
  (e: "insert", table: { rows: number; columns: number; withHeader: boolean }): void
}>()

// reactive bridge for v-model:visible
const visible = computed({
  get: () => props.show,
  set: (val) => {
    if (!val) emit("close")
  },
})

const inputColumnsRef = ref<number>(3)
const inputRowsRef = ref<number>(3)
const inputWithHeaderRef = ref<boolean>(true)

function onSubmit() {
  emit("insert", {
    rows: inputRowsRef.value,
    columns: inputColumnsRef.value,
    withHeader: inputWithHeaderRef.value,
  })
  emit("close")
}
</script>

<template>
  <Dialog
    header="Create Table"
    v-model:visible="visible"
    modal
    :closable="false"
    style="width: 450px"
    class="p-fluid"
  >
    <form @submit.prevent="onSubmit" class="space-y-5">
      <div class="flex flex-row gap-4">
        <div class="flex-1">
          <label for="input-table-columns">{{ ctrans("Columns") }}</label>
          <InputNumber
            inputId="input-table-columns"
            v-model="inputColumnsRef"
            inputClass="w-full"
            :min="1"
            showButtons
          />
        </div>

        <div class="flex-1">
          <label for="input-table-rows">{{ ctrans("Rows") }}</label>
          <InputNumber
            inputId="input-table-rows"
            v-model="inputRowsRef"
            inputClass="w-full"
            :min="1"
            showButtons
          />
        </div>
      </div>

      <div class="flex items-center gap-3">
        <Toggle v-model="inputWithHeaderRef" inputId="with-header" />
        <label for="with-header" class="text-sm text-gray-700 select-none">
          {{ ctrans("Table Header") }}
        </label>
      </div>

      <div class="flex w-full gap-2 pt-3">
        <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
          <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
        </Button>
        <Button nativeType="submit" type="primary" full :label="ctrans('Create')">
          <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
        </Button>
      </div>
    </form>
  </Dialog>
</template>
