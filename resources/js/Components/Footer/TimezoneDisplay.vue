<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch, inject } from 'vue'
import { formatInTimeZone } from 'date-fns-tz'
import { ctrans } from '@/Composables/useTrans'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import FooterAppearance from '@/Components/Footer/FooterAppearance.vue'
import FooterLanguagePicker from '@/Components/Footer/FooterLanguagePicker.vue'


const layout = inject('layout', layoutStructure)

const now = ref(new Date())

const ownZone = computed<string | null>(() => layout?.user?.timezone ?? null)

const ownClock = computed(() =>
    ownZone.value
        ? {
              zone: ownZone.value,
              place: layout?.user?.timezone_place ?? ownZone.value,
              time: formatInTimeZone(now.value, ownZone.value, 'HH:mm'),
          }
        : null
)

const groupClocks = computed(() =>
    (layout?.group?.timezones || [])
        .map((clock) => ({
            zone: clock.timezone,
            place: clock.place,
            time: formatInTimeZone(now.value, clock.timezone, 'HH:mm'),
        }))
        .filter((clock, index, clocks) => clock.time !== ownClock.value?.time && clocks.findIndex(({ time }) => time === clock.time) === index)
)

let intervalId: number | undefined

const tick = () => {
    now.value = new Date()
}

onMounted(() => {
    tick()
    intervalId = window.setInterval(tick, 60000)
})

onBeforeUnmount(() => {
    if (intervalId) {
        clearInterval(intervalId)
    }
});

watch(() => layout?.group?.timezones, tick)
</script>

<template>
    <div class="contents">
        <div class="flex items-center gap-x-2">
            <FooterAppearance />
            <FooterLanguagePicker />
            <p v-if="ownClock" class="hidden h-5 items-center whitespace-nowrap tabular-nums text-slate-200 sm:flex"
                v-tooltip="ctrans('Your timezone') + ': ' + ownClock.zone">
                {{ ownClock.place }}: {{ ownClock.time }}
            </p>
        </div>
        <p v-for="clock in groupClocks" :key="clock.zone" class="hidden h-5 items-center whitespace-nowrap tabular-nums lg:flex" v-tooltip="clock.zone">
            {{ clock.place }}: {{ clock.time }}
        </p>
    </div>
</template>
