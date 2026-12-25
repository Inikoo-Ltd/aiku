<!--
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"

// The holy triangle from the whiteboard: TU on top, SKO and P below, an eye in the
// middle that watches the cursor. Edge labels appear on hover, quantities always.
const props = defineProps<{
    tradeUnits: {
        code?: string
        type?: string
        quantity?: number | string
        packed_in?: number | string
        packed_in_by_org?: { org_code: string; packed_in: number }[]
    }[]
    productsCount?: number
    // angry: rebels in the family; crying: anomalies, the eye weeps blood
    mood?: 'angry' | 'crying' | null
}>()

const first = computed(() => props.tradeUnits?.[0] ?? {})

const sellQty = computed(() => Number(first.value.quantity) || null)          // TU—P: how we sell
const packedQty = computed(() => {                                            // TU—SKO: how is packed
    /* packed_in can lag behind the per-org reality; trust packed_in_by_org when it agrees */
    const orgs = first.value.packed_in_by_org ?? []
    const distinct = [...new Set(orgs.map(org => Number(org.packed_in)))]
    if (distinct.length === 1 && distinct[0]) {
        return distinct[0]
    }
    return Number(first.value.packed_in) || null
})
const pickLabel = computed(() => {                                           // SKO—P: how we pick
    if (!sellQty.value || !packedQty.value) return null
    const packs = sellQty.value / packedQty.value
    return Number.isInteger(packs) ? `${packs}` : packs.toFixed(2)
})
const isPartialPick = computed(() => !!pickLabel.value && !Number.isInteger(sellQty.value! / packedQty.value!))

// No anomalies, no rebels, whole picks, every quantity known: the triangle is at peace.
// Full enlightenment is picking exactly one outer; any other whole pick is the lower path.
const nirvana = computed(() => {
    if (props.mood || isPartialPick.value || !sellQty.value || !packedQty.value || !pickLabel.value) {
        return null
    }
    return sellQty.value / packedQty.value === 1 ? '🧘' : '🙏'
})

// Per-warehouse packing, the SKO corner's fine print; amber when warehouses disagree
const orgPacking = computed(() => {
    const orgs = first.value.packed_in_by_org ?? []
    if (!orgs.length) return null
    const distinct = [...new Set(orgs.map(org => Number(org.packed_in)))]
    return {
        label: orgs.map(org => `${org.org_code.toUpperCase()} ${Number(org.packed_in)}s`).join(' \u00b7 '),
        diverges: distinct.length > 1,
    }
})

// Triangle geometry (viewBox 0 0 300 270)
const TU = { x: 150, y: 40 }
const SKO = { x: 40, y: 230 }
const P = { x: 260, y: 230 }
const CENTER = { x: 150, y: 172 }

// Eye follows the mouse anywhere on the page
const svgEl = ref<SVGSVGElement>()
const uid = Math.random().toString(36).slice(2, 8)
const eyeClipId = 'eye-clip-' + uid
const irisGradientId = 'eye-iris-' + uid
const scleraGradientId = 'eye-sclera-' + uid
const flameGradientId = 'eye-flame-' + uid
const tearGradientId = 'eye-tear-' + uid
const pupil = ref({ x: 0, y: 0 })
const isBlinking = ref(false)
const showRays = ref(false)
const hoveredEdge = ref<string | null>(null)

// The eye has moods: it follows the cursor, loses interest after a quiet
// spell (gaze drifts back to centre), and falls asleep if nothing happens.
const attention = ref<'following' | 'bored' | 'asleep'>('following')

let blinkTimer: ReturnType<typeof setTimeout> | null = null
let boredTimer: ReturnType<typeof setTimeout> | null = null
let sleepTimer: ReturnType<typeof setTimeout> | null = null

const resetAttention = () => {
    attention.value = 'following'
    if (boredTimer) clearTimeout(boredTimer)
    if (sleepTimer) clearTimeout(sleepTimer)
    boredTimer = setTimeout(() => {
        attention.value = 'bored'
        pupil.value = { x: 0, y: 0 }
    }, 6000)
    sleepTimer = setTimeout(() => {
        attention.value = 'asleep'
    }, 20000)
}

