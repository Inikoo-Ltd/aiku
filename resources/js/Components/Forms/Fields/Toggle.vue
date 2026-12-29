<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Switch } from "@headlessui/vue"
import { get as getLodash, isNull, set } from "lodash-es"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faCheck } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import { ctrans } from "@/Composables/useTrans"
import { faWarning } from "@fortawesome/free-solid-svg-icons"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { Link } from "@inertiajs/vue3"
import { routeType } from "@/types/route"
library.add(faTimes, faCheck)
defineOptions({ inheritAttrs: false })

interface DirectionalWarning {
	title: string
	text: string
	confirmLabel?: string
}

const props = defineProps<{
	form: any
	fieldName: string
	options?: any
	submit?: Function
	fieldData?: {
		type: string
		placeholder: string
		readonly?: boolean
		disabled?: boolean
		copyButton: boolean
		maxLength?: number
		noIcon?: boolean
		suffixImage?: string
		warningText?: string
		warningTextHtml?: string
		warningBox?: string
		warnTitle?: string
		confirmLabel?: string
		warnOnEnableOnly?: boolean
		warnOn?: DirectionalWarning   // Asked before turning on, instead of warnTitle/warningText
		warnOff?: DirectionalWarning  // Asked before turning off
		submitOnConfirm?: boolean
		description?: string | string[]
		single_description?: string
		descriptionLinks?: {   // EditShop
            [key: string]: {
                label?: string
                route?: routeType
            }
        }
	}
}>()

const emits = defineEmits()

const updateFormValue = (newValue) => {
	let target = props.form
	if (Array.isArray(props.fieldName)) {
		set(target, props.fieldName, newValue)
	} else {
		target[props.fieldName] = newValue
	}
	emits("update:form", target, newValue)
}

const setFormValue = (data: Object, fieldName: String) => {
	if (Array.isArray(fieldName)) {
		return getNestedValue(data, fieldName)
	} else {
		if (isNull(data[fieldName]) || data[fieldName] == "") {
			updateFormValue(false)
			return false
		} else {
			return data[fieldName]
		}
	}
}

const getNestedValue = (obj: Object, keys: Array) => {
	return keys.reduce((acc, key) => {
		if (acc && typeof acc === "object" && key in acc) return acc[key]
		return false
	}, obj)
}

const value = ref(setFormValue(props.form, props.fieldName))

const descriptionLines = computed(() => {
	if (!props.fieldData?.description) {
		return []
	}

	return Array.isArray(props.fieldData.description)
		? props.fieldData.description
		: [props.fieldData.description]
})

watch(value, (newValue) => {
	updateFormValue(newValue)
	props.form.errors[props.fieldName] = ""
})

// Taken when the modal opens, so the copy does not flip while it closes after confirming
const pendingWarning = ref<DirectionalWarning | undefined>()

const clearAndWarn = (newValue: boolean) => {
	props.form.errors[props.fieldName] = null
	if (props.fieldData?.warnOn || props.fieldData?.warnOff) {
		pendingWarning.value = newValue ? props.fieldData.warnOn : props.fieldData.warnOff
		return !!pendingWarning.value
	}
	if (
		!props.fieldData?.warningText &&
		!props.fieldData?.warningTextHtml &&
		!props.fieldData?.warningBox
	) {
		return false
	}
	return true
}

