<template>
	<div class="summaryCard overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
		<slot />
	</div>
</template>

<style scoped>
.summaryCard :deep(.app-accordion) {
	margin: 0 -1rem;
	border-top: 1px solid var(--tone-line, #e5e7eb);
}

.summaryCard :deep(.app-accordionpanel) {
	border-width: 0 0 1px 0;
	border-color: var(--tone-line, #e5e7eb);
}

.summaryCard :deep(.app-accordionpanel:last-child) {
	border-bottom-width: 0;
}

.summaryCard :deep(.app-accordionheader) {
	padding: 0.75rem 1rem;
	border-radius: 0;
}

.summaryCard :deep(.app-accordioncontent-content) {
	padding: 0 1rem 0.75rem !important;
}

@media (min-width: 1024px) {
	.summaryCard :deep(.app-accordion) {
		margin: 0 -1.25rem;
	}

	.summaryCard :deep(.app-accordionheader) {
		padding: 0.75rem 1.25rem;
	}

	.summaryCard :deep(.app-accordioncontent-content) {
		padding: 0 1.25rem 0.75rem !important;
	}
}
</style>
