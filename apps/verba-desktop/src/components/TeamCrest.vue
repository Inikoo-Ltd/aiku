<script setup lang="ts">
import { computed } from "vue"
import type { Avatar, TeamCrestData } from "../api/types"
import { faBolt, faBox, faCalculator, faCrown, faFutbol, faGlobe, faHeadset, faHeart, faIndustry, faShield, faShoppingCart, faStar, faStore, faTruck, faUsers, type IconDefinition } from "../icons"
import Icon from "./Icon.vue"

const props = withDefaults(defineProps<{
    name?: string | null
    crest?: TeamCrestData | null
    logo?: Avatar | null
    region?: string | null
    size?: number
}>(), { size: 28 })

const CREST_ICONS: Record<string, IconDefinition> = {
    "shield": faShield,
    "headset": faHeadset,
    "truck": faTruck,
    "shopping-cart": faShoppingCart,
    "calculator": faCalculator,
    "crown": faCrown,
    "box": faBox,
    "users": faUsers,
    "star": faStar,
    "globe": faGlobe,
    "heart": faHeart,
    "bolt": faBolt,
    "futbol": faFutbol,
    "industry": faIndustry,
    "store": faStore,
}

const colour = computed(() => props.crest?.colour || "#7c5cff")
const crestIcon = computed(() => (props.crest?.icon ? CREST_ICONS[props.crest.icon] ?? null : null))
const logoUrl = computed(() => props.logo?.original_2x ?? props.logo?.original ?? null)

const initials = computed(() => props.crest?.initials || (props.name ?? "")
    .split(/\s+/)
    .filter((word) => /^[\p{L}\p{N}]/u.test(word))
    .slice(0, 2)
    .map((word) => word[0].toUpperCase())
    .join(""))
</script>

<template>
    <span class="crest" :style="{ width: `${size}px`, height: `${size}px` }" aria-hidden="true">
        <img v-if="logoUrl" :src="logoUrl" alt="" class="logo">
        <template v-else>
            <svg viewBox="0 0 32 36" class="shield">
                <path d="M16 1 L30 5 V17 C30 26 24 32 16 35 C8 32 2 26 2 17 V5 Z" :fill="colour" stroke="#ffffff" stroke-width="1.5" />
                <path d="M16 4 L27 7 V17 C27 24 22 29 16 31.6 V4 Z" fill="#ffffff" opacity="0.14" />
            </svg>
            <Icon v-if="crestIcon" :icon="crestIcon" class="emblem" :style="{ fontSize: `${size * 0.42}px` }" />
            <span v-else class="initials" :style="{ fontSize: `${size * (initials.length > 2 ? 0.27 : 0.34)}px` }">{{ initials }}</span>
        </template>
        <span v-if="region" class="region">{{ region }}</span>
    </span>
</template>

<style scoped>
.crest {
    position: relative;
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
}

.logo {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.shield {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.15));
}

.emblem,
.initials {
    position: relative;
    margin-top: -8%;
    color: #ffffff;
}

.initials {
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.01em;
}

.region {
    position: absolute;
    bottom: -4px;
    right: -6px;
    padding: 0 3px;
    border-radius: 2px;
    background: #ffffff;
    color: #1f2937;
    font-size: 8px;
    font-weight: 700;
    line-height: 11px;
    box-shadow: 0 0 0 1px #d1d5db;
}
</style>
