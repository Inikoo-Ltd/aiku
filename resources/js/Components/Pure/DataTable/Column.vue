<script setup lang="ts">
import type { StyleValue } from "vue"
import type { ColumnAlign } from "@/Composables/dataTable"

defineProps<{
    field?: string
    header?: string
    align?: ColumnAlign
    sortable?: boolean
    sortField?: string
    selectionMode?: "multiple"
    frozen?: boolean
    alignFrozen?: "left" | "right"
    headerClass?: unknown
    bodyClass?: unknown
    headerStyle?: StyleValue
}>()

defineSlots<{
    header?: () => unknown
    body?: (scope: { data: any, index: number }) => unknown
    footer?: () => unknown
}>()
</script>

<template>
    <slot name="header" />
</template>
