<!--
  - Author Louis Perez
  - Created on 29-09-2026-14h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts" generic="T extends string">
import SelectButton from "primevue/selectbutton"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle } from "@fal"

defineProps<{
	options: Array<{ label: string; value: T; icon?: any; tone?: "gray" | "emerald" | "amber" | "red" | "primary"; disabled?: boolean; count?: number; note?: string; help?: string; dot?: string }>
	ariaLabel?: string
	iconOnly?: boolean
	soft?: boolean
	multiple?: boolean
}>()

const model = defineModel<T | T[]>()
</script>

<template>
	<SelectButton v-model="model" :options="options" optionLabel="label" optionValue="value" optionDisabled="disabled" dataKey="value" :multiple="multiple" :allowEmpty="!!multiple" class="segmented-toggle" :class="{ 'segmented-toggle-soft': soft }" :aria-label="ariaLabel">
		<template #option="{ option }">
			<span v-tooltip="iconOnly ? option.label : undefined" :data-tone="option.tone" class="flex items-center gap-1.5">
				<span v-if="option.dot" class="h-1.5 w-1.5 rounded-full" :class="option.dot" aria-hidden="true" />
				<FontAwesomeIcon v-if="option.icon" :icon="option.icon" fixed-width aria-hidden="true" />
				<span :class="{ 'sr-only': iconOnly }">{{ option.label }}</span>
				<span v-if="option.count !== undefined" class="segmented-toggle-count">{{ option.count > 99 ? '99+' : option.count }}</span>
				<span v-if="option.note" class="text-[11px] tabular-nums opacity-60">{{ option.note }}</span>
				<span v-if="option.help" v-tooltip.top="option.help" class="segmented-toggle-help">
					<FontAwesomeIcon :icon="faInfoCircle" fixed-width aria-hidden="true" />
					<span class="sr-only">{{ option.help }}</span>
				</span>
			</span>
		</template>
	</SelectButton>
</template>

