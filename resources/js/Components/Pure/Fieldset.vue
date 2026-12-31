<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
defineProps<{
    legend?: string
}>()
</script>

<template>
    <fieldset class="app-fieldset">
        <legend class="app-fieldset-legend">
            <slot name="legend">
                <span class="font-semibold">{{ legend }}</span>
            </slot>
        </legend>
        <slot />
    </fieldset>
</template>

<style>
.app-fieldset.app-fieldset {
    margin: 0;
    padding: 0 1.125rem 1.125rem;
    color: theme('textColor.slate.700');
    background: theme('backgroundColor.white');
    border: 1px solid theme('borderColor.slate.200');
    border-radius: 6px;
}

.app-fieldset-legend {
    padding: 0.5rem 0.75rem;
    background: theme('backgroundColor.white');
    border: 1px solid transparent;
    border-radius: 6px;
}
</style>
