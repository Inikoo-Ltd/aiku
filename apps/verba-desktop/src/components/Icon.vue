<script setup lang="ts">
import type { IconDefinition } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

defineProps<{ icon: IconDefinition }>()
</script>

<template>
    <FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
</template>