const onMouseMove = (event: MouseEvent) => {
    resetAttention()

    const svg = svgEl.value
    if (!svg) return
    const rect = svg.getBoundingClientRect()
    const centerX = rect.left + (CENTER.x / 300) * rect.width
    const centerY = rect.top + (CENTER.y / 270) * rect.height
    const dx = event.clientX - centerX
    const dy = event.clientY - centerY
    const distance = Math.hypot(dx, dy) || 1
    const reach = Math.min(distance / 30, 7)
    pupil.value = { x: (dx / distance) * reach, y: (dy / distance) * reach }
}

const scheduleBlink = () => {
    blinkTimer = setTimeout(() => {
        isBlinking.value = true
        setTimeout(() => {
            isBlinking.value = false
            scheduleBlink()
        }, 160)

        // Every now and then the eye has a moment
        if (Math.random() < 0.25) {
            showRays.value = true
            setTimeout(() => (showRays.value = false), 1200)
        }
    }, 2500 + Math.random() * 4500)
}

onMounted(() => {
    window.addEventListener("mousemove", onMouseMove, { passive: true })
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        scheduleBlink()
    }
    resetAttention()
})
onBeforeUnmount(() => {
    window.removeEventListener("mousemove", onMouseMove)
    if (blinkTimer) clearTimeout(blinkTimer)
    if (boredTimer) clearTimeout(boredTimer)
    if (sleepTimer) clearTimeout(sleepTimer)
})

// Each edge wears the colour it has elsewhere in the page: pink for the units the
// customer buys (TU—P, the Units field), teal for the picks line (SKO—P).
const SELL_PINK = '#db2777'
const PICK_TEAL = '#0d9488'
const PACKED_SKY = '#0284c7'

const edges = computed(() => [
    {
        key: 'packed',
        from: TU, to: SKO,
        label: ctrans('how is packed'),
        value: packedQty.value ? `${packedQty.value}` : '?',
        partial: false,
        accent: PACKED_SKY,
        unit: null,
    },
    {
        key: 'sell',
        from: TU, to: P,
        label: ctrans('how we sell'),
        value: sellQty.value ? `${sellQty.value}` : '?',
        partial: false,
        accent: SELL_PINK,
        unit: first.value.type ?? null,
    },
    {
        key: 'pick',
        from: SKO, to: P,
        label: ctrans('how we pick'),
        value: pickLabel.value ?? '?',
        partial: isPartialPick.value,
        accent: PICK_TEAL,
        unit: ctrans('SKO/Outer'),
    },
])

const EYE_SHAPES = {
    calm: {
        upper: 'M -19 0 C -11 -11 9 -12 19 0',
        lower: 'C 10 9.5 -10 9.5 -19 0',
        corner: '19 0',
        crease: 'M -11 -9.5 C -5 -12.5 6 -13 12 -9.5',
        iris: ['#e2e8f0', '#94a3b8', '#64748b', '#334155'],
        scleraFloor: '#f1f5f9',
        upperStroke: '#64748b',
        upperWidth: 1.5,
        lowerStroke: '#cbd5e1',
        lowerWidth: 1,
        pupilRadius: 3.1,
    },
    crying: {
        upper: 'M -19 1.5 C -12 -5 -5 -10 0 -10 C 5 -10 12 -5 19 1.5',
        lower: 'C 10 10.5 -10 10.5 -19 1.5',
        corner: '19 1.5',
        crease: 'M -12 -7 C -8 -11 -4 -13.2 0 -13.2 C 4 -13.2 8 -11 12 -7',
        iris: ['#e2e8f0', '#94a3b8', '#64748b', '#334155'],
        scleraFloor: '#fecaca',
        upperStroke: '#b91c1c',
        upperWidth: 1.5,
        lowerStroke: '#ef4444',
        lowerWidth: 1.4,
        pupilRadius: 3.6,
    },
    angry: {
        upper: 'M -19 0 C -12 -4 12 -4 19 0',
        lower: 'C 10 8 -10 8 -19 0',
        corner: '19 0',
        crease: null,
        iris: ['#fde68a', '#f59e0b', '#d97706', '#92400e'],
        scleraFloor: '#fef3c7',
        upperStroke: '#b45309',
        upperWidth: 2.4,
        lowerStroke: '#f59e0b',
        lowerWidth: 1,
        pupilRadius: 2.1,
    },
}

