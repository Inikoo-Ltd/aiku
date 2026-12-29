<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 27 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import ColorPicker from "@/Components/Utils/ColorPicker.vue"
import type { ColorValue } from "@/Components/Utils/colorValue"
import { useColorTheme } from "@/Composables/useStockList"
import { ctrans } from "@/Composables/useTrans"

const props = defineProps<{
    colour?: string
}>()

defineEmits<{
    (e: "choose", colour: string | null): void
    (e: "pick", picked: ColorValue): void
}>()

const presets = [...new Set(useColorTheme.map(([menuColour]) => menuColour.toLowerCase()))]
const isCustom = computed(() => !!props.colour && !presets.includes(props.colour))
const chosen = "ring-2 ring-offset-2 ring-[color:var(--app-accent)]"
const notChosen = "ring-1 ring-gray-300 hover:ring-gray-500"
</script>

<template>
    <div class="flex flex-wrap items-center gap-2.5">
        <button type="button" class="h-8 rounded px-3 text-xs transition focus:outline-none focus-visible:ring-2" :class="colour ? notChosen : chosen"
            :aria-pressed="!colour" @click="$emit('choose', null)">
            {{ ctrans("Same as theme colour") }}
        </button>
        <button v-for="preset in presets" :key="preset" type="button" class="h-8 w-8 rounded transition focus:outline-none focus-visible:ring-2" :class="colour === preset ? chosen : notChosen"
            :style="{ backgroundColor: preset }" :aria-label="ctrans('Use :colour', { colour: preset })" :aria-pressed="colour === preset" @click="$emit('choose', preset)" />
        <ColorPicker :color="colour ?? '#e5e7eb'" @changeColor="(picked) => $emit('pick', picked)">
            <template #button>
                <button type="button" class="flex h-8 items-center gap-2 rounded px-3 text-xs transition focus:outline-none focus-visible:ring-2" :class="isCustom ? chosen : notChosen">
                    <span v-if="isCustom" class="h-4 w-4 rounded-sm" :style="{ backgroundColor: colour }" />
                    {{ ctrans("Custom colour") }}
                </button>
            </template>
        </ColorPicker>
    </div>
</template>
