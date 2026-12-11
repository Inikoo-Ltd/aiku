<script setup lang="ts">
import VideoPicker from "@/Components/Video/VideoPicker.vue"

type VideoSetup = {
	by_url: boolean
	source: string | null
	embed_code: string | null
}

const props = defineProps<{
	modelValue: VideoSetup | null
}>()

const emits = defineEmits<{
	(e: "update:modelValue", value: VideoSetup): void
}>()

const embedCode = () => (props.modelValue?.by_url === false ? props.modelValue?.embed_code : null)

const setSource = (source: string) => {
	emits("update:modelValue", { ...props.modelValue, by_url: true, source, embed_code: "" })
}
</script>

<template>
	<VideoPicker :src="modelValue?.by_url === false ? null : modelValue?.source" :embed-code="embedCode()"
		@chosen="setSource" @removed="setSource('')" />
</template>
