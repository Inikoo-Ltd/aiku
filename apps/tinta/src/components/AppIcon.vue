<script setup lang="ts">
import { icons, type IconName } from "../icons"

defineProps<{ name: IconName }>()
</script>

<template>
    <svg class="icon" viewBox="2 2 20 20" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" v-html="icons[name]" />
</template>

<style>
.icon {
    display: block;
    flex: none;
    width: 1em;
    height: 1em;
}
</style>
