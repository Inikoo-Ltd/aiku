<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import type { Gif } from "../api/types"
import { firstProblemOf, searchGifs } from "../api/verba"
import { t } from "../i18n"

const emit = defineEmits<{ pick: [url: string], close: [] }>()

const query = ref("")
const gifs = ref<Gif[]>([])
const problem = ref<string | null>(null)

async function load() {
    problem.value = null
    try {
        gifs.value = (await searchGifs(query.value.trim())).data
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(query, () => {
    clearTimeout(timer)
    timer = setTimeout(load, 300)
})
onMounted(load)
</script>

<template>
    <div class="gif-picker" role="dialog" :aria-label="t('Send a GIF')" @keydown.esc.stop="emit('close')">
        <input v-model="query" :placeholder="t('Search GIFs')" :aria-label="t('Search GIFs')" autofocus>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div class="grid">
            <button v-for="gif in gifs" :key="gif.id" type="button" :aria-label="t('Send GIF :id', { id: gif.id })" @click="emit('pick', gif.url)">
                <img :src="gif.preview" alt="" loading="lazy">
            </button>
        </div>
    </div>
</template>

<style scoped>
.gif-picker {
    width: 340px;
    max-height: 380px;
    display: flex;
    flex-direction: column;
    gap: 6px;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
    padding: 8px;
}

input {
    border: 1px solid var(--chat-line-strong);
    border-radius: 6px;
    padding: 5px 8px;
    font-size: 13px;
}

.grid {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    grid-auto-rows: 104px;
    align-content: start;
    gap: 4px;
}

.grid button {
    border: 0;
    padding: 0;
    background: var(--surface-soft);
    border-radius: 6px;
    overflow: hidden;
}

.grid img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}
</style>
