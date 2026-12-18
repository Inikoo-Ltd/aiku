<script setup lang="ts">
import AutoBannerIris from "@/Iris/Components/IrisBlocks/AutoBannerIris.vue"
import { ctrans } from "@/Composables/useTrans"

const props = defineProps<{
	modelValue: {
		title?: string | null
		lines?: any[]
	}
	screenType: "mobile" | "tablet" | "desktop"
	indexBlock?: number
}>()
</script>

<template>
	<div>
		<AutoBannerIris v-if="modelValue?.lines?.length" :fieldValue="modelValue" :screenType="screenType" :indexBlock="indexBlock" />
		<div v-else class="m-4 rounded border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
			{{ ctrans("Automatic banner: no lines chosen yet for this website. They are chosen every night from trending, seasonal, best-selling and new lines in stock.") }}
		</div>
	</div>
</template>
