<script setup lang="ts">
defineProps<{ hasUnread?: boolean }>()
</script>

<template>
    <svg viewBox="0 0 100 100" width="1em" height="1em" aria-hidden="true" class="verba-logo">
        <circle cx="38" cy="41" r="30" fill="#7c5cff" />
        <circle cx="66" cy="60" r="27" :fill="hasUnread ? '#ff5a7a' : '#9a9ab8'" fill-opacity="0.85" />
    </svg>
</template>

<style scoped>
.verba-logo {
    display: inline-block;
    flex: none;
    overflow: visible;
}
</style>
