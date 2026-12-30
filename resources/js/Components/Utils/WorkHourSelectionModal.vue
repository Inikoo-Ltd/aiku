<script setup lang="ts">
import { ref, computed, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Dropdown from "@/Components/Pure/Select.vue"
import RadioButton from "@/Components/Pure/RadioButton.vue"
import axios from "axios"

interface WorkSchedule {
	id: number
	name: string
	type: string
	is_active: boolean
}

interface Props {
	visible: boolean
	allowShift: boolean
	shiftSchedules: WorkSchedule[]
}

interface Emits {
	(e: "update:visible", value: boolean): void
	(e: "confirm", workScheduleId: number | null): void
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

const localVisible = computed({
	get: () => props.visible,
	set: (value) => emit("update:visible", value),
})

const selectedType = ref<"default" | "shift">("default")
const selectedShiftId = ref<number | null>(null)

const availableShifts = computed(() => {
	return props.shiftSchedules.filter((s) => s.type === "shift" && s.is_active)
})

const canConfirm = computed(() => {
	if (selectedType.value === "default") {
		return true
	}
	return selectedShiftId.value !== null
})

const closeModal = () => {
	emit("update:visible", false)
}

const handleConfirm = () => {
	const workScheduleId = selectedType.value === "shift" ? selectedShiftId.value : null
	emit("confirm", workScheduleId)
	closeModal()
}

watch(
	() => props.visible,
	(newValue) => {
		if (newValue) {
			selectedType.value = "default"
			selectedShiftId.value = null
		}
	}
)
</script>

<template>
	<Dialog
		v-model:visible="localVisible"
		modal
		:closable="false"
		class="w-[95vw] max-w-[95vw] sm:w-[560px] sm:max-w-[560px]">
		<div class="space-y-6 py-4">
			<div>
				<h3 class="text-xl font-semibold text-gray-800 mb-2">
					{{ ctrans("Select Working Hours") }}
				</h3>
				<p class="text-sm text-gray-500">
					{{ ctrans("Choose your work schedule for this clocking") }}
				</p>
			</div>

			<div class="space-y-4">
				<div
					class="flex items-center gap-3 p-3 border rounded-lg cursor-pointer hover:bg-gray-50 transition-colors"
					:class="{ 'border-blue-500 bg-blue-50': selectedType === 'default' }"
					@click="selectedType = 'default'">
					<RadioButton v-model="selectedType" value="default" inputId="default" />
					<label for="default" class="flex-1 cursor-pointer">
						<div class="font-medium text-gray-800">{{ ctrans("Default Schedule") }}</div>
						<div class="text-xs text-gray-500">
							{{ ctrans("Your regular working hours") }}
						</div>
					</label>
				</div>

				<div
					class="flex items-center gap-3 p-3 border rounded-lg transition-colors"
					:class="[
						allowShift
							? 'cursor-pointer hover:bg-gray-50'
							: 'opacity-50 cursor-not-allowed bg-gray-100',
						{ 'border-blue-500 bg-blue-50': selectedType === 'shift' },
					]"
					@click="allowShift ? (selectedType = 'shift') : null">
					<RadioButton
						v-model="selectedType"
						value="shift"
						inputId="shift"
						:disabled="!allowShift" />
					<label
						for="shift"
						class="flex-1"
						:class="allowShift ? 'cursor-pointer' : 'cursor-not-allowed'">
						<div class="font-medium text-gray-800">{{ ctrans("Shift Schedule") }}</div>
						<div class="text-xs text-gray-500">
							{{
								allowShift
									? ctrans("Select a specific shift")
									: ctrans("Shift not enabled for your account")
							}}
						</div>
					</label>
				</div>

				<div v-if="selectedType === 'shift' && allowShift" class="ml-8 mt-3">
					<label class="block text-sm font-medium text-gray-700 mb-2">
						{{ ctrans("Select Shift") }}
					</label>
					<Dropdown
						v-model="selectedShiftId"
						:options="availableShifts"
						optionLabel="name"
						optionValue="id"
						:placeholder="ctrans('Choose a shift')"
						class="w-full"
						:disabled="!allowShift" />
					<p v-if="availableShifts.length === 0" class="text-xs text-gray-500 mt-1">
						{{ ctrans("No shift schedules available") }}
					</p>
				</div>
			</div>

			<div class="flex gap-3 pt-4">
				<Button :label="ctrans('Cancel')" type="exit" @click="closeModal" full />
				<Button
					:label="ctrans('Confirm')"
					type="save"
					@click="handleConfirm"
					:disabled="!canConfirm"
					full />
			</div>
		</div>
	</Dialog>
</template>
