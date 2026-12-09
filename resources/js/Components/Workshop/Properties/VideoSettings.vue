<script setup lang="ts">
import { computed, ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import Select from "primevue/select"
import InputText from "primevue/inputtext"
import Textarea from "primevue/textarea"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes } from "@fal"
import HostedVideoChooser from "@/Components/Video/HostedVideoChooser.vue"
import { ctrans } from "@/Composables/useTrans"
import { isVideoFile, videoPosterUrl } from "@/Composables/hostedVideo"

type VideoSetup = {
	by_url: boolean
	source: string | null
	embed_code: string | null
}

type SourceType = "hosted" | "url" | "embed"

const props = defineProps<{
	modelValue: VideoSetup | null
}>()

const emits = defineEmits<{
	(e: "update:modelValue", value: VideoSetup): void
}>()

const page = usePage()
const isVimeoAllowed = computed(() => Boolean(page.props.allow_vimeo_videos))

const startingType = (): SourceType => {
	if (props.modelValue?.by_url === false) {
		return "embed"
	}
	const source = props.modelValue?.source
	return !source || videoPosterUrl(source) ? "hosted" : "url"
}

const sourceType = ref<SourceType>(startingType())
const source = ref(props.modelValue?.source ?? "")
const embedCode = ref(props.modelValue?.embed_code ?? "")
const vimeoError = ref<string | null>(null)

const typeOptions = computed(() => [
	{ label: ctrans("Our video"), value: "hosted" },
	{ label: ctrans("Video link"), value: "url" },
	{ label: ctrans("Embed code"), value: "embed" },
])

const hostedPoster = computed(() => (isVideoFile(source.value) ? videoPosterUrl(source.value) : null))

const isNewVimeo = (value: string, saved: string | null | undefined) =>
	!isVimeoAllowed.value && /vimeo\.com/i.test(value) && value !== (saved ?? "")

const emitUpdate = () => {
	const newVimeo = sourceType.value === "embed"
		? isNewVimeo(embedCode.value, props.modelValue?.embed_code)
		: isNewVimeo(source.value, props.modelValue?.source)

	vimeoError.value = newVimeo ? ctrans("Vimeo videos are no longer used. Upload the video instead.") : null
	if (newVimeo) {
		return
	}

	emits("update:modelValue", {
		by_url: sourceType.value !== "embed",
		source: source.value,
		embed_code: embedCode.value,
	})
}

const onTypeChange = () => {
	vimeoError.value = null
	emitUpdate()
}

const onHostedChosen = (url: string) => {
	source.value = url
	emitUpdate()
}

const removeVideo = () => {
	source.value = ""
	emitUpdate()
}
</script>

<template>
	<div class="space-y-4">
		<div class="flex flex-col gap-2">
			<label class="text-sm font-medium">{{ ctrans("Video source") }}</label>
			<Select v-model="sourceType" :options="typeOptions" optionLabel="label" optionValue="value" class="w-full" @change="onTypeChange" />
		</div>

		<div v-show="sourceType === 'hosted'" class="space-y-3">
			<div v-if="source" class="flex items-start gap-3 rounded border border-gray-200 p-2">
				<div class="aspect-video w-32 shrink-0 overflow-hidden rounded bg-black">
					<img v-if="hostedPoster" :src="hostedPoster" alt="" class="h-full w-full object-contain" />
				</div>
				<div class="min-w-0 flex-1 text-xs">
					<a :href="source" target="_blank" rel="noopener" class="block truncate text-gray-500 hover:underline">{{ source }}</a>
					<button type="button" class="mt-2 text-gray-500 hover:text-red-500 hover:underline" @click="removeVideo">
						{{ ctrans("Remove video") }}
					</button>
				</div>
			</div>
			<HostedVideoChooser @chosen="onHostedChosen" />
		</div>

		<div v-if="sourceType === 'url'" class="flex flex-col gap-2">
			<label class="text-sm font-medium">{{ ctrans("Video link") }}</label>
			<InputText v-model="source" class="w-full" placeholder="https://www.youtube.com/watch?v=…" @input="emitUpdate" />
		</div>

		<div v-else-if="sourceType === 'embed'" class="flex flex-col gap-2">
			<label class="text-sm font-medium">{{ ctrans("Embed HTML") }}</label>
			<Textarea v-model="embedCode" autoResize rows="5" class="w-full" :placeholder="ctrans('Paste a YouTube embed code here')" @input="emitUpdate" />
		</div>

		<p v-if="vimeoError" class="flex items-start gap-1 text-xs text-red-600">
			<FontAwesomeIcon :icon="faTimes" class="mt-0.5" fixed-width />
			{{ vimeoError }}
		</p>
	</div>
</template>
