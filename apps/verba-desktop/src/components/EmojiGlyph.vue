<script setup lang="ts">
import { computed } from "vue"
import { pictureOf } from "../state/customEmoji"

const props = defineProps<{ emoji: string }>()

const picture = computed(() => pictureOf(props.emoji))
</script>

<template>
    <img v-if="picture" class="custom-emoji" :src="picture" :alt="emoji" :title="emoji" draggable="false">
    <span v-else>{{ emoji }}</span>
</template>
