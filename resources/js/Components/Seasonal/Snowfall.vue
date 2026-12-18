<script setup lang="ts">
const props = withDefaults(defineProps<{
    count?: number
    color?: string
    maxSize?: number
    outline?: string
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
    </div>
</template>

<style scoped>
.snowflake {
    animation-name: snowfall;
    animation-timing-function: linear;
    animation-iteration-count: infinite;
    will-change: transform;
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
