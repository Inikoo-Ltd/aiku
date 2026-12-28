<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import { isDark } from "@/Composables/isDark"
import { inject, onMounted, onUnmounted, ref } from 'vue'
import { ctrans } from '@/Composables/useTrans'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faFilter, faTimesCircle } from '@fal'
import { faSearchMinus } from '@far'
import { library } from '@fortawesome/fontawesome-svg-core'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
library.add(faFilter, faTimesCircle, faSearchMinus)

const emits = defineEmits<{
    (e: 'resetSearch', value: boolean): void
}>()

const layout = inject('layout', layoutStructure)

const props = withDefaults(defineProps<{
    label?: string;
    value?: string;
    onChange: (value: string) => void;
    onEnter?: (value: string) => void;
    onStartTyping?: () => void;
    isVisiting?: boolean;
}>(), {
    label: "Search on table...",
    value: "",
});

// Value on the input field
const querySearch = ref(props.value)


onMounted(() => {
    if (typeof window !== 'undefined') {
        document.addEventListener('keydown', (e) => {
            if (e.key == '/' && e.altKey) {
                document.getElementById("tableinput")?.focus();
            }
        });
        document.addEventListener('keydown', (e) => e.key == 'Escape' ? document.getElementById("tableinput")?.blur() : false);
    }
})

onUnmounted(() => {
    document.removeEventListener('keydown', () => false)
})

const isUserMac = navigator.platform.includes('Mac')  // To check the user's Operating System

</script>

<template>
    <div class="rounded-md group relative h-7 flex" v-tooltip="label">
        <input
            id="tableinput"
            :placeholder="ctrans('Start typing...')"
            :value="querySearch"
            type="text"
            name="global"
            @input="(e) => (onStartTyping?.(), querySearch = e?.target?.value, onChange(e?.target?.value))"
            @keydown.enter="() => onEnter?.(querySearch ?? '')"
            class="border border-gray-300 rounded appearance-none inline pl-8 lg:pl-[90px] w-0 text-sm leading-none transition-[width] placeholder:text-gray-400 placeholder:italic ring-0 ring-transparent focus:ring-0 focus:ring-transparent focus:border-[var(--app-accent)] cursor-text"
            :class="[querySearch ? 'w-full pr-8' : 'pr-1 group-focus-within:w-full']"
            :style="{
                backgroundColor: querySearch ? layout?.app?.theme[4] + '33' : 'var(--tone-canvas, #fff)',
                color: querySearch ? `color-mix(in srgb, ${themeInk(layout?.app?.theme[4])} 50%, ${isDark ? 'white' : 'black'})` : isDark ? 'var(--tone-ink)' : '#000'
            }"
        >

        <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center gap-x-1.5 pointer-events-none">
            <span class="flex h-4 w-4 items-center justify-center">
                <LoadingIcon v-if="isVisiting" class="h-3.5 w-3.5 text-[var(--app-accent)]" />
                <FontAwesomeIcon v-else icon="far fa-search-minus" class="h-3.5 w-3.5" fixed-width aria-hidden="true"
                    :class="[querySearch ? 'text-gray-500' : 'text-gray-400']"
                />
            </span>
            <span class="hidden lg:flex items-center gap-x-1">
                <kbd class="flex h-4 min-w-6 items-center justify-center rounded ring-1 ring-gray-300 bg-gray-50 px-1.5 font-sans text-[11px] leading-none text-gray-500">{{ isUserMac ? '⌥' : 'Alt' }}</kbd>
                <kbd class="flex h-4 min-w-5 items-center justify-center rounded ring-1 ring-gray-300 bg-gray-50 px-1.5 font-sans text-[11px] leading-none text-gray-500">/</kbd>
            </span>
        </div>

        <button
            v-if="querySearch"
            type="button"
            :aria-label="ctrans('Clear search')"
            class="absolute inset-y-0 right-1 my-auto flex h-5 w-5 items-center justify-center rounded-full text-gray-400 hover:text-gray-600 hover:bg-black/5 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-[var(--app-accent)]"
            @click="() => (querySearch = '', emits('resetSearch', true))"
        >
            <FontAwesomeIcon icon="fal fa-times-circle" class="h-3.5 w-3.5" fixed-width aria-hidden="true" />
        </button>
    </div>
</template>
