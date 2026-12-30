<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { reactive, ref } from "vue"
import axios from "axios"
import MultiSelect from "@/Components/Pure/MultiSelect.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCog, faHashtag, faArchive, faPlus, faPencil, faUserShield } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffTeamCrest from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import StaffTeamDialog, { type StaffTeamRow } from "@/Components/Messaging/Team/StaffTeamDialog.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faCog, faHashtag, faArchive, faPlus, faPencil, faUserShield)

type ChannelRow = {
    id: number
    name: string | null
    workspace: string | null
    is_archived: boolean
    is_hidden_in_lists: boolean
    organisation_ids: number[]
    last_change: { by: string | null; at: string | null } | null
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    organisations: Array<{ id: number; name: string }>
    teamOrganisations: Array<{ id: number; name: string }>
    channels: object
    teams: object
    jobPositions: Array<{ code: string; name: string }>
    departments: Array<{ label: string; value: string }>
    staff: Array<{ id: number; name: string }>
    crestIcons: string[]
    canOpenMessageAccess: boolean
    agentStaff: Array<{ id: number; name: string; username: string; verba_full_member: boolean }>
}>()

const memberErrors = reactive<Record<number, string | null>>({})
const savingMember = reactive<Record<number, boolean>>({})
const saveFullMember = async (person: { id: number; verba_full_member: boolean }, isFullMember: boolean) => {
    person.verba_full_member = isFullMember
    savingMember[person.id] = true
    memberErrors[person.id] = null
    try {
        const { data } = await axios.patch(route("grp.chat.staff.settings.agent_staff.update", person.id), { verba_full_member: isFullMember })
        person.verba_full_member = data.verba_full_member
    } catch {
        person.verba_full_member = !isFullMember
        memberErrors[person.id] = ctrans("Not saved. Try again.")
    } finally {
        savingMember[person.id] = false
    }
}

const editedTeam = ref<StaffTeamRow | null>(null)
const isTeamDialogOpen = ref(false)
const openTeam = (team: StaffTeamRow | null) => {
    editedTeam.value = team
    isTeamDialogOpen.value = true
}
const whoIsIn = (team: StaffTeamRow) =>
    [
        ...(team.everyone ? [ctrans("Everyone")] : []),
        ...team.departments.map((department) => props.departments.find((option) => option.value === department)?.label ?? department),
        ...team.job_position_codes.map((code) => props.jobPositions.find((position) => position.code === code)?.name ?? code),
        ...(team.user_ids.length ? [ctrans(":count people", { count: team.user_ids.length })] : []),
        ...(team.is_project ? [ctrans("Project")] : []),
    ].join(", ")
const organisationNames = (ids: number[] | null) => (ids?.length ? ids.map((id) => props.organisations.find((organisation) => organisation.id === id)?.name ?? id).join(", ") : ctrans("Group-wide"))

const saving = reactive<Record<number, boolean>>({})
const pickedOrganisations = reactive<Record<number, number[]>>({})
const saveOrganisations = (row: ChannelRow) => {
    const picked = pickedOrganisations[row.id]
    delete pickedOrganisations[row.id]
    if (picked && [...picked].sort().join() !== [...row.organisation_ids].sort().join()) {
        save(row, { organisation_ids: picked })
    }
}
const errors = reactive<Record<number, string | null>>({})

const save = async (row: ChannelRow, changes: Partial<Pick<ChannelRow, "is_hidden_in_lists" | "organisation_ids">>) => {
    const before = { is_hidden_in_lists: row.is_hidden_in_lists, organisation_ids: [...row.organisation_ids] }
    Object.assign(row, changes)
    saving[row.id] = true
    errors[row.id] = null
    try {
        const { data } = await axios.patch(route("grp.chat.staff.settings.channels.update", row.id), changes)
        Object.assign(row, data)
    } catch {
        Object.assign(row, before)
        errors[row.id] = ctrans("Not saved. Try again.")
    } finally {
        saving[row.id] = false
    }
}
</script>

