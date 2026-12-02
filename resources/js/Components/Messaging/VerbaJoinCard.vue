<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck } from "@fal"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import Button from "@/Components/Elements/Buttons/Button.vue"
import VerbaArt from "@/Components/Messaging/VerbaArt.vue"
import SlackConsentDetails from "@/Components/Forms/Fields/SlackConsentDetails.vue"
import { ctrans } from "@/Composables/useTrans"
import { joinLater, recordVerbaJoin, type VerbaSlackJoin } from "@/Composables/useVerbaJoin"
import { useStaffMessaging } from "@/Stores/staff-messaging"

const props = defineProps<{
    join: VerbaSlackJoin
    returnChat?: string
    noLater?: boolean
}>()

const store = useStaffMessaging()

const keepDraft = () => {
    if (!props.returnChat) return
    const text = store.draftByUlid[props.returnChat]?.text
    if (!text) return
    try {
        sessionStorage.setItem(`verba-draft:${props.returnChat}`, text)
    } catch {
        // ponytail: storage blocked, the draft is lost but nothing else is
    }
}

const showDetails = ref(false)
const isBusy = ref(false)
const error = ref<string | null>(null)
const linkTicket = ref<string | null>(null)

onMounted(() => recordVerbaJoin("shown"))
watch(showDetails, (isOpen) => isOpen && recordVerbaJoin("policy_opened"))

const features = [
    ctrans("Calls"),
    ctrans("Video and screen sharing"),
    ctrans("Call summaries"),
    ctrans("Meeting links for guests"),
    ctrans("Direct messages"),
    ...(props.join.linked ? [ctrans("Public and private V·Desks")] : []),
    ctrans("Group chats"),
    ctrans("Team V·Desks (V·Teams), in by job position"),
    ctrans("Send later and reminders"),
    ...(props.join.linked ? [ctrans("Files up to 1 GB")] : []),
    ctrans("Automatic translation"),
]

const failed = () => error.value = ctrans("That did not save. Please try again")

const later = () => {
    recordVerbaJoin("later")
    joinLater()
}

const agreeAndConnect = () => {
    if (props.join.consent_version === "preview") {
        error.value = "Preview only: Slack cannot connect from a local machine."
        return
    }
    keepDraft()
    if (!props.join.private) {
        isBusy.value = true
        window.location.href = route(props.join.start_route.name, { ...props.join.start_route.parameters, ...(props.returnChat ? { chat: props.returnChat } : {}) })
        return
    }
    router.post(route(props.join.start_route.name), {
        understood: true,
        back_to_verba: true,
        ...(props.returnChat ? { chat: props.returnChat } : {}),
        consent_version: props.join.consent_version,
        terms_version: props.join.terms_version,
    }, {
        preserveScroll: true,
        onStart: () => { isBusy.value = true; error.value = null },
        onError: (errors) => error.value = Object.values(errors)[0] as string,
        onFinish: () => isBusy.value = false,
    })
}

const askHelpDeskToLink = () => {
    isBusy.value = true
    error.value = null
    axios.post(route("grp.chat.staff.slack.connect.ask-link"))
        .then(({ data }) => linkTicket.value = data.reference)
        .catch(failed)
        .finally(() => isBusy.value = false)
}

const startWithoutSlack = () => {
    isBusy.value = true
    error.value = null
    axios.patch(route("grp.models.profile.update"), { verba_no_slack: true })
        .then(() => router.visit(route("grp.chat.staff.feed")))
        .catch(failed)
        .finally(() => isBusy.value = false)
}
</script>

