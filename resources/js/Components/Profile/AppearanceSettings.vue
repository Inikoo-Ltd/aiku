<script setup lang="ts">
import { inject, onMounted, reactive, ref, watch } from "vue"
import axios from "axios"
import { debounce } from "lodash-es"
import { faDesktop, faMoon, faSun } from "@fal"
import AppTheme from "@/Components/Forms/Fields/AppTheme.vue"
import OrgThemes from "@/Components/Forms/Fields/OrgThemes.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { appearance, setAppearance, type Appearance } from "@/Composables/useAppearance"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { ctrans } from "@/Composables/useTrans"

const layout = inject("layout", layoutStructure)

const SAVED_FIELDS = ["app_theme", "org_themes", "hide_logo"] as const

const fields = ref<Record<string, any> | null>(null)
const form = reactive<Record<string, any>>({})
const error = ref("")

const attempt = async (action: () => Promise<unknown>) => {
    error.value = ""
    try {
        await action()
    } catch {
        error.value = ctrans("The view could not be changed")
    }
}

let saving: Promise<unknown> = Promise.resolve()
const save = (field: string) => (saving = saving.then(() => attempt(() => axios.patch(route("grp.models.profile.update"), { [field]: form[field] }))))

onMounted(() => attempt(async () => {
    const { data } = await axios.get(route("grp.profile.appearance"))
    form.app_theme = data.app_theme.value ?? [...layout.app.theme]
    form.org_themes = data.org_themes.value
    form.hide_logo = !!data.hide_logo.value
    SAVED_FIELDS.forEach((field) => watch(() => form[field], debounce(() => save(field), 400)))
    watch(() => form.hide_logo, (isHidden) => layout.user?.settings && (layout.user.settings.hide_logo = isHidden))
    fields.value = data
}))

const viewOptions = [
    { label: ctrans("Same as my device"), value: "system", icon: faDesktop },
    { label: ctrans("Light"), value: "light", icon: faSun },
    { label: ctrans("Dark"), value: "dark", icon: faMoon },
]
</script>

<template>
    <div class="space-y-5 text-sm text-gray-700">
        <p v-if="error" role="alert" class="text-xs text-red-600">{{ error }}</p>

        <SegmentedToggle :model-value="appearance" :options="viewOptions" :aria-label="ctrans('Light or dark')"
            @update:model-value="(choice) => attempt(() => setAppearance(choice as Appearance))" />

        <template v-if="fields">
            <section>
                <h3 class="mb-2 font-medium">{{ fields.app_theme.label }}</h3>
                <AppTheme :form="form" fieldName="app_theme" :fieldData="{}" />
            </section>
            <section v-if="fields.org_themes.options.organisations.length > 1">
                <h3 class="mb-2 font-medium">{{ fields.org_themes.label }}</h3>
                <OrgThemes :form="form" fieldName="org_themes" :options="fields.org_themes.options" :fieldData="{}" />
            </section>
            <label class="flex items-center justify-between gap-3 font-medium">
                {{ fields.hide_logo.label }}
                <Toggle v-model="form.hide_logo" />
            </label>
        </template>
        <LoadingIcon v-else-if="!error" />
    </div>
</template>
