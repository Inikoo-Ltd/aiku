<!--
  - Author Louis Perez
  - Created on 03-12-2026-20h-50m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faLink, faVideo } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffPeoplePicker, { type PickedPerson } from "@/Components/Messaging/Call/StaffPeoplePicker.vue"
import { ctrans } from "@/Composables/useTrans"
import { useStaffCalls } from "@/Stores/staff-calls"

library.add(faCheck, faLink, faVideo)

const visible = defineModel<boolean>("visible", { default: false })

const calls = useStaffCalls()
const title = ref("")
const people = ref<PickedPerson[]>([])
const meeting = ref<{ url: string; code: string } | null>(null)
const isCopied = ref(false)
const isBusy = ref<"copy" | "start" | null>(null)
const error = ref<string | null>(null)

watch(visible, (open) => {
    if (!open) return
    title.value = ""
    people.value = []
    meeting.value = null
    isCopied.value = false
    error.value = null
})

const ringText = computed(() => (people.value.length === 1 ? ctrans("1 person will be rung") : people.value.length ? ctrans(":count people will be rung", { count: String(people.value.length) }) : ""))

const ensureMeeting = async () => {
    if (meeting.value) return meeting.value
    const { data } = await axios.post(route("grp.chat.staff.meetings.store"), { title: title.value.trim() || null })
    meeting.value = { url: data.url, code: data.code }
    return meeting.value
}

const failed = (exception: any, fallback: string) => (error.value = exception?.response?.data?.errors?.title?.[0] ?? exception?.response?.data?.message ?? fallback)

const copyLink = async () => {
    isBusy.value = "copy"
    error.value = null
    try {
        const made = await ensureMeeting()
        await navigator.clipboard.writeText(made.url).catch(() => undefined)
        isCopied.value = true
    } catch (exception) {
        failed(exception, ctrans("Could not make a meeting link. Try again."))
    } finally {
        isBusy.value = null
    }
}

const start = async () => {
    isBusy.value = "start"
    error.value = null
    try {
        const made = await ensureMeeting()
        await calls.joinMeeting(route("grp.meet.join", made.code), false, false)
        if (!calls.active) {
            error.value = calls.meetingError ?? ctrans("Could not start the meeting. Try again.")
            return
        }
        if (people.value.length) {
            const inviteError = await calls.invite(calls.active.call.ulid, people.value.map((person) => person.id))
            if (inviteError) {
                error.value = inviteError
                return
            }
        }
        visible.value = false
    } catch (exception) {
        failed(exception, ctrans("Could not start the meeting. Try again."))
    } finally {
        isBusy.value = null
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('New meeting')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '94vw' }">
        <div class="space-y-4 text-sm">
            <p class="text-[13px] text-gray-500">{{ ctrans("Name it, add people, then start now or share a link.") }}</p>
            <label class="flex flex-col gap-y-1.5 text-xs font-bold text-gray-600">
                {{ ctrans("Meeting name") }}
                <InputText v-model="title" maxlength="120" class="w-full !text-sm !font-normal" :placeholder="ctrans('e.g. Supplier catch-up')" :disabled="!!meeting" @keydown.enter.prevent="start" />
            </label>
            <StaffPeoplePicker v-model="people" :label="ctrans('People to ring')" />
            <p v-if="isCopied && meeting" class="flex items-center gap-x-1.5 text-xs text-green-700" role="status">
                <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />{{ ctrans("Link copied. Anyone in aiku can join with it; guests knock.") }}
            </p>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full items-center gap-2">
                <Button type="tertiary" class="shrink-0" :label="isCopied ? ctrans('Copied') : ctrans('Copy link')" :loading="isBusy === 'copy'" :disabled="!!isBusy" @click="copyLink">
                    <template #icon><FontAwesomeIcon :icon="isCopied ? 'fal fa-check' : 'fal fa-link'" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <span class="min-w-0 flex-1 truncate text-right text-xs text-gray-500">{{ ringText }}</span>
                <Button type="primary" class="shrink-0" :label="ctrans('Start meeting')" :loading="isBusy === 'start'" :disabled="!!isBusy || !!calls.active" @click="start">
                    <template #icon><FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
            <p v-if="calls.active" class="mt-2 w-full text-xs text-gray-500">{{ ctrans("Leave your current call to start a meeting.") }}</p>
        </template>
    </Dialog>
</template>
