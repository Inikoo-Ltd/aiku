<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faShield, faHeadset, faTruck, faShoppingCart, faCalculator, faCrown, faBox, faUsers, faStar, faGlobe, faHeart, faBolt, faFutbol, faIndustry, faStore } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@common/Components/Image.vue"

library.add(faShield, faHeadset, faTruck, faShoppingCart, faCalculator, faCrown, faBox, faUsers, faStar, faGlobe, faHeart, faBolt, faFutbol, faIndustry, faStore)

export type StaffTeamCrestData = { colour?: string; icon?: string | null; initials?: string | null }

const props = withDefaults(defineProps<{
    name?: string | null
    crest?: StaffTeamCrestData | null
    logo?: object | null
    region?: string | null
    size?: number
}>(), { size: 28 })

const colour = computed(() => props.crest?.colour || "#7c5cff")

const initials = computed(() => props.crest?.initials || (props.name ?? "")
    .split(/\s+/)
    .filter((word) => /^[\p{L}\p{N}]/u.test(word))
    .slice(0, 2)
    .map((word) => word[0].toUpperCase())
    .join(""))
</script>

<template>
    <span class="relative inline-flex shrink-0 items-center justify-center" :style="{ width: size + 'px', height: size + 'px' }" aria-hidden="true">
        <Image v-if="logo" :src="logo" class="h-full w-full object-contain" />
        <template v-else>
            <svg viewBox="0 0 32 36" class="absolute inset-0 h-full w-full drop-shadow-sm">
                <path d="M16 1 L30 5 V17 C30 26 24 32 16 35 C8 32 2 26 2 17 V5 Z" :fill="colour" stroke="#ffffff" stroke-width="1.5" />
                <path d="M16 4 L27 7 V17 C27 24 22 29 16 31.6 V4 Z" fill="#ffffff" opacity="0.14" />
            </svg>
            <FontAwesomeIcon v-if="crest?.icon" :icon="'fal fa-' + crest.icon" class="relative -mt-[8%] text-white" :style="{ fontSize: size * 0.42 + 'px' }" />
            <span v-else class="relative -mt-[8%] font-bold leading-none tracking-tight text-white" :style="{ fontSize: size * (initials.length > 2 ? 0.27 : 0.34) + 'px' }">{{ initials }}</span>
        </template>
        <span v-if="region" class="absolute -bottom-1 -right-1.5 rounded-sm bg-white px-[3px] text-[8px] font-bold leading-[11px] text-gray-800 ring-1 ring-gray-300">{{ region }}</span>
    </span>
</template>
