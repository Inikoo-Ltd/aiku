<!--
  - Author Louis Perez
  - Created on 11-12-2026-15h-45m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { CHAT_CATEGORIES_PER_SECTION, withinCategoryLimit } from "@/Composables/useChatCategories"

library.add(faCheck, faTimes)

const props = defineProps<{
    sectionLabel: string
    create: (name: string) => boolean
}>()

const visible = defineModel<boolean>("visible", { default: false })

const name = ref("")
watch(name, (typed) => (name.value = withinCategoryLimit(typed ?? "")))
const error = ref<string | null>(null)

watch(visible, (isOpen) => {
    if (!isOpen) return
    name.value = ""
    error.value = null
})

const submit = () => {
    if (!name.value.trim()) return
    if (!props.create(name.value)) {
        error.value = ctrans("You can have at most :count categories here.", { count: String(CHAT_CATEGORIES_PER_SECTION) })
        return
    }
    visible.value = false
}
</script>

<template>
    <Dialog v-model:visible="visible" modal dismissable-mask :header="ctrans('New category in :section', { section: sectionLabel })" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }">
        <form class="space-y-2" @submit.prevent="submit">
            <label class="block text-sm text-gray-700">
                <span>{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                <InputText v-model="name" autofocus class="mt-1 w-full" :aria-label="ctrans('Category name')" />
            </label>
            <p class="text-xs text-gray-500">{{ ctrans("Only you see your categories, on every device you use Verba on.") }}</p>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </form>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Create')" :disabled="!name.trim()" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