<template>
    <div class="flex w-full items-start justify-center overflow-y-auto bg-gray-50 px-4 py-16">
        <div class="w-full max-w-md space-y-4 rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-700">
            <h2 class="text-center font-[Lobster] text-3xl leading-none text-gray-800">{{ join.returning ? ctrans("Verba just got better") : ctrans("Welcome to Verba") }}</h2>
            <VerbaArt class="mx-auto h-24 w-60" />
            <template v-if="join.linked">
                <p class="flex items-center justify-center font-semibold text-gray-800">
                    
                    <span v-if="!join.private">{{ ctrans("Connect your :company Slack to Verba", { company: join.company }) }}</span>
                    <span v-else>{{ ctrans("Good news: Slack can now") }} <span class="relative inline-block text-[var(--app-accent)]">{{ ctrans("fully") }}<svg class="pointer-events-none absolute -bottom-1.5 left-[-4%] h-2 w-[108%]" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true"><path d="M2 6 C 18 2, 34 9, 52 5 S 84 3, 98 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" /></svg></span> {{ ctrans("connect to Verba") }}</span>
                </p>
                <p v-if="join.private">{{ ctrans("All your channels, direct messages and group chats in one place. Only the people in each conversation can see them.") }}</p>
                <p v-else>{{ ctrans("Read and write in your :company Slack channels from Verba. Your Slack direct messages stay in Slack.", { company: join.company }) }}</p>
                <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
                <div class="flex gap-2">
                    <Button v-if="!noLater" type="tertiary" class="shrink-0" :label="ctrans('Not now')" @click="later" />
                    <Button type="primary" full :label="ctrans('Connect')" :loading="isBusy" :disabled="isBusy" @click="agreeAndConnect">
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                        </template>
                        <template #iconRight>
                            <FontAwesomeIcon :icon="faSlack" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
                <template v-if="join.private">
                    <button type="button" class="text-xs text-gray-500 underline focus:outline-none" @click="showDetails = !showDetails">{{ ctrans("Privacy policy") }}</button>
                    <SlackConsentDetails v-if="showDetails" />
                </template>
            </template>

            <template v-else>
                <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
                <Button type="primary" full :label="ctrans('Bring me in')" :loading="isBusy" :disabled="isBusy" @click="startWithoutSlack" />

                <div class="space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs text-gray-500">
                    <p class="flex items-center gap-x-1.5 font-semibold text-gray-600">
                        <FontAwesomeIcon :icon="faSlack" class="text-gray-400" fixed-width aria-hidden="true" />
                        {{ ctrans("Connect your Slack") }}
                    </p>
                    <p>{{ ctrans("Have you used :company's Slack before? If yes, we'll bring your messages to Verba.", { company: join.company }) }}</p>
                    <p v-if="linkTicket" class="rounded-md bg-green-50 px-3 py-2 text-green-800">{{ ctrans("Done. The help desk has your request (:reference) and will tell you when you can come back.", { reference: linkTicket }) }}</p>
                    <Button type="tertiary" full :label="ctrans('Yes, I used :company\'s Slack: bring my messages', { company: join.company })" :disabled="isBusy || !!linkTicket" @click="askHelpDeskToLink" />
                </div>
            </template>


            <div class="space-y-2 border-t border-gray-100 pt-4">
                <p class="text-center font-[Lobster] text-xl leading-none text-gray-800">{{ ctrans("What's in Verba so far") }}</p>
                <ul class="grid grid-cols-1 gap-x-4 gap-y-1.5 sm:grid-cols-2">
                    <li v-for="feature in features" :key="feature" class="flex items-center gap-x-2">
                        <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                        {{ feature }}
                    </li>
                </ul>
                <p class="flex items-center justify-center gap-x-2">
                    <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                    {{ ctrans("Smart news feed from your chats") }}
                </p>
                <p v-if="join.linked" class="flex items-center justify-center gap-x-2">
                    <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                    {{ ctrans("V·Desks for your organisation") }}
                </p>
                <p v-if="join.linked" class="flex items-center justify-center gap-x-2">
                    <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                    {{ ctrans("Use Slack and Verba together: both stay in sync") }}
                </p>
                <p class="flex items-center justify-center gap-x-2">
                    <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                    {{ ctrans("All our staff are welcome, each with their own account") }}
                </p>
            </div>
        </div>
    </div>
</template>
