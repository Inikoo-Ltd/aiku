<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faFlag, faIdBadge, faVoteYea, faBellSlash } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffTeamCrest, { type StaffTeamCrestData } from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLayoutStore } from "@/Stores/layout"

const props = defineProps<{ name: string | null; crest: StaffTeamCrestData; logo: object | null; region: string | null }>()

const layout = useLayoutStore()
const visible = ref(false)

onMounted(() => {
    if (layout.user?.settings && !layout.user.settings.verba_team_welcome_seen) {
        visible.value = true
    }
})

watch(visible, (isVisible) => {
    if (isVisible || !layout.user?.settings || layout.user.settings.verba_team_welcome_seen) {
        return
    }
    layout.user.settings.verba_team_welcome_seen = true
    axios.patch(route("grp.models.profile.update"), { verba_team_welcome_seen: true }).catch(() => {
        // ponytail: not saved means it shows once more next time, nothing lost
    })
})

const points = computed(() => [
    { icon: faIdBadge, text: ctrans("You are in because of your job position. Nobody adds or removes anyone: change job and you change team.") },
    { icon: faBellSlash, text: ctrans("You cannot leave while you hold the job, but you can mute it with the bell.") },
    { icon: faVoteYea, text: ctrans("The team chooses its own name and crest by vote, in the panel on the right.") },
    { icon: faFlag, text: ctrans("The people of one shop can vote to go independent and get their own team, like :name UK.", { name: props.name ?? "" }) },
])
</script>

<template>
    <Dialog v-model:visible="visible" modal :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <template #header>
            <span class="text-sm font-semibold text-gray-700">{{ ctrans("Welcome to your V·Team") }}</span>
        </template>
        <div class="flex flex-col items-center gap-2 pb-3 text-center">
            <StaffTeamCrest :name="name" :crest="crest" :logo="logo" :region="region" :size="64" />
            <div class="font-semibold text-gray-900">{{ name }}</div>
        </div>
        <ul class="flex flex-col gap-y-2 text-sm text-gray-700">
            <li v-for="point in points" :key="point.text" class="flex items-start gap-x-3 rounded-lg bg-gray-50 px-3 py-2">
                <FontAwesomeIcon :icon="point.icon" class="mt-0.5 text-gray-500" fixed-width aria-hidden="true" />
                <span>{{ point.text }}</span>
            </li>
        </ul>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="primary" full :label="ctrans('Got it')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
