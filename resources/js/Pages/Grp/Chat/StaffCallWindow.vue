<script setup lang="ts">
import { defineAsyncComponent, onMounted, ref } from "vue"
import { Head, usePage } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPhone, faPhoneSlash, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useColorTheme } from "@/Composables/useStockList"
import { setColorStyleRoot } from "@/Composables/useApp"
import { useAppAccentVariables } from "@/Composables/useAppAccent"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useEchoGrpPersonal } from "@/Stores/echo-grp-personal"

library.add(faPhone, faPhoneSlash, faTimes)

defineOptions({ layout: (_h: unknown, page: unknown) => page })

const StaffCallCameraCheck = defineAsyncComponent(() => import("@/Components/Messaging/Call/StaffCallCameraCheck.vue"))
const StaffCallPanel = defineAsyncComponent(() => import("@/Components/Messaging/Call/StaffCallPanel.vue"))

const props = defineProps<{
    title: string
    call_ulid: string
    is_live: boolean
    camera: boolean
    join_route: string
}>()

setColorStyleRoot(useColorTheme[0])
useAppAccentVariables(() => useColorTheme[0])

const store = useStaffCalls()
const stage = ref<"joining" | "in_call" | "over">(props.is_live ? "joining" : "over")
const error = ref<string | null>(null)

const join = async () => {
    stage.value = "joining"
    error.value = null
    await store.joinMeeting(props.join_route, props.camera, false)
    if (store.active) {
        stage.value = "in_call"
        return
    }
    error.value = store.meetingError
    stage.value = "over"
}

const closeTab = () => window.close()

store.$subscribe(() => {
    if (stage.value === "in_call" && !store.active) stage.value = "over"
})

onMounted(() => {
    const userId = (usePage().props as { auth?: { user?: { id?: number } } }).auth?.user?.id
    if (userId) useEchoGrpPersonal().subscribe(userId)
    store.enabled = true
    if (props.is_live) join()
})
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen bg-gray-950 font-desk text-white">
        <StaffCallCameraCheck />
        <StaffCallPanel v-if="store.active && stage === 'in_call'" :key="store.active.token" :join="store.active" start-expanded standalone :title="title" />

        <div v-else class="flex min-h-screen flex-col items-center justify-center gap-4 px-6 text-center">
            <template v-if="stage === 'joining'">
                <LoadingIcon class="text-2xl" />
                <p class="text-sm text-gray-300">{{ ctrans("Moving the call to this tab…") }}</p>
            </template>
            <template v-else>
                <FontAwesomeIcon icon="fal fa-phone-slash" class="text-3xl text-gray-500" fixed-width aria-hidden="true" />
                <p class="text-base font-semibold">{{ title }}</p>
                <p class="max-w-sm text-sm text-gray-300">{{ error ?? (store.hasMoved ? ctrans("You joined this call somewhere else, so it moved there.") : ctrans("The call is over in this tab.")) }}</p>
                <div class="flex gap-2">
                    <Button v-if="error && is_live" type="tertiary" class="bg-white" :label="ctrans('Try again')" @click="join">
                        <template #icon><FontAwesomeIcon icon="fal fa-phone" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" class="bg-white" :label="ctrans('Close this tab')" @click="closeTab">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </div>
    </div>
</template>
