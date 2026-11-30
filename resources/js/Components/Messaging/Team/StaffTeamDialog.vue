<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { useForm } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import InputText from "primevue/inputtext"
import MultiSelect from "primevue/multiselect"
import Select from "primevue/select"
import ColorPicker from "primevue/colorpicker"
import FileUpload from "primevue/fileupload"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffTeamCrest, { type StaffTeamCrestData } from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import { ctrans } from "@/Composables/useTrans"

export type StaffTeamRow = {
    id: number
    ulid: string
    name: string
    job_position_codes: string[]
    organisation_ids: number[] | null
    region: string | null
    parent_id: number | null
    crest: StaffTeamCrestData
    logo: object | null
    members: number
    is_archived: boolean
}

const props = defineProps<{
    team: StaffTeamRow | null
    jobPositions: Array<{ code: string; name: string }>
    organisations: Array<{ id: number; name: string }>
    crestIcons: string[]
}>()

const visible = defineModel<boolean>("visible", { default: false })

const fileKey = ref(0)

const form = useForm({
    name: "",
    job_position_codes: [] as string[],
    organisation_ids: [] as number[],
    crest: { colour: "#7c5cff", icon: null as string | null, initials: "" },
    logo: null as File | null,
    is_archived: false,
})

watch(visible, (isVisible) => {
    if (!isVisible) {
        return
    }
    form.clearErrors()
    fileKey.value++
    form.name = props.team?.name ?? ""
    form.job_position_codes = [...(props.team?.job_position_codes ?? [])]
    form.organisation_ids = [...(props.team?.organisation_ids ?? [])]
    form.crest = { colour: props.team?.crest?.colour ?? "#7c5cff", icon: props.team?.crest?.icon ?? null, initials: props.team?.crest?.initials ?? "" }
    form.logo = null
    form.is_archived = props.team?.is_archived ?? false
})

const colourHex = computed({
    get: () => form.crest.colour.replace("#", ""),
    set: (value: string) => (form.crest.colour = "#" + value),
})

const iconOptions = computed(() => props.crestIcons.map((icon) => ({ value: icon, label: icon.replace("-", " ") })))

const otherError = computed(() => Object.entries(form.errors).find(([field]) => !["name", "job_position_codes", "organisation_ids", "logo"].includes(field))?.[1])

const canSave = computed(() => (props.team || form.name.trim() !== "") && form.job_position_codes.length > 0 && !form.processing)

const submit = () => {
    const url = props.team ? route("grp.chat.staff.settings.teams.update", props.team.ulid) : route("grp.chat.staff.settings.teams.store")
    form.transform(({ name, crest, logo, is_archived, job_position_codes, organisation_ids }) => ({
        job_position_codes,
        organisation_ids: organisation_ids.length ? organisation_ids : "",
        ...(props.team
            ? { is_archived }
            : { name, crest: { ...crest, initials: crest.initials.trim() }, ...(logo ? { logo } : {}) }),
    })).post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (visible.value = false),
    })
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="team ? ctrans('Edit :name', { name: team.name }) : ctrans('New V·Team')" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <div v-if="team" class="flex items-center gap-3">
                <StaffTeamCrest :name="team.name" :crest="team.crest" :logo="team.logo" :region="team.region" :size="48" />
                <p class="text-xs text-gray-500">{{ ctrans("The members choose the name, the crest and independence by vote in the team room.") }}</p>
            </div>
            <div v-else class="flex items-center gap-3">
                <StaffTeamCrest :name="form.name" :crest="form.crest" :size="48" />
                <label class="flex flex-1 flex-col gap-1">
                    <span class="font-medium text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.name" :placeholder="ctrans('CS team')" maxlength="64" class="w-full" />
                    <span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span>
                </label>
            </div>

            <label class="flex flex-col gap-1">
                <span class="font-medium text-gray-700">{{ ctrans("Job positions") }} <span class="text-red-500">*</span></span>
                <MultiSelect v-model="form.job_position_codes" :options="jobPositions" option-label="name" option-value="code" filter display="chip" :placeholder="ctrans('Who is in the team')" class="w-full" />
                <span class="text-xs text-gray-500">{{ ctrans("Everyone holding one of these job positions is in, nobody else. To add someone, give them the job position.") }}</span>
                <span v-if="form.errors.job_position_codes" class="text-xs text-red-600">{{ form.errors.job_position_codes }}</span>
            </label>

            <label class="flex flex-col gap-1">
                <span class="font-medium text-gray-700">{{ ctrans("Organisations") }}</span>
                <MultiSelect v-model="form.organisation_ids" :options="organisations" option-label="name" option-value="id" display="chip" :placeholder="ctrans('Group-wide')" class="w-full" />
                <span v-if="form.errors.organisation_ids" class="text-xs text-red-600">{{ form.errors.organisation_ids }}</span>
            </label>

            <div v-if="!team" class="grid grid-cols-[auto_1fr_6rem] items-end gap-3">
                <div class="flex flex-col gap-1">
                    <span class="font-medium text-gray-700">{{ ctrans("Colour") }}</span>
                    <div class="flex h-[2.6rem] items-center"><ColorPicker v-model="colourHex" format="hex" :aria-label="ctrans('Colour')" /></div>
                </div>
                <label class="flex flex-col gap-1">
                    <span class="font-medium text-gray-700">{{ ctrans("Crest") }}</span>
                    <Select v-model="form.crest.icon" :options="iconOptions" option-label="label" option-value="value" show-clear :placeholder="ctrans('Initials')" class="w-full">
                        <template #option="{ option }">
                            <span class="flex items-center gap-2 capitalize">
                                <FontAwesomeIcon v-if="option.value" :icon="'fal fa-' + option.value" fixed-width aria-hidden="true" />
                                {{ option.label }}
                            </span>
                        </template>
                    </Select>
                </label>
                <label v-if="!form.crest.icon" class="flex flex-col gap-1">
                    <span class="font-medium text-gray-700">{{ ctrans("Initials") }}</span>
                    <InputText v-model="form.crest.initials" maxlength="3" class="w-full uppercase" />
                </label>
            </div>

            <div v-if="!team" class="flex flex-col gap-1">
                <span class="font-medium text-gray-700">{{ ctrans("Logo (optional)") }}</span>
                <div class="flex items-center gap-3">
                    <FileUpload :key="fileKey" mode="basic" accept="image/*" :max-file-size="2097152" :auto="false" custom-upload :choose-label="ctrans('Upload a logo instead')" @select="(event) => (form.logo = event.files[0] ?? null)" />
                </div>
                <span v-if="form.errors.logo" class="text-xs text-red-600">{{ form.errors.logo }}</span>
            </div>

            <p v-if="otherError" class="text-xs text-red-600" role="alert">{{ otherError }}</p>

            <label v-if="team" class="flex items-center gap-2 text-gray-700">
                <ToggleSwitch v-model="form.is_archived" />
                {{ ctrans("Archived: everyone is taken out and keeps the messages up to then") }}
            </label>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="team ? ctrans('Save') : ctrans('Create V·Team')" :loading="form.processing" :disabled="!canSave" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
