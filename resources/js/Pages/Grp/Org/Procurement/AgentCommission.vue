<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPercent } from "@fal"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import AgentMonthlyInvoicesTable from "@/Components/Procurement/AgentMonthlyInvoicesTable.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faPercent)

defineProps<{
	title: string
	pageHead: PageHeadingTypes
	data: object
}>()
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<AgentMonthlyInvoicesTable :resource="data" />
</template>
