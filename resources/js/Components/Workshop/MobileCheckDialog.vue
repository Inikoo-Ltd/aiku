<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheckCircle, faCircle, faExclamationTriangle, faRocketLaunch, faSync, faTimes } from "@fal"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import { ctrans } from "@/Composables/useTrans"
import { findMobileLayoutIssues, type MobileLayoutIssue, type MobileLayoutIssueKind } from "@/Composables/mobileLayoutIssues"
import type { MobileCheck, MobileCheckPayload, MobileCheckView } from "@/types/MobileCheck"

const props = defineProps<{
    visible: boolean
    check: MobileCheck
    isSaving?: boolean
    isPublishing?: boolean
    errorMessage?: string | null
    previewData?: unknown
}>()

const emit = defineEmits<{
    "update:visible": [visible: boolean]
    publish: [payload: MobileCheckPayload]
}>()

interface FoundIssue {
    view: MobileCheckView
    block: string | null
    kind: MobileLayoutIssueKind
}

const PHONE_WIDTH = 390
const POLL_MS = 300
const VIEW_SETTLE_MS = 1200
const MIN_REASON_LENGTH = 5

const confirmInputId = useId()
const frame = ref<HTMLIFrameElement | null>(null)
const frameKey = ref(0)
const isReady = ref(false)
const currentView = ref<MobileCheckView>("logged_out")
const seenViews = ref<MobileCheckView[]>([])
const foundIssues = ref<FoundIssue[]>([])
const isConfirmed = ref(false)
const isSkipping = ref(false)
const skipReason = ref("")

let checksum: string | null = null
let settledAt = Infinity
let poll: ReturnType<typeof setInterval> | null = null

const hasLoginViews = computed(() => props.check.views.length > 1)
const isEverythingSeen = computed(() => props.check.views.every((view) => seenViews.value.includes(view)))
const canPublish = computed(() => {
    if (props.isSaving || props.isPublishing) {
        return false
    }
    return isSkipping.value
        ? skipReason.value.trim().length >= MIN_REASON_LENGTH
        : isEverythingSeen.value && isConfirmed.value
})

const viewLabels = computed<Record<MobileCheckView, string>>(() => ({
    logged_out: hasLoginViews.value ? ctrans("Logged out") : ctrans("Mobile view"),
    logged_in: ctrans("Logged in"),
}))

const issueLabel = (issue: MobileLayoutIssue) => {
    const block = issue.block ?? ctrans("The page")
    return {
        too_wide: ctrans(":block is wider than the screen", { block }),
        text_outside_box: ctrans("Text runs outside its box in :block", { block }),
        overlaps_next: ctrans(":block covers the block below it", { block }),
    }[issue.kind]
}

const issues = computed(() =>
    props.check.views.flatMap((view) =>
        foundIssues.value
            .filter((issue) => issue.view === view)
            .map((issue) => ({ key: `${view}-${issue.block}-${issue.kind}`, view, text: issueLabel(issue) }))
    )
)

const postToFrame = (key: string, value: string | boolean) => {
    frame.value?.contentWindow?.postMessage({ key, value }, window.location.origin)
}

const showView = (view: MobileCheckView) => {
    currentView.value = view
    settledAt = Date.now() + VIEW_SETTLE_MS
    if (hasLoginViews.value) {
        postToFrame("isPreviewLoggedIn", view === "logged_in")
    }
    frame.value?.contentWindow?.scrollTo(0, 0)
}

const startPreview = (page: Document, root: HTMLElement) => {
    checksum = JSON.parse(root.dataset.draftChecksums ?? "{}")[props.check.subject] ?? null
    page.documentElement.style.scrollbarWidth = "none"
    isReady.value = true
    if (props.previewData !== undefined) {
        postToFrame("previewData", JSON.stringify(props.previewData))
    }
    showView(props.check.views[0])
}

const markViewSeenAtEnd = (page: Document) => {
    const scroller = page.scrollingElement
    if (!scroller || Date.now() < settledAt || seenViews.value.includes(currentView.value)) {
        return
    }

    if (scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 8) {
        seenViews.value.push(currentView.value)
        foundIssues.value.push(...findMobileLayoutIssues(page).map((issue) => ({ ...issue, view: currentView.value })))
    }
}

const followFrame = () => {
    const page = frame.value?.contentDocument
    const root = page?.querySelector<HTMLElement>("[data-mobile-check-ready]")
    if (!page || !root) {
        return
    }

    if (isReady.value) {
        markViewSeenAtEnd(page)
    } else {
        startPreview(page, root)
    }
}

const stopFollowing = () => {
    if (poll) {
        clearInterval(poll)
        poll = null
    }
}

const restart = () => {
    stopFollowing()
    isReady.value = false
    seenViews.value = []
    foundIssues.value = []
    isConfirmed.value = false
    checksum = null
    settledAt = Infinity
    currentView.value = props.check.views[0]
    frameKey.value++
    if (props.visible && !props.isSaving) {
        poll = setInterval(followFrame, POLL_MS)
    }
}