<style scoped>
.segmented-toggle {
	gap: 2px;
	padding: 2px;
	border-radius: 0.375rem;
	background-color: var(--tone-fill, #f3f4f6);
}
.segmented-toggle :deep(.p-togglebutton) {
	padding: 0;
	border: 0;
	border-radius: 0.25rem;
	background: transparent;
	color: theme('textColor.gray.600');
	font-size: 0.8125rem;
	line-height: 1.25rem;
	transition: background-color 0.15s, color 0.15s;
}
.segmented-toggle :deep(.p-togglebutton-content) {
	padding: 0.25rem 0.75rem;
	border-radius: 0.25rem;
	background: transparent;
	box-shadow: none;
}
.segmented-toggle :deep(.p-togglebutton:not(.p-togglebutton-checked):hover) {
	background-color: var(--tone-fill-strong, #e5e7eb);
	color: var(--tone-ink, #111827);
}
.segmented-toggle :deep(.p-togglebutton:not(.p-togglebutton-checked):active) {
	background-color: theme('backgroundColor.gray.300');
}
.segmented-toggle :deep(.p-togglebutton-checked) {
	font-weight: 600;
}
.segmented-toggle :deep(.p-togglebutton-checked .p-togglebutton-content) {
	background-color: #fff;
	color: var(--tone-ink, #111827);
	box-shadow: 0 1px 2px rgb(0 0 0 / 0.12), 0 0 0 1px var(--tone-line-strong, #d1d5db);
}
.segmented-toggle :deep(.p-togglebutton-checked .p-togglebutton-content svg) {
	color: theme('textColor.green.600');
}
.segmented-toggle-count {
	min-width: 1.25rem;
	padding: 0 0.375rem;
	border-radius: 9999px;
	background-color: var(--tone-fill-strong, #e5e7eb);
	color: var(--tone-ink-body, #374151);
	font-size: 0.6875rem;
	font-weight: 600;
	line-height: 1.125rem;
	text-align: center;
	font-variant-numeric: tabular-nums;
}
.segmented-toggle :deep(.p-togglebutton-checked) .segmented-toggle-count {
	background-color: var(--app-accent-soft);
	color: var(--app-accent-strong);
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone])) .segmented-toggle-count {
	background-color: color-mix(in srgb, currentColor 16%, transparent);
	color: inherit;
}
.segmented-toggle-help {
	display: inline-flex;
	opacity: 0.55;
	transition: opacity 0.15s;
}
.segmented-toggle-help:hover {
	opacity: 1;
}
.segmented-toggle :deep(.p-togglebutton-checked .p-togglebutton-content) .segmented-toggle-help svg {
	color: inherit;
}
.segmented-toggle :deep(.p-togglebutton:focus-visible) {
	outline: 2px solid var(--tone-ink-faint, #9ca3af);
	outline-offset: 1px;
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone="gray"])) {
	--tone-soft-text: theme('textColor.gray.700');
	--tone-text: theme('textColor.gray.500');
	--tone-bg: rgb(107 114 128);
	--tone-bg-strong: rgb(75 85 99);
	--tone-on: #fff;
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone="emerald"])) {
	--tone-soft-text: theme('textColor.emerald.700');
	--tone-text: theme('textColor.emerald.600');
	--tone-bg: rgb(16 185 129);
	--tone-bg-strong: rgb(5 150 105);
	--tone-on: #fff;
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone="amber"])) {
	--tone-soft-text: theme('textColor.amber.700');
	--tone-text: theme('textColor.amber.600');
	--tone-bg: rgb(251 191 36);
	--tone-bg-strong: rgb(245 158 11);
	--tone-on: rgb(69 26 3);
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone="primary"])) {
	--tone-text: var(--app-accent);
	--tone-bg: var(--app-accent);
	--tone-bg-strong: var(--app-accent-strong);
	--tone-on: var(--app-accent-text);
}
.segmented-toggle :deep(.p-togglebutton-content:has([data-tone="red"])) {
	--tone-soft-text: theme('textColor.red.700');
	--tone-text: theme('textColor.red.600');
	--tone-bg: rgb(220 38 38);
	--tone-bg-strong: rgb(185 28 28);
	--tone-on: #fff;
}
.segmented-toggle :deep(.p-togglebutton:not(.p-togglebutton-checked) .p-togglebutton-content:has([data-tone])) {
	color: var(--tone-text);
}
.segmented-toggle :deep(.p-togglebutton-checked .p-togglebutton-content:has([data-tone])) {
	background-color: var(--tone-bg);
	color: var(--tone-on);
}
.segmented-toggle :deep(.p-togglebutton-checked:hover .p-togglebutton-content:has([data-tone])) {
	background-color: var(--tone-bg-strong);
}
/* Soft: the tone only tints the chosen option and the counts, for quiet filters */
.segmented-toggle-soft :deep(.p-togglebutton:not(.p-togglebutton-checked) .p-togglebutton-content:has([data-tone])) {
	color: theme('textColor.gray.600');
}
.segmented-toggle-soft :deep(.p-togglebutton-checked .p-togglebutton-content:has([data-tone])) {
	background-color: color-mix(in srgb, var(--tone-bg) 14%, var(--tone-canvas, #fff));
	color: var(--tone-soft-text);
	box-shadow: 0 0 0 1px color-mix(in srgb, var(--tone-bg) 35%, transparent);
}
.segmented-toggle-soft :deep(.p-togglebutton-checked:hover .p-togglebutton-content:has([data-tone])) {
	background-color: color-mix(in srgb, var(--tone-bg) 20%, var(--tone-canvas, #fff));
}
.segmented-toggle-soft :deep(.p-togglebutton-content:has([data-tone])) .segmented-toggle-count {
	background-color: color-mix(in srgb, var(--tone-bg) 16%, transparent);
	color: var(--tone-soft-text);
}
</style>
