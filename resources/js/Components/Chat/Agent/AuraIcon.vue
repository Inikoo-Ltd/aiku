<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 06:15:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<template>
    <svg viewBox="0 0 48 48" width="1em" height="1em" class="aura-icon inline-block shrink-0 overflow-visible" fill="none" stroke="currentColor" aria-hidden="true">
        <g class="aura-icon-ribbons">
            <ellipse cx="24" cy="24" rx="22.5" ry="17.5" stroke-width="2.4" opacity="0.6" transform="rotate(38 24 24)" />
            <ellipse cx="24" cy="24" rx="22.5" ry="17.5" stroke-width="2.4" opacity="0.6" transform="rotate(-52 24 24)" />
        </g>
        <circle cx="24" cy="24" r="14" stroke-width="4" />
    </svg>
</template>

<style scoped>
.aura-icon-ribbons {
    transform-box: view-box;
    transform-origin: 24px 24px;
}

.group:hover .aura-icon-ribbons {
    animation: aura-icon-turn 8s linear infinite;
}

@keyframes aura-icon-turn {
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .aura-icon .aura-icon-ribbons {
        animation: none !important;
    }
}
</style>
