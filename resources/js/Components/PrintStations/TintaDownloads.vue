<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-17h-30m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faDownload } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import TintaLogo from "@/Components/PrintStations/TintaLogo.vue"
import { ctrans } from "@/Composables/useTrans"
import { formatBytes } from "@/Composables/useUploadLimits"
import type { TintaDownload } from "@/types/PrintStation"

const props = defineProps<{ downloads: TintaDownload[] }>()

const ownSystem = /Windows/i.test(navigator.userAgent) ? "windows" : /Mac/i.test(navigator.userAgent) ? "macos" : /Linux|X11/i.test(navigator.userAgent) ? "linux" : null
const isForThisComputer = (download: TintaDownload) => ownSystem !== null && download.platform.startsWith(ownSystem)
const ordered = computed(() => [...props.downloads].sort((first, second) => Number(isForThisComputer(second)) - Number(isForThisComputer(first))))
</script>

<template>
	<div class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg border border-gray-200 p-3.5 text-sm">
		<TintaLogo class="h-10 w-10 shrink-0" />
		<div class="min-w-52 flex-1">
			<h3 class="font-semibold text-gray-800">Tinta</h3>
			<p class="text-gray-600">{{ ctrans("The app that prints for aiku. Install it on your computer, then add the computer here.") }}</p>
			<p v-if="!downloads.length" class="mt-1 text-xs text-gray-500">{{ ctrans("This aiku has no installer of Tinta yet.") }}</p>
		</div>
		<div v-if="downloads.length" class="flex flex-wrap gap-2">
			<a v-for="download in ordered" :key="download.platform" :href="download.url" data-track="link:profile.tinta.download">
				<Button type="tertiary" size="s" :label="ctrans('Download for :system', { system: download.label })" v-tooltip="formatBytes(download.size)">
					<template #icon><FontAwesomeIcon :icon="faDownload" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
				</Button>
			</a>
		</div>
	</div>
</template>
