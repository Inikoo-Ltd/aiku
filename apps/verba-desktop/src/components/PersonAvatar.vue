<script setup lang="ts">
import { ref, watch } from "vue"
import { needsSignedFetch, viewableUrl } from "../api/media"
import { avatarColourFor, initialsOf } from "../state/messageText"

const props = defineProps<{ name: string, url?: string | null, colourId?: number, size?: number, radius?: number }>()

const source = ref<string | null>(null)
const failed = ref(false)

watch(
    () => props.url,
    async (url) => {
        failed.value = false
        source.value = null
        if (!url) {
            return
        }
        try {
            source.value = needsSignedFetch(url) ? await viewableUrl(url) : url
        } catch {
            failed.value = true
        }
    },
    { immediate: true },
)
</script>

<template>
    <img
        v-if="source && !failed"
        :src="source"
        alt=""
        class="avatar"
        :style="{ width: `${size ?? 36}px`, height: `${size ?? 36}px`, borderRadius: `${radius ?? 8}px` }"
        @error="failed = true"
    >
    <span
        v-else
        class="avatar initials"
        :style="{ width: `${size ?? 36}px`, height: `${size ?? 36}px`, borderRadius: `${radius ?? 8}px`, background: avatarColourFor(colourId ?? 0), fontSize: `${Math.max(9, Math.round((size ?? 36) * 0.36))}px` }"
    >{{ initialsOf(name) }}</span>
</template>

<style scoped>
.avatar {
    flex: none;
    object-fit: cover;
    display: block;
}

.initials {
    display: grid;
    place-items: center;
    color: #ffffff;
    font-weight: 900;
    line-height: 1;
}
</style>
