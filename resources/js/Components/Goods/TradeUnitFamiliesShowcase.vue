<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { faAlbumCollection } from "@fal";
import { library } from "@fortawesome/fontawesome-svg-core";
import ProductCategoryCard from "@/Components/ProductCategoryCard.vue";
import SalesAnalysisTeaser from "@/Components/SalesAnalysis/SalesAnalysisTeaser.vue";
import SalesAnalysisMovers from "@/Components/SalesAnalysis/SalesAnalysisMovers.vue";

library.add(faAlbumCollection);
const props = withDefaults(defineProps<{
    data: {};
    isMaster?: boolean
    salesAnalysisTeaser?: object
}>(), {
    // Default values
    isMaster: false,
});

</script>

<template>
    <div class="w-full px-4 py-3 shadow-sm">
		<span class="text-xl font-semibold text-gray-800 whitespace-pre-wrap">
			<span class="flex align-middle">
				{{ data.tradeUnitFamily?.name }} 
                <span v-if="data.brand?.name" v-tooltip="ctrans('Click to go to Brand')"
                    class="border border-gray-400 bg-gray-200 rounded-md px-2 py-1 font-light text-sm cursor-pointer hover:opacity-[80%] transition ease-in-out whitespace-nowrap">
                    {{ data.brand?.name }}
                </span>
			</span>
		</span>
	</div>
	<div class="mx-4 mt-4">
		<SalesAnalysisTeaser :teaser="salesAnalysisTeaser" class="mb-4" />
		<SalesAnalysisMovers :teaser="salesAnalysisTeaser" class="mb-4" />
	</div>
	<div class="grid gap-4 mx-3 lg:mx-0">
		<!-- Sidebar -->
		<div class="space-y-3 lg:space-y-6">
			<!-- Image Preview -->
			<div class="bg-white rounded-xl px-4 lg:px-5">
				<div v-if="data.tradeUnitFamily?.description" class="bg-white mb-4 lg:mb-5 py-2 px-3 font-light rounded-md border w-full flex">
                    {{ data.tradeUnitFamily?.description }}
                </div>
				<dd class="font-medium flex flex-wrap gap-1 mb-2">
					<span v-for="tag in data.tags ?? []" :key="tag.id" v-tooltip="'tag'"
						class="px-2 py-0.5 rounded-full text-xs bg-green-50 border border-blue-100">
						{{ tag.name }}
					</span>
				</dd>
			</div>
		</div>
    </div>
</template>