watch(() => props.visible, () => {
    isSkipping.value = false
    skipReason.value = ""
})
watch(() => [props.visible, props.isSaving], restart, { immediate: true })
onBeforeUnmount(stopFollowing)

const publish = () => {
    if (!canPublish.value) {
        return
    }
    emit("publish", isSkipping.value
        ? { mobile_check_skip_reason: skipReason.value.trim() }
        : { mobile_check: { confirmed: true, views: [...seenViews.value], checksum } })
}
</script>

<template>
    <Dialog
        :visible="visible"
        :header="ctrans('Check the mobile view before publishing')"
        :draggable="false"
        :closable="!isPublishing"
        :closeOnEscape="!isPublishing"
        :style="{ width: '54rem', maxWidth: '96vw' }"
        @update:visible="(value: boolean) => emit('update:visible', value)"
    >
        <div class="flex flex-col gap-6 lg:flex-row">
            <div class="mx-auto shrink-0 overflow-x-auto lg:mx-0">
                <div class="tone-light relative overflow-hidden rounded-2xl border-4 border-gray-300 bg-white" :style="{ width: `${PHONE_WIDTH + 8}px` }">
                    <div v-if="!isReady" class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 bg-white text-sm text-gray-500">
                        <LoadingIcon class="text-3xl" />
                        {{ isSaving ? ctrans("Saving your last changes") : ctrans("Loading preview") }}
                    </div>
                    <iframe
                        v-if="visible && !isSaving"
                        :key="frameKey"
                        ref="frame"
                        :src="check.preview_url"
                        :title="ctrans('Mobile view')"
                        class="block h-[65vh] max-w-none border-0 bg-white"
                        :style="{ width: `${PHONE_WIDTH}px` }"
                    />
                    <div v-else class="h-[65vh]" />
                </div>
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-4 text-sm text-gray-700">
                <p>{{ hasLoginViews
                    ? ctrans("Scroll to the end of the phone preview, logged out and logged in. Customers see different blocks in each.")
                    : ctrans("Scroll to the end of the phone preview.") }}</p>

                <div class="flex flex-col gap-2">
                    <button
                        v-for="view in check.views"
                        :key="view"
                        type="button"
                        :disabled="!isReady"
                        class="flex items-center gap-2 rounded border px-3 py-2 text-left disabled:opacity-50"
                        :class="currentView === view ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)] night:bg-gray-100' : 'border-gray-200 hover:bg-gray-50'"
                        @click="showView(view)"
                    >
                        <FontAwesomeIcon :icon="seenViews.includes(view) ? faCheckCircle : faCircle" :class="seenViews.includes(view) ? 'text-green-600' : 'text-gray-400'" fixed-width aria-hidden="true" />
                        <span class="font-medium">{{ viewLabels[view] }}</span>
                        <span class="ml-auto text-xs text-gray-500">{{ seenViews.includes(view) ? ctrans("Seen to the end") : ctrans("Not seen to the end") }}</span>
                    </button>
                </div>

                <div v-if="issues.length" class="rounded border border-amber-300 bg-amber-50 p-3 text-amber-800">
                    <div class="flex items-center gap-2 font-medium">
                        <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                        {{ ctrans("Possible problems on mobile") }}
                    </div>
                    <ul class="mt-1 list-inside list-disc text-xs">
                        <li v-for="issue in issues" :key="issue.key">
                            {{ issue.text }}<template v-if="hasLoginViews"> ({{ viewLabels[issue.view] }})</template>
                        </li>
                    </ul>
                </div>

                <label v-if="!isSkipping" :for="confirmInputId" class="flex items-center gap-2" :class="isEverythingSeen ? 'cursor-pointer' : 'opacity-50'">
                    <PureCheckbox :id="confirmInputId" v-model="isConfirmed" :disabled="!isEverythingSeen" />
                    {{ ctrans("I have checked this on mobile") }}
                </label>

                <template v-if="check.can_skip">
                    <button type="button" class="w-fit text-xs text-gray-500 underline hover:text-gray-700" @click="isSkipping = !isSkipping">
                        {{ isSkipping ? ctrans("Do the mobile check instead") : ctrans("Urgent fix: publish without the mobile check") }}
                    </button>
                    <div v-if="isSkipping">
                        <div class="mb-1 text-xs font-medium">{{ ctrans("Reason") }} <span class="text-red-500">*</span></div>
                        <PureTextarea v-model="skipReason" :rows="3" maxlength="500" />
                    </div>
                </template>

                <p v-if="errorMessage" class="text-xs text-red-600">{{ errorMessage }}</p>
            </div>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="isPublishing" @click="emit('update:visible', false)">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" class="shrink-0" :label="ctrans('Reload preview')" :disabled="isPublishing || isSaving" @click="restart">
                    <template #icon><FontAwesomeIcon :icon="faSync" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Publish')" :disabled="!canPublish" :loading="isPublishing" @click="publish">
                    <template #icon><FontAwesomeIcon :icon="faRocketLaunch" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
