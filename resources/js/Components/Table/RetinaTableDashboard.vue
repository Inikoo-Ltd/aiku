<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { ref, computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { Link } from "@inertiajs/vue3"
import { useLocaleStore } from "@/Stores/locale"
import IconField from "primevue/iconfield"
import InputIcon from "primevue/inputicon"
import InputText from "@/Components/Pure/InputText.vue"

const locale = useLocaleStore()

const props = defineProps<{
	data: Array<{ reference: string; icon: string; route: string; total: number }>
}>()

const searchQuery = ref("")

// Filtered data
const filteredData = computed(() => {
	return props.data.filter((item) =>
		item.reference.toLowerCase().includes(searchQuery.value.toLowerCase())
	)
})

const printLabelByType = (label: string | undefined, data: {}) => {
    switch (data.format) {
        case 'currency':
            return locale.currencyFormat(data.currency_code || 'usd', Number(label))
        default:
            return label
    }
}
</script>

<template>
	<div class="bg-white text-gray-800 rounded-lg p-6 shadow-md border border-gray-200">
		<!-- Search Header -->

		<!-- Table Content -->
		<div>
			<template v-if="filteredData.length">
				<div class="font-bold">
					{{ ctrans("Unpaid invoices") }} ({{ filteredData.length }})
				</div>
				<div class="grid grid-cols-12 gap-1.5">
					<div
						v-for="item in filteredData"
						:key="item.reference"
						class="col-span-12 flex items-center last:border-b py-1">
						<!-- Icon -->
						<div class="mr-4">
							<FontAwesomeIcon :icon="item.icon" fixed-width class="text-gray-500" />
						</div>

						<!-- Reference with Link -->
						<div class="flex-grow text-gray-800">
							<Link :href="item.route">
								<span class="primaryLink">{{ item.reference }}</span>
							</Link>
						</div>

						<!-- {{ item.currency_code }} == -->
						<!-- total -->
						<div class="text-right text-gray-700">
							{{ printLabelByType(item.total, item) }}
						</div>
					</div>
				</div>
			</template>
			<template v-else>
				<div class="text-center text-gray-500 py-4">{{ ctrans("All invoices are paid") }}</div>
			</template>
		</div>
	</div>
</template>

<style scoped>
.search-container {
	transition: width 0.3s ease;
}
</style>