const eye = computed(() => {
    const shape = EYE_SHAPES[props.mood ?? 'calm']
    return {
        ...shape,
        outline: `${shape.upper} ${shape.lower} Z`,
        lowerLine: `M ${shape.corner} ${shape.lower}`,
    }
})

const midpoint = (edge: { from: { x: number; y: number }; to: { x: number; y: number } }) => ({
    x: (edge.from.x + edge.to.x) / 2,
    y: (edge.from.y + edge.to.y) / 2,
})
</script>

<template>
    <div class="select-none">
        <svg ref="svgEl" viewBox="0 0 300 285" class="w-full max-w-xs mx-auto" aria-hidden="true">
            <!-- Edges -->
            <g v-for="edge in edges" :key="edge.key"
                @mouseenter="hoveredEdge = edge.key" @mouseleave="hoveredEdge = null"
                class="cursor-help">
                <line :x1="edge.from.x" :y1="edge.from.y" :x2="edge.to.x" :y2="edge.to.y"
                    stroke="transparent" stroke-width="22" />
                <line :x1="edge.from.x" :y1="edge.from.y" :x2="edge.to.x" :y2="edge.to.y"
                    :stroke="edge.partial ? '#d97706' : (hoveredEdge === edge.key ? '#0d9488' : (edge.accent ?? '#e2e8f0'))"
                    :stroke-width="hoveredEdge === edge.key ? 3 : 2"
                    class="transition-all duration-150" />

                <!-- Quantity, always visible; the units edge names its unit underneath -->
                <g :transform="`translate(${midpoint(edge).x}, ${midpoint(edge).y})`">
                    <circle r="13" fill="white" class="night:fill-[var(--tone-canvas)]" :stroke="edge.partial ? '#d97706' : (edge.accent ?? '#e2e8f0')" stroke-width="1" />
                    <text text-anchor="middle" dominant-baseline="central" class="text-[11px] font-bold"
                        :fill="edge.partial ? '#d97706' : (edge.accent ?? '#64748b')">{{ edge.value }}</text>
                    <!-- Beside the bubble, except on the horizontal edge where the line would strike it through -->
                    <text v-if="edge.unit"
                        :x="edge.key === 'pick' ? 0 : 18" :y="edge.key === 'pick' ? 26 : 0"
                        :text-anchor="edge.key === 'pick' ? 'middle' : 'start'"
                        :dominant-baseline="edge.key === 'pick' ? 'auto' : 'central'"
                        class="text-[10px]" :fill="edge.accent ?? '#64748b'">{{ edge.unit }}</text>
                </g>

                <!-- Handwritten label, on hover -->
                <text v-if="hoveredEdge === edge.key"
                    :x="midpoint(edge).x" :y="midpoint(edge).y - 22"
                    text-anchor="middle" fill="#0d9488"
                    class="text-[13px] italic" style="font-family: 'Comic Sans MS', 'Segoe Script', cursive">
                    {{ edge.label }}
                </text>
            </g>

            <!-- Corners -->
            <g v-for="corner in [
                { at: TU, label: 'TU', title: ctrans('Trade unit'), dy: -26, color: '#94a3b8', textColor: '#64748b' },
                { at: SKO, label: 'SKO', title: ctrans('Org stock'), dy: 36, color: '#0d9488', textColor: '#0d9488' },
                { at: P, label: 'P', title: ctrans('Product'), dy: 36, color: '#94a3b8', textColor: '#64748b' },
            ]" :key="corner.label">
                <circle :cx="corner.at.x" :cy="corner.at.y" r="14" fill="#f8fafc" class="night:fill-[var(--tone-subtle)]" :stroke="corner.color" stroke-width="1.5" />
                <circle :cx="corner.at.x" :cy="corner.at.y" r="3" :fill="corner.color" />
                <text :x="corner.at.x" :y="corner.at.y + corner.dy" text-anchor="middle"
                    :fill="corner.textColor" class="text-[13px] font-medium">
                    {{ corner.label }}
                    <title>{{ corner.title }}</title>
                </text>
            </g>

            <g :transform="`translate(${CENTER.x}, ${CENTER.y}) scale(1.3)`">
                <defs>
                    <radialGradient :id="irisGradientId">
                        <stop offset="0" :stop-color="eye.iris[0]" />
                        <stop offset="0.5" :stop-color="eye.iris[1]" />
                        <stop offset="0.85" :stop-color="eye.iris[2]" />
                        <stop offset="1" :stop-color="eye.iris[3]" />
                    </radialGradient>
                    <linearGradient :id="scleraGradientId" gradientUnits="userSpaceOnUse" x1="0" y1="-10" x2="0" y2="9">
                        <stop offset="0" stop-color="#e2e8f0" />
                        <stop offset="0.4" stop-color="#ffffff" />
                        <stop offset="1" :stop-color="eye.scleraFloor" />
                    </linearGradient>
                    <linearGradient :id="flameGradientId" gradientUnits="userSpaceOnUse" x1="0" y1="-45" x2="0" y2="-21">
                        <stop offset="0" stop-color="#f59e0b" />
                        <stop offset="0.55" stop-color="#ef4444" />
                        <stop offset="1" stop-color="#dc2626" />
                    </linearGradient>
                    <linearGradient :id="tearGradientId" gradientUnits="userSpaceOnUse" x1="0" y1="8" x2="0" y2="16">
                        <stop offset="0" stop-color="#f87171" />
                        <stop offset="1" stop-color="#b91c1c" />
                    </linearGradient>
                    <clipPath :id="eyeClipId">
                        <path :d="eye.outline" />
                    </clipPath>
                </defs>

                <g v-if="nirvana === '🙏'" class="eye-breathe">
                    <g fill="none" stroke="#94a3b8" stroke-width="0.8" stroke-linecap="round">
                        <path d="M 0 -45 L 0 -43.2" />
                        <path d="M -5.6 -43.4 L -4.5 -41.9" />
                        <path d="M 5.6 -43.4 L 4.5 -41.9" />
                    </g>
                    <g v-for="side in [1, -1]" :key="side" :transform="`scale(${side}, 1)`">
                        <path d="M -4.6 -29.5 L -9.6 -22.4 L -5.6 -21.2 L -1.6 -26.6 Z" fill="#64748b" />
                        <path d="M -0.35 -42.6 C -2.6 -42 -3.9 -39 -4.4 -35.5 L -5.3 -30.2 C -5.5 -28.6 -4.6 -27.2 -3 -26.6 L -0.35 -25.8 Z" fill="#94a3b8" />
                        <g fill="none" stroke="white" stroke-width="0.55" stroke-linecap="round" opacity="0.85">
                            <path d="M -1.5 -41.4 L -1.9 -36.8" />
                            <path d="M -2.8 -39.6 L -3.3 -35.4" />
                        </g>
                        <path d="M -0.35 -34.2 C -2.3 -33.6 -2.9 -30.6 -1.8 -29.2 L -0.35 -28.9 Z" fill="#64748b" />
                    </g>
                </g>

                <g v-if="nirvana === '🧘'" class="eye-breathe">
                    <circle cy="-40.5" r="4.7" fill="none" stroke="#94a3b8" stroke-width="0.6" opacity="0.6" />
                    <circle cy="-40.5" r="3.1" fill="#94a3b8" />
                    <path d="M -2.2 -36.5 L 2.2 -36.5 C 4 -36 4.6 -33 4.4 -28.5 L -4.4 -28.5 C -4.6 -33 -4 -36 -2.2 -36.5 Z" fill="#94a3b8" />
                    <g fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round">
                        <path d="M -3.4 -35 C -7.6 -32.5 -8.4 -29.5 -9.2 -26.4" />
                        <path d="M 3.4 -35 C 7.6 -32.5 8.4 -29.5 9.2 -26.4" />
                    </g>
                    <path d="M -11 -24.8 C -7 -28.8 7 -28.8 11 -24.8 C 8 -21.3 -8 -21.3 -11 -24.8 Z" fill="#94a3b8" />
                    <path d="M -5.5 -24.6 C -2 -23.2 2 -23.2 5.5 -24.6" fill="none" stroke="white" stroke-width="0.6" stroke-linecap="round" opacity="0.7" />
                </g>

                <g v-if="mood === 'crying'" class="eye-flame">
                    <path d="M 0 -45 C 1.5 -39 8.5 -36 8.5 -29 C 8.5 -24.2 4.7 -21 0 -21 C -4.7 -21 -8.5 -24.2 -8.5 -29 C -8.5 -32.5 -6.5 -34.5 -5.5 -37 C -4 -35.5 -3.2 -34.5 -2.8 -33 C -2.5 -37.5 -1.5 -41.5 0 -45 Z"
                        :fill="`url(#${flameGradientId})`" />
                    <path d="M 0.5 -33 C 1.5 -30.5 4.2 -29.5 4.2 -26.5 C 4.2 -24 2.4 -22.5 0 -22.5 C -2.4 -22.5 -4.2 -24 -4.2 -26.5 C -4.2 -28.5 -3 -29.5 -2.2 -31 C -1.2 -30 -0.5 -30.5 0.5 -33 Z"
                        fill="#fde68a" />
                </g>

                <g v-if="mood === 'angry'" fill="#d97706">
                    <path v-for="side in [1, -1]" :key="side" :transform="`scale(${side}, 1)`"
                        d="M -18.5 -15.5 Q -10 -13.5 -2.5 -8.6 L -3.2 -5.6 Q -11 -10.5 -18.5 -15.5 Z" />
                </g>

                <g v-if="mood === 'crying'" fill="none" stroke="#dc2626" stroke-width="1.8" stroke-linecap="round">
                    <path d="M -18 -10.5 Q -11 -14.5 -4.5 -16.5" />
                    <path d="M 18 -10.5 Q 11 -14.5 4.5 -16.5" />
                </g>

                <g stroke="#f59e0b" stroke-width="1.5" :opacity="showRays || hoveredEdge ? 0.7 : 0" class="transition-opacity duration-500">
                    <line v-for="ray in 8" :key="ray"
                        :x1="Math.cos((ray * Math.PI) / 4) * 22" :y1="Math.sin((ray * Math.PI) / 4) * 22"
                        :x2="Math.cos((ray * Math.PI) / 4) * 28" :y2="Math.sin((ray * Math.PI) / 4) * 28" />
                </g>

                <g :transform="isBlinking || attention === 'asleep' ? 'scale(1, 0.08)' : 'scale(1, 1)'"
                    :class="attention === 'asleep' ? 'transition-transform duration-700' : 'transition-transform duration-100'">
                    <path :d="eye.outline" :fill="`url(#${scleraGradientId})`" />
                    <g :clip-path="`url(#${eyeClipId})`">
                        <g :transform="`translate(${pupil.x * 0.6}, ${pupil.y * 0.35})`"
                            :class="attention === 'following' ? '' : 'transition-transform duration-1000'">
                            <circle r="7.2" :fill="`url(#${irisGradientId})`" />
                            <g stroke="white" stroke-width="0.35" stroke-linecap="round" opacity="0.45">
                                <line v-for="fibre in 12" :key="fibre"
                                    :x1="Math.cos((fibre * Math.PI) / 6 + 0.2) * 3.9" :y1="Math.sin((fibre * Math.PI) / 6 + 0.2) * 3.9"
                                    :x2="Math.cos((fibre * Math.PI) / 6 + 0.2) * 6.1" :y2="Math.sin((fibre * Math.PI) / 6 + 0.2) * 6.1" />
                            </g>
                            <circle r="6.8" fill="none" :stroke="eye.iris[3]" stroke-width="0.8" />
                            <circle :r="eye.pupilRadius" fill="#0f172a" />
                        </g>
                        <g :transform="`translate(${pupil.x * 0.35}, ${pupil.y * 0.2})`"
                            :class="attention === 'following' ? '' : 'transition-transform duration-1000'" fill="white">
                            <circle cx="-2.4" cy="-2.6" r="1.5" opacity="0.95" />
                            <circle cx="2.7" cy="2.3" r="0.7" opacity="0.6" />
                        </g>
                        <path :d="eye.upper" fill="none" stroke="#0f172a" stroke-width="5" opacity="0.14" />
                    </g>
                    <path v-if="eye.crease" :d="eye.crease" fill="none" stroke="#cbd5e1" stroke-width="0.8" stroke-linecap="round" />
                    <path :d="eye.lowerLine" fill="none" :stroke="eye.lowerStroke" :stroke-width="eye.lowerWidth" stroke-linecap="round" />
                    <path :d="eye.upper" fill="none" :stroke="eye.upperStroke" :stroke-width="eye.upperWidth" stroke-linecap="round" />
                </g>

                <path v-if="isBlinking || attention === 'asleep'" d="M -19 0 Q 0 4.5 19 0" fill="none"
                    :stroke="eye.upperStroke" stroke-width="1.5" stroke-linecap="round" />

                <g v-if="mood === 'crying'">
                    <path d="M -7 8 C -7.6 11 -7.4 13 -7 15" fill="none" stroke="#dc2626" stroke-width="1" stroke-linecap="round" opacity="0.55" />
                    <circle cx="-7" cy="16.4" r="1.6" fill="#dc2626" />
                    <g class="eye-tear">
                        <path d="M 7 8 C 5.2 11.5 4.8 13.2 5 14 A 2 2 0 0 0 9 14 C 9.2 13.2 8.8 11.5 7 8 Z" :fill="`url(#${tearGradientId})`" />
                        <circle cx="6.3" cy="13.6" r="0.5" fill="white" opacity="0.7" />
                    </g>
                </g>
            </g>
        </svg>

        <div v-if="orgPacking" class="text-center text-xs mt-1"
            :class="orgPacking.diverges ? 'text-amber-600' : 'text-teal-600/70'">
            {{ orgPacking.label }}
        </div>

        <div class="text-center text-xs text-gray-400 mt-1">
            <template v-if="tradeUnits?.length > 1">
                {{ ctrans(':code and :count more', { code: first.code ?? 'TU', count: tradeUnits.length - 1 }) }}
            </template>
            <template v-else-if="first.code">{{ first.code }}</template>
        </div>
    </div>
