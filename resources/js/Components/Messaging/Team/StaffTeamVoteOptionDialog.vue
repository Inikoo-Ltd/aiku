<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { useForm } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Select from "@/Components/Pure/Select.vue"
import ColorPicker from "@/Components/Pure/ColorPicker.vue"
import FileUpload from "primevue/fileupload"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffTeamCrest, { type StaffTeamCrestData } from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import { ctrans } from "@/Composables/useTrans"

export type VoteKind = "name" | "crest" | "independence"

const props = defineProps<{
    kind: VoteKind
    teamUlid: string
    teamName: string | null
    teamCrest: StaffTeamCrestData
    crestIcons: string[]
    referendumId?: number | null
    organisation?: { id: number; name: string } | null
}>()

const emit = defineEmits<{ (e: "saved"): void }>()

const visible = defineModel<boolean>("visible", { default: false })

const fileKey = ref(0)

const form = useForm({
    name: "",
    region: "",
    crest: { colour: "#7c5cff", icon: null as string | null, initials: "" },
    logo: null as File | null,
})

watch(visible, (isVisible) => {
    if (!isVisible) {
        return
    }
    form.clearErrors()
    fileKey.value++
    form.name = ""
    form.region = ""
    form.crest = { colour: props.teamCrest?.colour ?? "#7c5cff", icon: props.teamCrest?.icon ?? null, initials: props.teamCrest?.initials ?? "" }
    form.logo = null
})

const colourHex = computed({
    get: () => form.crest.colour.replace("#", ""),
    set: (value: string) => (form.crest.colour = "#" + value),
})

const iconOptions = computed(() => props.crestIcons.map((icon) => ({ value: icon, label: icon.replace("-", " ") })))

const header = computed(() => {
    const proposing = !props.referendumId
    if (props.kind === "name") {
        return proposing ? ctrans("Propose a new name") : ctrans("Add a name to the vote")
    }
    if (props.kind === "crest") {
        return proposing ? ctrans("Propose a new crest") : ctrans("Add a crest to the vote")
    }
    return proposing ? ctrans("Propose independence for :organisation", { organisation: props.organisation?.name ?? "" }) : ctrans("Add a region name to the vote")
})

const otherError = computed(() => Object.entries(form.errors).find(([field]) => !["name", "region", "logo"].includes(field))?.[1])

const canSave = computed(() => !form.processing && (props.kind === "name" ? form.name.trim() !== "" : props.kind === "independence" ? form.region.trim() !== "" : true))

const submit = () => {
    const url = props.referendumId
        ? route("grp.chat.staff.team-votes.options.store", props.referendumId)
        : route("grp.chat.staff.conversations.team-votes.store", props.teamUlid)
    form.transform(({ name, region, crest, logo }) => ({
        ...(props.referendumId ? {} : { kind: props.kind }),
        ...(props.kind === "independence" && !props.referendumId ? { organisation_id: props.organisation?.id } : {}),
        ...(props.kind === "name" ? { name: name.trim() } : {}),
        ...(props.kind === "independence" ? { region: region.trim() } : {}),
        ...(props.kind === "crest" ? { crest: { ...crest, initials: crest.initials.trim() }, ...(logo ? { logo } : {}) } : {}),
    })).post(url, {
        forceFormData: props.kind === "crest",
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            visible.value = false
            emit("saved")
        },
    })
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="header" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <p v-if="kind === 'independence' && !referendumId" class="text-gray-700">{{ ctrans(":organisation would get its own V·Team, :team plus the region badge, with the same job positions and crest, just for the people working there. :team stays for everyone, for announcements. Only the people of :organisation vote.", { organisation: organisation?.name ?? "", team: teamName ?? "" }) }}</p>
            <p class="text-xs text-gray-500">{{ ctrans("Others can add their options until tomorrow, then everyone who may vote has a day. Most votes wins, even with one vote; a tie changes nothing.") }}</p>

            <label v-if="kind === 'name'" class="flex flex-col gap-1">
                <span class="font-medium text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                <InputText v-model="form.name" maxlength="64" class="w-full" />
                <span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span>
            </label>

            <label v-if="kind === 'independence'" class="flex flex-col gap-1">
                <span class="font-medium text-gray-700">{{ ctrans("Region") }} <span class="text-red-500">*</span></span>
                <InputText v-model="form.region" maxlength="12" :placeholder="ctrans('Region, e.g. UK')" class="w-full" />
                <span class="text-xs text-gray-500">{{ teamName }} {{ form.region }}</span>
                <span v-if="form.errors.region" class="text-xs text-red-600">{{ form.errors.region }}</span>
            </label>

            <template v-if="kind === 'crest'">
                <div class="flex items-end gap-3">
                    <StaffTeamCrest :name="teamName" :crest="form.crest" :size="48" />
                    <div class="flex flex-col gap-1">
                        <span class="font-medium text-gray-700">{{ ctrans("Colour") }}</span>
                        <div class="flex h-[2.6rem] items-center"><ColorPicker v-model="colourHex" format="hex" :aria-label="ctrans('Colour')" /></div>
                    </div>
                    <label class="flex flex-1 flex-col gap-1">
                        <span class="font-medium text-gray-700">{{ ctrans("Crest") }}</span>
                        <Select v-model="form.crest.icon" :options="iconOptions" option-label="label" option-value="value" show-clear :placeholder="ctrans('Initials')" class="w-full">
                            <template #option="{ option }">
                                <span class="flex items-center gap-2 capitalize">
                                    <FontAwesomeIcon :icon="'fal fa-' + option.value" fixed-width aria-hidden="true" />
                                    {{ option.label }}
                                </span>
                            </template>
                        </Select>
                    </label>
                    <label v-if="!form.crest.icon" class="flex w-20 flex-col gap-1">
                        <span class="font-medium text-gray-700">{{ ctrans("Initials") }}</span>
                        <InputText v-model="form.crest.initials" maxlength="3" class="w-full uppercase" />
                    </label>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="font-medium text-gray-700">{{ ctrans("Logo (optional)") }}</span>
                    <FileUpload :key="fileKey" mode="basic" accept="image/*" :max-file-size="2097152" :auto="false" custom-upload :choose-label="ctrans('Upload a logo instead')" @select="(event) => (form.logo = event.files[0] ?? null)" />
                    <span v-if="form.errors.logo" class="text-xs text-red-600">{{ form.errors.logo }}</span>
                </div>
            </template>

            <p v-if="otherError" class="text-xs text-red-600" role="alert">{{ otherError }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="referendumId ? ctrans('Add to the vote') : ctrans('Propose')" :loading="form.processing" :disabled="!canSave" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
