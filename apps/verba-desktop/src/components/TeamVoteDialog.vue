<script setup lang="ts">
import { computed, reactive, ref } from "vue"
import type { TeamCrestData } from "../api/types"
import { addTeamVoteOption, firstProblemOf, proposeTeamVote, type TeamVoteKind } from "../api/verba"
import { t } from "../i18n"
import TeamCrest from "./TeamCrest.vue"

const props = defineProps<{
    kind: TeamVoteKind
    ulid: string
    teamName: string
    teamCrest?: TeamCrestData | null
    crestIcons: string[]
    referendumId?: number | null
    organisation?: { id: number, name: string } | null
}>()
const emit = defineEmits<{ close: [], saved: [] }>()

const name = ref("")
const region = ref("")
const crest = reactive({ colour: props.teamCrest?.colour ?? "#7c5cff", icon: props.teamCrest?.icon ?? "", initials: props.teamCrest?.initials ?? "" })
const logo = ref<File | null>(null)
const isBusy = ref(false)
const problem = ref<string | null>(null)

const isProposing = computed(() => !props.referendumId)
const title = computed(() => {
    if (props.kind === "name") {
        return isProposing.value ? t("Propose a new name") : t("Add a name to the vote")
    }
    if (props.kind === "crest") {
        return isProposing.value ? t("Propose a new crest") : t("Add a crest to the vote")
    }
    return isProposing.value ? t("Propose independence for :organisation", { organisation: props.organisation?.name ?? "" }) : t("Add a region name to the vote")
})
const canSave = computed(() => !isBusy.value && (props.kind === "name" ? !!name.value.trim() : props.kind === "independence" ? !!region.value.trim() : true))

async function save() {
    if (!canSave.value) {
        return
    }
    isBusy.value = true
    problem.value = null
    const option = props.kind === "name"
        ? { name: name.value.trim() }
        : props.kind === "independence"
            ? { region: region.value.trim() }
            : { crest: { colour: crest.colour, icon: crest.icon || null, initials: crest.icon ? null : crest.initials.trim() || null }, logo: logo.value }
    try {
        if (props.referendumId) {
            await addTeamVoteOption(props.referendumId, option)
        } else {
            await proposeTeamVote(props.ulid, props.kind, option, props.organisation?.id)
        }
        emit("saved")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <form class="dialog" role="dialog" :aria-label="title" @submit.prevent="save">
            <h2>{{ title }}</h2>
            <p v-if="kind === 'independence' && isProposing">{{ t(":organisation would get its own V·Team, :team plus the region badge, with the same job positions and crest, just for the people working there. :team stays for everyone, for announcements. Only the people of :organisation vote.", { organisation: organisation?.name ?? "", team: teamName }) }}</p>
            <p class="muted-text">{{ t("Others can add their options until tomorrow, then everyone who may vote has a day. Most votes wins, even with one vote; a tie changes nothing.") }}</p>
            <label v-if="kind === 'name'"><span>{{ t("Name") }} <span class="required">*</span></span><input v-model="name" maxlength="64" autofocus></label>
            <label v-if="kind === 'independence'"><span>{{ t("Region") }} <span class="required">*</span></span><input v-model="region" maxlength="12" :placeholder="t('Region, e.g. UK')" autofocus><span class="muted-text">{{ teamName }} {{ region }}</span></label>
            <template v-if="kind === 'crest'">
                <div class="crest-row">
                    <TeamCrest :name="teamName" :crest="crest" :size="48" />
                    <label>{{ t("Colour") }}<input v-model="crest.colour" type="color"></label>
                    <label class="grow">{{ t("Crest") }}
                        <select v-model="crest.icon">
                            <option value="">{{ t("Initials") }}</option>
                            <option v-for="icon in crestIcons" :key="icon" :value="icon">{{ icon.replace("-", " ") }}</option>
                        </select>
                    </label>
                    <label v-if="!crest.icon" class="initials">{{ t("Initials") }}<input v-model="crest.initials" maxlength="3"></label>
                </div>
                <label>{{ t("Or a picture") }}<input type="file" accept="image/*" @change="(event) => (logo = (event.target as HTMLInputElement).files?.[0] ?? null)"></label>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="submit" class="button primary" :disabled="!canSave">{{ isBusy ? t("Saving…") : isProposing ? t("Propose") : t("Add") }}</button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.dialog p {
    margin: 0;
    font-size: 13px;
}

.crest-row {
    display: flex;
    align-items: flex-end;
    gap: 12px;
}

.crest-row input[type="color"] {
    width: 48px;
    height: 38px;
    padding: 3px;
}

.grow {
    flex: 1;
}

.initials {
    width: 80px;
}
</style>