<template>
    <div class="min-h-full bg-[var(--vx-soft,#f5f3f5)]">
        <Head :title="capitalize(title)" />
        <div class="verba-settings-heading bg-[var(--vx-sidebar,#3f0e40)] text-[var(--vx-sidebar-strong,#ffffff)]">
            <PageHeading :data="pageHead" />
        </div>

        <section v-if="canOpenMessageAccess" class="px-4 pt-4">
            <Link :href="route('grp.chat.staff.access.index')" class="flex items-center gap-3 rounded-md border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 hover:bg-gray-50">
                <FontAwesomeIcon icon="fal fa-user-shield" class="text-gray-500" fixed-width aria-hidden="true" />
                <span class="font-semibold text-gray-800">{{ ctrans("Message access") }}</span>
                <span class="text-gray-500">{{ ctrans("Requests to open messages, for legal obligations and formal investigations") }}</span>
            </Link>
        </section>

        <section class="space-y-3 px-4 pt-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-gray-800">{{ ctrans("V·Teams") }}</h2>
                    <p class="max-w-prose text-sm text-gray-600">{{ ctrans("Everyone holding the team's job positions is in, within minutes, and nobody else: no invites, no joining or leaving by hand. Changing someone's job position moves them. V·Teams live only in Verba. Members choose the name, the crest and independence by vote in the team room.") }}</p>
                </div>
                <Button type="tertiary" :label="ctrans('New V·Team')" @click="openTeam(null)">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-plus" class="text-green-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
            <Table :resource="teams" name="teams">
                <template #cell(name)="{ item }">
                    <span class="inline-flex items-center gap-x-2 whitespace-nowrap" :class="item.is_archived ? 'text-gray-400' : 'text-gray-800'">
                        <StaffTeamCrest :name="item.name" :crest="item.crest" :logo="item.logo" :region="item.region" :size="26" />
                        {{ item.name }}
                        <span v-if="item.is_archived" class="text-xs">· {{ ctrans("Archived") }}</span>
                    </span>
                </template>
                <template #cell(job_position_codes)="{ item }">
                    <span class="text-xs text-gray-600">{{ whoIsIn(item) }}</span>
                </template>
                <template #cell(organisation_ids)="{ item }">
                    <span class="text-xs text-gray-600">{{ organisationNames(item.organisation_ids) }}</span>
                </template>
                <template #cell(actions)="{ item }">
                    <div class="flex justify-end gap-2">
                        <Button type="tertiary" size="xs" :label="ctrans('Edit')" @click="openTeam(item)">
                            <template #icon>
                                <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </div>
                </template>
            </Table>
            <p class="text-xs text-gray-500">{{ ctrans("Ideas: CS team, DS gang, Procurement masters, Accountants united, Royal Human Resources, Pick & Pack Crew.") }}</p>
        </section>

        <StaffTeamDialog v-model:visible="isTeamDialogOpen" :team="editedTeam" :job-positions="jobPositions" :departments="departments" :staff="staff" :organisations="teamOrganisations" :crest-icons="crestIcons" />

        <section v-if="agentStaff.length" class="space-y-3 px-4 pt-6">
            <h2 class="text-base font-semibold text-gray-800">{{ ctrans("Agent staff") }}</h2>
            <p class="max-w-prose text-sm text-gray-600">{{ ctrans("People who only work for agents see only the chats and V·Desks they are added to, their own messages and the Slack channels they are in. A full member gets Verba like any staff member, every public V·Desk included. Nothing else in aiku changes, apart from V·Ops asking them to connect their Slack like everyone else.") }}</p>
            <ul class="divide-y divide-gray-100 rounded-md border border-gray-200 bg-white">
                <li v-for="person in agentStaff" :key="person.id" class="flex items-center justify-between gap-4 px-4 py-2 text-sm">
                    <span class="text-gray-800">{{ person.name }} <span class="text-xs text-gray-500">{{ person.username }}</span></span>
                    <span class="flex items-center gap-3">
                        <span v-if="memberErrors[person.id]" class="text-xs text-red-600" role="alert">{{ memberErrors[person.id] }}</span>
                        <span class="whitespace-nowrap text-xs text-gray-600">{{ ctrans("Full member") }}</span>
                        <ToggleSwitch
                            :model-value="person.verba_full_member"
                            :disabled="savingMember[person.id]"
                            :aria-label="ctrans('Make :name a full member of Verba', { name: person.name })"
                            @update:model-value="(isFullMember: boolean) => saveFullMember(person, isFullMember)" />
                    </span>
                </li>
            </ul>
        </section>

        <div class="space-y-3 px-4 pb-8 pt-6">
            <h2 class="text-base font-semibold text-gray-800">{{ ctrans("Public V·Desks") }}</h2>
            <p class="max-w-prose text-sm text-gray-600">{{ ctrans("Choose which organisations get each public V·Desk in their list, or hide it from every list. Nothing changes in Slack, and anyone can still open a V·Desk by link or search.") }}</p>

            <Table :resource="channels" name="channels">
                <template #cell(name)="{ item }">
                    <span class="inline-flex items-center gap-x-1.5 whitespace-nowrap" :class="item.is_archived ? 'text-gray-400' : 'text-gray-800'">
                        <FontAwesomeIcon :icon="item.is_archived ? 'fal fa-archive' : 'fal fa-hashtag'" fixed-width aria-hidden="true" />
                        {{ item.name }}
                        <span v-if="item.workspace" class="rounded-sm bg-amber-400 px-[3px] text-[9px] font-bold leading-[13px] text-black" v-tooltip="ctrans(':workspace Slack (Bali)', { workspace: item.workspace })">B</span>
                    </span>
                </template>
                <template #cell(organisation_ids)="{ item }">
                    <MultiSelect
                        :model-value="pickedOrganisations[item.id] ?? item.organisation_ids"
                        :options="organisations"
                        option-label="name"
                        option-value="id"
                        display="chip"
                        :placeholder="ctrans('Everyone')"
                        :disabled="saving[item.id]"
                        :max-selected-labels="3"
                        class="w-full min-w-64 max-w-md"
                        :aria-label="ctrans('Organisations that get :channel', { channel: item.name ?? '' })"
                        @update:model-value="(ids: number[]) => (pickedOrganisations[item.id] = ids)"
                        @hide="saveOrganisations(item)" />
                    <p v-if="errors[item.id]" class="mt-1 text-xs text-red-600" role="alert">{{ errors[item.id] }}</p>
                </template>
                <template #cell(is_hidden_in_lists)="{ item }">
                    <ToggleSwitch
                        :model-value="item.is_hidden_in_lists"
                        :disabled="saving[item.id]"
                        :aria-label="ctrans('Hide :channel from every list', { channel: item.name ?? '' })"
                        @update:model-value="(hidden: boolean) => save(item, { is_hidden_in_lists: hidden })" />
                </template>
                <template #cell(last_change)="{ item }">
                    <span v-if="item.last_change" class="whitespace-nowrap text-xs text-gray-500">{{ item.last_change.by ?? ctrans("Someone") }} · {{ useFormatTime(item.last_change.at, { formatTime: "short-datetime" }) }}</span>
                </template>
            </Table>
        </div>
    </div>
</template>

<style scoped>
.verba-settings-heading :deep(*) {
    color: inherit;
}
</style>
