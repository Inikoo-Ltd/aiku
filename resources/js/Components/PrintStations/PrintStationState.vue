<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faCheckCircle, faExclamationTriangle, faMinusCircle } from "@fal"
import type { PrintStationTone } from "@/types/PrintStation"

defineProps<{
	tone: PrintStationTone
	text: string
}>()

const icons = { none: faMinusCircle, ok: faCheckCircle, warn: faExclamationTriangle, off: faBan }
const colours = { none: "text-gray-600", ok: "text-green-700", warn: "text-amber-700", off: "text-red-700" }
</script>

<template>
	<span class="inline-flex items-start gap-1.5" :class="colours[tone]">
		<FontAwesomeIcon :icon="icons[tone]" class="mt-0.5 shrink-0" fixed-width aria-hidden="true" />
		<span>{{ text }}</span>
	</span>
</template>
