<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

const props = defineProps<{
	action: { label?: string, data?: Record<string, unknown>, route: { name: string, parameters: Record<string, unknown> }, exceptions?: { code: string | null, expected: number, received: number, issue: string, reference?: string }[] } | null
}>()

const emits = defineEmits<{
	(e: "close"): void
}>()

const locale = useLocaleStore()
const acknowledged = ref(false)
const error = ref<string | null>(null)
const loading = ref(false)

const exceptions = computed(() => props.action?.exceptions ?? [])
const withReference = computed(() => exceptions.value.some(line => line.reference))

watch(() => props.action, () => {
	acknowledged.value = false
	error.value = null
})

const submit = () => {
	const action = props.action
	if (!action) {
		return
	}
	router.patch(route(action.route.name, action.route.parameters), { ...(action.data ?? {}), acknowledge_exceptions: acknowledged.value }, {
		preserveScroll: true,
		onStart: () => { loading.value = true },
		onFinish: () => { loading.value = false },
		onSuccess: () => emits("close"),
		onError: (errors: Record<string, string>) => { error.value = Object.values(errors)[0] ?? ctrans("Something went wrong") },
	})
}
</script>

<template>
	<Dialog
		:visible="!!action"
		modal
		:header="action?.label ?? ctrans('Close delivery note')"
		:style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
		@update:visible="(visible: boolean) => { if (!visible) emits('close') }"
	>
		<div class="flex flex-col gap-3 text-sm">
			<template v-if="exceptions.length">
				<p class="text-gray-600">{{ ctrans("These lines differ from what was sent. Check them before closing.") }}</p>
				<div class="max-h-72 overflow-y-auto">
					<table class="w-full">
						<thead class="sticky top-0 bg-white">
							<tr class="border-b border-gray-200 text-left text-xs text-gray-500">
								<th class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ ctrans("SKO") }}</th>
								<th v-if="withReference" class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ ctrans("Delivery") }}</th>
								<th class="whitespace-nowrap py-1.5 pr-3 text-right font-medium">{{ ctrans("Expected") }}</th>
								<th class="whitespace-nowrap py-1.5 pr-3 text-right font-medium">{{ ctrans("Received") }}</th>
								<th class="whitespace-nowrap py-1.5 font-medium"></th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="(line, index) in exceptions" :key="index" class="border-b border-gray-100">
								<td class="py-1.5 pr-3 font-medium text-gray-800">{{ line.code }}</td>
								<td v-if="withReference" class="whitespace-nowrap py-1.5 pr-3 text-gray-500">{{ line.reference }}</td>
								<td class="py-1.5 pr-3 text-right tabular-nums">{{ locale.number(line.expected) }}</td>
								<td class="py-1.5 pr-3 text-right tabular-nums">{{ locale.number(line.received) }}</td>
								<td class="py-1.5" :class="line.received > line.expected ? 'text-amber-700' : 'text-red-600'">{{ line.issue }}</td>
							</tr>
						</tbody>
					</table>
				</div>
				<label class="flex items-center gap-2 text-gray-700">
					<Checkbox v-model="acknowledged" binary inputId="close-delivery-note-acknowledge" />
					<span>{{ ctrans("I have checked these lines") }}</span>
				</label>
			</template>
			<p v-else class="text-gray-600">{{ ctrans("Every line was received as sent.") }}</p>
			<p class="text-gray-500">{{ ctrans("Closing books the delivery in and starts its costing.") }}</p>
			<p v-if="error" class="text-red-600">{{ error }}</p>
		</div>

		<template #footer>
			<Button :label="ctrans('Cancel')" type="secondary" @click="emits('close')" />
			<Button
				:label="action?.label ?? ctrans('Close delivery note')"
				type="save"
				:loading="loading"
				:disabled="exceptions.length > 0 && !acknowledged"
				@click="submit"
			/>
		</template>
	</Dialog>
</template>