</template>

<style scoped>
.eye-breathe {
    opacity: 0.7;
    transform-box: fill-box;
    transform-origin: center bottom;
    animation: eye-breathe 5s ease-in-out infinite;
}

.eye-flame {
    transform-box: fill-box;
    transform-origin: center bottom;
    animation: eye-flicker 1.8s ease-in-out infinite;
}

.eye-tear {
    transform-box: fill-box;
    transform-origin: center top;
    animation: eye-tear 4.5s ease-in infinite;
}

@keyframes eye-breathe {
    0%, 100% { transform: scale(1); opacity: 0.6; }
    50% { transform: scale(1.04); opacity: 0.85; }
}

@keyframes eye-flicker {
    0%, 100% { transform: scale(1, 1) skewX(0deg); }
    30% { transform: scale(0.96, 1.05) skewX(-2deg); }
    65% { transform: scale(1.03, 0.97) skewX(2deg); }
}

@keyframes eye-tear {
    0% { transform: translateY(-2px) scale(0.4); opacity: 0; }
    20%, 55% { transform: translateY(0) scale(1); opacity: 1; }
    100% { transform: translateY(4.5px) scale(1); opacity: 0; }
}

@media (prefers-reduced-motion: reduce) {
    .eye-breathe,
    .eye-flame,
    .eye-tear {
        animation: none;
    }
}
</style>
