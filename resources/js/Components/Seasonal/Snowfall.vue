<script setup lang="ts">
const props = withDefaults(defineProps<{
    count?: number
    color?: string
    maxSize?: number
    outline?: string
    pile?: boolean
}>(), {
    count: 40,
    color: "#ffffff",
    maxSize: 18,
    outline: "none",
})

const flakes = Array.from({ length: props.count }, () => ({
    left: `${Math.random() * 100}%`,
    size: `${6 + Math.random() * (props.maxSize - 6)}px`,
    duration: `${9 + Math.random() * 12}s`,
    delay: `${-Math.random() * 20}s`,
    drift: `${(Math.random() - 0.5) * 60}px`,
    opacity: 0.6 + Math.random() * 0.4,
}))
</script>

<template>
    <div class="pointer-events-none absolute inset-0 overflow-hidden motion-reduce:hidden" aria-hidden="true">
        <span
            v-for="(flake, index) in flakes"
            :key="index"
            class="snowflake absolute -top-6 select-none leading-none"
            :style="{
                left: flake.left,
                fontSize: flake.size,
                color,
                textShadow: outline,
                opacity: flake.opacity,
                animationDuration: flake.duration,
                animationDelay: flake.delay,
                '--snow-drift': flake.drift,
            }">❄&#xFE0E;</span>
        <svg v-if="pile" class="snow-pile absolute bottom-0 left-0 h-24 w-full" viewBox="0 0 100 24" preserveAspectRatio="none">
            <path d="M0 10 C8 4 16 9 24 6 C34 2 42 8 52 5 C62 2 70 9 80 5 C88 2 94 6 100 4 L100 24 L0 24 Z" fill="#eef3f9" />
            <path d="M0 15 C10 10 18 14 28 11 C38 8 46 13 56 10 C66 7 76 13 86 10 C92 8 96 11 100 9 L100 24 L0 24 Z" fill="#ffffff" />
        </svg>
    </div>
</template>

<style scoped>
.snowflake {
    animation-name: snowfall;
    animation-timing-function: linear;
    animation-iteration-count: infinite;
    will-change: transform;
}

.snow-pile {
    transform-origin: bottom;
    filter: drop-shadow(0 -1px 2px rgba(60, 80, 110, 0.35));
    animation: snow-pile-grow 180s ease-out forwards;
}

@keyframes snow-pile-grow {
    from {
        transform: scaleY(0.05);
    }
    to {
        transform: scaleY(1);
    }
}

@keyframes snowfall {
    from {
        transform: translate3d(0, 0, 0) rotate(0deg);
    }
    to {
        transform: translate3d(var(--snow-drift), 110vh, 0) rotate(360deg);
    }
}
</style>
