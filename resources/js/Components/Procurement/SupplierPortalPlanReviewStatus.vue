<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import DatePicker from "primevue/datepicker"
import Textarea from "primevue/textarea"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarCheck, faCheck, faTimes, faHourglassHalf, faUserCheck, faPauseCircle, faCircle } from "@fal"

library.add(faCalendarCheck, faCheck, faTimes, faHourglassHalf, faUserCheck, faPauseCircle, faCircle)

export type PlanReviewState = "not_requested" | "awaiting_review" | "reviewed" | "deferred"

export interface PlanReview {
	organisation: string
	state: PlanReviewState
	state_label: string
	requested_at: string | null
	respond_by: string | null
	published_at: string | null
	version: number | null
	next_review_on: string | null
	message: string | null
}

const props = defineProps<{
	reviews: PlanReview[]
	submitUrl: string | null
	reloadOnly: string[]
}>()

const day = (date: string) => useFormatTime(date, { formatTime: "dd MMM yyyy" })

const stateIcon: Record<PlanReviewState, { icon: string; class: string }> = {
	not_requested: { icon: "fal fa-circle", class: "text-gray-400" },
	awaiting_review: { icon: "fal fa-hourglass-half", class: "text-amber-600" },
	reviewed: { icon: "fal fa-user-check", class: "text-green-600" },
	deferred: { icon: "fal fa-pause-circle", class: "text-amber-600" },
}

const progress = computed(() => props.reviews.map((review) => `${review.organisation} ${review.state_label.toLowerCase()}`).join(" · "))

const canRequest = computed(() => props.reviews.some((review) => review.state !== "awaiting_review"))

const isOpen = ref(false)
const respondBy = ref<Date | null>(null)
const note = ref("")
const isSending = ref(false)
const error = ref<string | null>(null)
const sentMessage = ref<string | null>(null)

const today = new Date()

const isoDay = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"
const fullWidthInput = { pcInputText: { root: { class: "!w-full" } } }

const blockedReason = computed(() => (props.submitUrl ? null : ctrans("This is a staff preview: only the supplier can ask for a review, from its own page.")))

async function send() {
	if (!props.submitUrl) {
		return
	}
	isSending.value = true
	error.value = null
	try {
		const response = await axios.post(
			props.submitUrl,
			{ respond_by: respondBy.value ? isoDay(respondBy.value) : null, note: note.value.trim() || null },
			{ headers: { Accept: "application/json" } },
		)
		const requested = Number(response.data.requested ?? 0)
		sentMessage.value = requested
			? ctrans("Sent to :count AW Group buyers. Each one reviews the plan of its company and you see the answer here.", { count: String(requested) })
			: ctrans("Your request is already with the buyers. You see their answer here.")
		isOpen.value = false
		note.value = ""
		respondBy.value = null
		router.reload({ only: props.reloadOnly })
	} catch (exception: any) {
		const fieldErrors = exception?.response?.data?.errors
		error.value = fieldErrors ? (Object.values(fieldErrors).flat()[0] as string) : exception?.response?.data?.message ?? ctrans("Something went wrong")
	} finally {
		isSending.value = false
	}
}
</script>

<template>
	<div class="rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
		<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
			<div class="min-w-0 space-y-2">
				<p class="text-sm font-medium text-gray-800">{{ ctrans("Buyer review") }}</p>
				<p v-if="reviews.length" class="text-xs text-gray-500">{{ progress }}</p>
				<ul class="space-y-1.5 text-xs">
					<li v-for="review in reviews" :key="review.organisation" class="flex flex-wrap items-start gap-x-2 gap-y-0.5">
						<FontAwesomeIcon :icon="stateIcon[review.state].icon" :class="stateIcon[review.state].class" class="mt-0.5" fixed-width aria-hidden="true" />
						<span class="font-medium text-gray-800">{{ review.organisation }}</span>
						<span class="text-gray-600">{{ review.state_label }}</span>
						<span v-if="review.state === 'awaiting_review' && review.requested_at" class="text-gray-400">· {{ ctrans("asked :date", { date: day(review.requested_at) }) }}</span>
						<span v-if="review.state === 'awaiting_review' && review.respond_by" class="text-gray-400">· {{ ctrans("answer wanted by :date", { date: day(review.respond_by) }) }}</span>
						<span v-if="review.published_at" class="text-gray-400">· {{ ctrans("version :number of :date", { number: String(review.version ?? ""), date: day(review.published_at) }) }}</span>
						<span v-if="review.next_review_on" class="text-gray-400">· {{ ctrans("next review :date", { date: day(review.next_review_on) }) }}</span>
						<p v-if="review.message" class="basis-full pl-6 text-gray-600">{{ review.message }}</p>
					</li>
				</ul>
				<p v-if="sentMessage" class="text-xs text-green-700">{{ sentMessage }}</p>
			</div>
			<div class="shrink-0">
				<Button
					type="tertiary"
					size="xs"
					:label="ctrans('Request buyer review')"
					:disabled="!canRequest || !!blockedReason"
					v-tooltip="blockedReason ?? (canRequest ? null : ctrans('Every buyer already has your request'))"
					data-track="action:supplier_portal_request_plan_review"
					@click="isOpen = true">
					<template #icon><FontAwesomeIcon icon="fal fa-calendar-check" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
				</Button>
			</div>
		</div>

		<Dialog v-model:visible="isOpen" modal :header="ctrans('Request buyer review')" class="w-[calc(100vw-2rem)] max-w-lg">
			<div class="space-y-4 text-sm">
				<p class="text-gray-600">{{ ctrans("Each AW Group company that may order from you gets your request. Its buyer checks the estimate, accepts or changes it, and publishes the answer on this page.") }}</p>
				<label class="block">
					<span class="text-xs font-medium text-gray-700">{{ ctrans("Answer wanted by (optional)") }}</span>
					<DatePicker v-model="respondBy" :minDate="today" dateFormat="dd M yy" :manualInput="false" showIcon iconDisplay="input" class="mt-1 w-full" :class="fieldFocusClass" :pt="fullWidthInput" />
				</label>
				<label class="block">
					<span class="text-xs font-medium text-gray-700">{{ ctrans("Note for the buyers (optional)") }}</span>
					<Textarea v-model="note" rows="3" autoResize maxlength="2000" class="mt-1 w-full" :class="fieldFocusClass" :placeholder="ctrans('e.g. we must order fabric for the summer range by the end of the month')" />
				</label>
				<p class="text-xs text-gray-400">{{ ctrans("For planning only. This is not a purchase order or authority to buy materials or begin production. Quantities and dates may change.") }}</p>
				<p v-if="error" class="text-xs text-red-600">{{ error }}</p>
			</div>
			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
						<template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
					</Button>
					<Button type="primary" full :label="ctrans('Send request')" :loading="isSending" :disabled="isSending" @click="send">
						<template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>
