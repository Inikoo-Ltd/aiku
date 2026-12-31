<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faPrint, faTimes, faVideo } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

const props = defineProps<{
	action: {
		label: string
		style?: string
		tooltip?: string
		disabled?: boolean
		route: routeType
		packing_benches: { id: number; code: string }[]
		bench_printers_route?: routeType | null
	}
}>()

type PrinterState = "online" | "offline" | "no_printer" | "unknown"

const visible = ref(false)
const submittingBenchId = ref<number | null>(null)
const errorMessage = ref<string | null>(null)
const printerStates = ref<Record<number, PrinterState>>({})

const printerLabels = computed<Partial<Record<PrinterState, string>>>(() => ({
	online: ctrans("Online"),
	offline: ctrans("Offline"),
	no_printer: ctrans("No printer"),
}))

const open = async () => {
	errorMessage.value = null
	visible.value = true
	if (!props.action.bench_printers_route) {
		return
	}
	try {
		printerStates.value = (await axios.get(route(props.action.bench_printers_route.name, props.action.bench_printers_route.parameters))).data
	} catch (error) {
		console.error(error)
	}
}

const startPacking = (benchId: number) => {
	router.patch(
		route(props.action.route.name, props.action.route.parameters),
		{ packing_bench: benchId },
		{
			preserveScroll: true,
			onStart: () => {
				submittingBenchId.value = benchId
				errorMessage.value = null
			},
			onSuccess: () => {
				visible.value = false
			},
			onError: (errors) => {
				errorMessage.value = errors.packing_bench ?? Object.values(errors)[0] ?? ctrans("Could not start packing, please try again")
			},
			onFinish: () => {
				submittingBenchId.value = null
			},
		}
	)
}
</script>

<template>
	<div>
		<ButtonWithLink
			v-if="!action.packing_benches?.length"
			:label="action.label"
			:style="action.style"
			v-tooltip="action.tooltip"
			:disabled="action.disabled"
			:routeTarget="action.route"
		/>
		<Button
			v-else
			:label="action.label"
			:style="action.style"
			v-tooltip="action.tooltip"
			:disabled="action.disabled"
			@click="open"
		/>

		<Dialog v-model:visible="visible" modal :header="ctrans('Which bench are you packing on?')" :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
			<div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
				<button
					v-for="bench in action.packing_benches"
					:key="bench.id"
					type="button"
					:disabled="submittingBenchId !== null"
					class="flex flex-col items-center justify-center gap-1 rounded-lg border border-gray-300 bg-gray-50 text-gray-800 whitespace-nowrap hover:border-[var(--app-accent)] hover:bg-[var(--app-accent-soft)] disabled:cursor-not-allowed disabled:opacity-60"
					:class="action.bench_printers_route ? 'h-24' : 'h-20'"
					@click="startPacking(bench.id)"
				>
					<span class="flex items-center gap-2 text-2xl font-bold">
						<LoadingIcon v-if="submittingBenchId === bench.id" />
						<FontAwesomeIcon v-else-if="!action.bench_printers_route" :icon="faVideo" class="text-base text-gray-400" fixed-width aria-hidden="true" />
						{{ bench.code }}
					</span>
					<span v-if="action.bench_printers_route" class="flex h-4 items-center gap-1 text-xs" :class="printerStates[bench.id] === 'offline' ? 'text-red-700' : 'text-gray-600'">
						<template v-if="printerLabels[printerStates[bench.id]]">
							<FontAwesomeIcon :icon="printerStates[bench.id] === 'offline' ? faBan : faPrint" fixed-width aria-hidden="true" />
							{{ printerLabels[printerStates[bench.id]] }}
						</template>
					</span>
				</button>
			</div>
			<p v-if="action.bench_printers_route" class="mt-4 text-sm text-gray-700">{{ ctrans("Your labels come out at the bench you choose.") }}</p>
			<p v-if="errorMessage" class="mt-3 text-xs text-red-600">{{ errorMessage }}</p>

			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
						<template #icon>
							<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>