const getDescriptionSegments = (description: string) => {
	const matches = description.matchAll(/@([^@]+)@/g)
	const segments: Array<{
		text: string
		route?: routeType
	}> = []

	let currentIndex = 0

	for (const match of matches) {
		const [fullMatch, token] = match
		const tokenIndex = match.index ?? 0

		if (tokenIndex > currentIndex) {
			segments.push({
				text: description.slice(currentIndex, tokenIndex),
			})
		}

		const link = props.fieldData?.descriptionLinks?.[token]

		segments.push({
			text: link?.label ?? token,
			route: link?.route,
		})

		currentIndex = tokenIndex + fullMatch.length
	}

	if (currentIndex < description.length) {
		segments.push({
			text: description.slice(currentIndex),
		})
	}

	return segments.length > 0 ? segments : [{ text: description }]
}
</script>
<template>
	<div>
		<div class="flex items-center gap-3">
			<ModalConfirmation
				:title="pendingWarning?.title ?? fieldData?.warnTitle ?? ctrans('Are you sure you want to proceed?')"
				:description="
					pendingWarning?.text ?? fieldData?.warningText ?? ctrans('Enabling this would have direct consequences')
				"
				hideCancel>
				<template v-if="fieldData?.warningTextHtml || fieldData?.warningBox" #description>
					<div class="mt-2 space-y-3">
						<!-- warningTextHtml is blueprint copy authored in PHP, never user input -->
						<p
							v-if="fieldData?.warningTextHtml"
							class="text-sm text-gray-500"
							v-html="fieldData.warningTextHtml"></p>
						<p v-else class="text-sm text-gray-500">{{ fieldData?.warningText }}</p>
						<div
							v-if="fieldData?.warningBox"
							class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700">
							{{ fieldData.warningBox }}
						</div>
					</div>
				</template>
				<template #default="{ isOpenModal, changeModel }">
					<Switch
						v-model="value"
						@update:modelValue="
							() => {
								if (clearAndWarn(value) && !(fieldData?.warnOnEnableOnly && !value)) {
									value = !value
									changeModel()
									return
								}
								if (fieldData?.submitOnConfirm) {
									updateFormValue(value)
									submit?.()
								}
							}
						"
						class="pr-1 relative inline-flex h-6 w-12 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-opacity-75"
						:style="{ backgroundColor: value ? 'var(--app-accent, #6366f1)' : 'color-mix(in srgb, var(--app-accent, #6366f1) 20%, var(--tone-canvas, white))' }"
						:class="[
							form.errors[fieldName] ? 'errorShake' : '',
							fieldData?.disabled ? 'cursor-not-allowed' : 'cursor-pointer'
						]"
						:disabled="fieldData?.disabled"
					>
						<span
							aria-hidden="true"
							:class="value ? 'translate-x-6 bg-white ' : 'translate-x-0 bg-gray-50 night:bg-gray-400'"
							class="flex items-center justify-center pointer-events-none h-full w-1/2 transform rounded-full shadow-lg ring-0 transition">
							<template v-if="!fieldData?.noIcon">
								<FontAwesomeIcon
									v-if="value"
									icon="fal fa-check"
									class="text-sm text-green-500"
									fixed-width
									aria-hidden="true" />
								<FontAwesomeIcon
									v-else
									icon="fal fa-times"
									class="text-sm text-red-500"
									fixed-width
									aria-hidden="true" />
							</template>
						</span>
					</Switch>
				</template>
				<template #btn-yes="{ closeModal }">
					<Button
						:label="pendingWarning?.confirmLabel ?? fieldData?.confirmLabel ?? ctrans('Confirm')"
						@click="
							() => {
								value = !value
								closeModal()
								if (fieldData?.submitOnConfirm) {
									updateFormValue(value)
									props.submit?.()
								}
							}
						"
						type="negative"
						:icon="faWarning" />
				</template>
			</ModalConfirmation>

			<slot v-if="fieldData.suffixImage" name="suffix-image">
				<img :src="fieldData.suffixImage" :alt="fieldData.label" class="h-9 w-9 shrink-0 object-contain" />
			</slot>
		</div>

		<ul v-if="descriptionLines.length" class="mt-2 space-y-1 text-sm text-gray-500 list-disc list-outside">
			<li v-for="(description, descriptionIndex) in descriptionLines" :key="descriptionIndex">
				<template v-for="(segment, segmentIndex) in getDescriptionSegments(description)"
					:key="`${descriptionIndex}-${segmentIndex}`">
					<Link
						v-if="segment.route?.name"
						:href="route(segment.route.name, segment.route.parameters)"
						class="underline transition hover:text-gray-700">
						{{ segment.text }}
					</Link>
					<span v-else>{{ segment.text }}</span>
				</template>
			</li>
		</ul>

		<p v-if="fieldData?.single_description" class="mt-2 text-sm text-gray-500">
			{{ fieldData.single_description }}
		</p>

		<p
			v-if="getLodash(form, ['errors', `${fieldName}`])"
			class="mt-2 text-sm text-red-600"
			:id="`${fieldName}-error`">
			{{ form.errors[fieldName] }}
		</p>
	</div>
</template>
