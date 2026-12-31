<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDesktop, faPlus, faPrint } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import TintaCodeDialog from "@/Components/Tinta/TintaCodeDialog.vue"
import TintaComputers from "@/Components/Tinta/TintaComputers.vue"
import TintaPrints from "@/Components/Tinta/TintaPrints.vue"
import { capitalize } from "@/Composables/capitalize"
import { useTabChange } from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { Navigation } from "@/types/Tabs"
import type { routeType } from "@/types/route"
import type { TintaComputer, TintaPrints as Prints, TintaOverview, TintaDownload } from "@/types/Tinta"

library.add(faDesktop, faPrint)

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	tabs: { current: string; navigation: Navigation }
	canEdit: boolean
	storeRoute: routeType
	downloads: TintaDownload[]
	computers?: TintaOverview
	prints?: Prints
}>()

const currentTab = ref(props.tabs.current)
const changeTab = (tab: string) => useTabChange(tab, currentTab)
const isCodeOpen = ref(false)
const stationForCode = ref<{ id: number; name: string; computer_name: string; isPaired: boolean } | null>(null)

const openCode = (station: TintaComputer | null) => {
	stationForCode.value = station ? { id: station.id, name: station.name, computer_name: station.computer_name, isPaired: station.state !== "waiting" } : null
	isCodeOpen.value = true
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead">
		<template #other>
			<Button v-if="canEdit" type="primary" :label="ctrans('Add computer')" data-track="button:tinta.add" @click="openCode(null)">
				<template #icon><FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" /></template>
			</Button>
		</template>
	</PageHeading>
	<Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="changeTab" />

	<TintaComputers v-if="currentTab === 'computers' && computers" :data="computers" :canEdit="canEdit" @renew="openCode" />
	<TintaPrints v-else-if="currentTab === 'prints' && prints" :data="prints" />
	<div v-else class="m-4 h-48 skeleton rounded-lg" />

	<TintaCodeDialog v-model:visible="isCodeOpen" :storeRoute="storeRoute" :station="stationForCode" :downloads="downloads" @changed="router.reload({ only: ['computers', 'tabs'] })" />
</template>
