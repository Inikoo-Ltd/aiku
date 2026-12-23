<script setup lang="ts">
import { computed, useId } from "vue"
import type { IconDefinition } from "../icons"

const props = defineProps<{ icon: IconDefinition }>()
const maskId = `icon-${useId()}`
const markup = computed(() => props.icon.body.replaceAll("{id}", maskId))
</script>

<template>
    <svg
        class="verba-icon"
        viewBox="2 2 20 20"
        fill="none"
        stroke="currentColor"
        stroke-width="1.25"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
        v-html="markup"
    />
</template>

<style>
.verba-icon {
    display: inline-block;
    width: 1.25em;
    height: 1em;
    overflow: visible;
    vertical-align: -0.125em;
    flex: none;
}
</style>
