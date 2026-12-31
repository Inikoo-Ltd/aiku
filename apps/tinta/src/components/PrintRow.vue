<script setup lang="ts">
import { computed } from "vue"
import { dayOf, timeOf } from "../i18n"
import { isFailure, isToday } from "../station/station"
import type { Print } from "../station/types"
import { kindLook, lookOf } from "../station/wording"
import AppIcon from "./AppIcon.vue"

const props = defineProps<{ print: Print, isSelected: boolean, isNext: boolean }>()

const kind = computed(() => kindLook[props.print.kind])
const look = computed(() => lookOf(props.print, props.isNext))
</script>

<template>
    <button type="button" class="row" :class="{ selected: isSelected }" :aria-pressed="isSelected">
        <span class="tile"><AppIcon :name="kind.icon" /></span>
        <span class="cell"><strong>{{ kind.name() }}</strong><span class="muted">{{ print.reference }}</span></span>
        <span class="cell printer"><span>{{ print.printer }}</span><span class="muted">{{ print.askedBy }}</span></span>
        <span v-if="print.state === 'printing'" class="now tone-accent">
            <span class="result"><AppIcon :name="look.icon" />{{ look.name }}</span>
            <span class="progress"><span /></span>
        </span>
        <span v-else-if="isFailure(print)"><span class="result failure tone-bad"><AppIcon :name="look.icon" />{{ look.name }}</span></span>
        <span v-else class="result"><AppIcon :name="look.icon" :class="`tone-${look.tone}`" />{{ look.name }}</span>
        <span class="cell time muted"><span v-if="!isToday(print.askedAt)">{{ dayOf(print.askedAt) }}</span><span>{{ timeOf(print.askedAt) }}</span></span>
    </button>
</template>

<style scoped>
.row {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) 142px 166px 46px;
    gap: 12px;
    align-items: center;
    width: 100%;
    min-height: 58px;
    padding: 8px 12px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    text-align: left;
}

.row:hover {
    background: var(--hover);
}

.row.selected {
    background: var(--selected);
}

.row:focus-visible {
    outline-offset: -2px;
}

.cell {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.cell > * {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.result {
    display: flex;
    align-items: center;
    gap: 8px;
}

.result .icon {
    font-size: 19px;
}

.result:not(.failure) {
    color: var(--text-soft);
}

.now .result {
    color: inherit;
    font-weight: 700;
}

.failure {
    display: inline-flex;
    gap: 7px;
    padding: 4px 11px 4px 8px;
    border-radius: 99px;
    background: var(--bad-bg);
    font-weight: 700;
}

.failure .icon {
    font-size: 18px;
}

.time {
    text-align: right;
}

.progress {
    display: block;
    height: 3px;
    margin-top: 5px;
    border-radius: 9px;
    background: var(--line-strong);
    overflow: hidden;
}

.progress span {
    display: block;
    width: 40%;
    height: 3px;
    border-radius: 9px;
    background: var(--accent);
    animation: slide 1.4s ease-in-out infinite;
}

@keyframes slide {
    from {
        transform: translateX(-100%);
    }

    to {
        transform: translateX(250%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .progress span {
        width: 60%;
        animation: none;
    }
}

@media (max-width: 1160px) {
    .row {
        grid-template-columns: 38px minmax(0, 1fr) 166px 46px;
    }

    .printer {
        display: none;
    }
}
</style>
