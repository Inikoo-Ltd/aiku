<script setup lang="ts">
import { faVOps, faVOpsSolid } from "../icons"
import Icon from "./Icon.vue"

defineProps<{ solid?: boolean }>()
</script>

<template>
    <Icon :icon="solid ? faVOpsSolid : faVOps" />
</template>
