<script setup lang="ts">
import { computed, inject, onMounted, reactive, ref, watch } from "vue"
import axios from "axios"
import { debounce } from "lodash-es"
import { faDesktop, faMoon, faSun } from "@fal"
import AppearanceMockup, { type AppearancePart } from "@/Components/Profile/AppearanceMockup.vue"
import AppTheme from "@/Components/Forms/Fields/AppTheme.vue"
import ChatTheme from "@/Components/Forms/Fields/ChatTheme.vue"
import OrganisationColourPicker from "@/Components/Profile/OrganisationColourPicker.vue"
import Toggle from "@/Components/Pure/Toggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { appearance, setAppearance, type Appearance } from "@/Composables/useAppearance"
import { useSidebarColour } from "@/Composables/useSidebarColour"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useOrganisationColours, type OrganisationOption } from "@/Composables/useOrganisationColours"
import { ctrans } from "@/Composables/useTrans"

const layout = inject("layout", layoutStructure)
const { sidebar, sidebarError, saveSidebar } = useSidebarColour()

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
const queue = (action: () => Promise<unknown>) => (saving = saving.then(() => attempt(action)))
const save = (field: string) => queue(() => axios.patch(route("grp.models.profile.update"), { [field]: form[field] }))

onMounted(() => attempt(async () => {
    const { data } = await axios.get(route("grp.profile.appearance"))
    form.app_theme = data.app_theme.value ?? [...layout.app.theme]
    form.org_themes = data.org_themes.value
    form.hide_logo = !!data.hide_logo.value
    SAVED_FIELDS.forEach((field) => watch(() => form[field], debounce(() => save(field), 400)))
    watch(() => form.hide_logo, (isHidden) => layout.user?.settings && (layout.user.settings.hide_logo = isHidden))
    fields.value = data
}))

const part = ref<AppearancePart>("left")
const partLabels = { left: ctrans("Left menu and accents"), verba: "Verba", right_bar: ctrans("Right bar") }

const organisations = computed<OrganisationOption[]>(() => fields.value?.org_themes.options.organisations ?? [])
const { isEnabled: hasOrganisationColours, colourOf, setColour, setAllColours, onPickColour } = useOrganisationColours(() => form, "org_themes", () => organisations.value)
const organisationId = ref<number | null>(null)
const organisation = computed(() => (part.value === "left" && organisations.value.find(({ id }) => id === organisationId.value)) || null)
const shownColourOf = (id: number) => (hasOrganisationColours.value ? colourOf(id) : undefined)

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
            @update:model-value="(choice) => queue(() => setAppearance(choice as Appearance))" />

        <template v-if="fields">
            <AppearanceMockup v-model="part" v-model:organisationId="organisationId" :labels="partLabels"
                :organisations="organisations" :colourOf="shownColourOf" @sameForAll="setAllColours" />
            <h3 class="-mb-3 font-medium" aria-live="polite">{{ organisation?.label ?? partLabels[part] }}</h3>
            <div class="sm:min-h-48">
                <OrganisationColourPicker v-if="organisation" :key="organisation.id" :colour="shownColourOf(organisation.id)"
                    @choose="(colour) => setColour(organisation!.id, colour)" @pick="(picked) => onPickColour(organisation!.id, picked)" />
                <AppTheme v-else-if="part === 'left'" class="sm:!grid-cols-5" :form="form" fieldName="app_theme" :fieldData="{}" />
                <ChatTheme v-else :key="part" class="!max-w-none sm:!grid-cols-5" :asRightBar="part === 'right_bar'"
                    :form="sidebar" :fieldName="part === 'right_bar' ? 'right_bar_theme' : 'chat_theme'" :submit="() => queue(saveSidebar)" />
            </div>
            <p v-if="sidebarError" role="alert" class="text-xs text-red-600">{{ sidebarError }}</p>
            <label class="flex w-fit items-center gap-3 font-medium">
                {{ fields.hide_logo.label }}
                <Toggle v-model="form.hide_logo" size="sm" />
            </label>
        </template>
        <LoadingIcon v-else-if="!error" />
    </div>
</template>
