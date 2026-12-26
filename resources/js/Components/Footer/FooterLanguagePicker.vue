<script setup lang="ts">
import { computed, defineAsyncComponent, inject, ref } from "vue"
import { useForm } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faGlobe } from "@fal"
import Modal from "@/Components/Utils/Modal.vue"
import { ctrans } from "@/Composables/useTrans"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"

const LanguageList = defineAsyncComponent(() => import("@/Components/Forms/Fields/Language.vue"))

const locale = inject("locale", aikuLocaleStructure)

const languageName = computed(() => {
    const current = Object.values(locale.languageOptions).find(({ id }) => id === locale.language.id) ?? locale.language
    return current.native_name || current.name
})

const isOpen = ref(false)
const form = useForm<{ language_id: number | null }>({ language_id: null })

const open = () => {
    form.clearErrors()
    form.language_id = locale.language.id
    isOpen.value = true
}

const save = () => {
    form.patch(route("grp.models.profile.update"), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => window.location.reload(),
    })
}
</script>

<template>
    <button type="button" class="flex h-5 items-center gap-x-1 whitespace-nowrap leading-none text-slate-200 hover:text-white"
        v-tooltip="ctrans('Change language')" :aria-label="`${ctrans('Change language')}: ${languageName}`" data-track="footer:language" @click="open">
        <FontAwesomeIcon :icon="faGlobe" fixed-width aria-hidden="true" />
        {{ languageName }}
    </button>
    <Modal :isOpen="isOpen" width="w-full max-w-md" closeButton @onClose="isOpen = false">
        <h2 class="mb-3 text-sm font-semibold text-gray-600">{{ ctrans("Change language") }}</h2>
        <div class="-m-1 max-h-[60vh] min-h-40 overflow-y-auto px-1 pb-1">
            <LanguageList :form="form" fieldName="language_id" :options="locale.languageOptions" :fieldData="{ noSaveButton: true, stickySearch: true }" :submit="save" />
        </div>
    </Modal>
</template>
