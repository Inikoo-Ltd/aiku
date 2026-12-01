<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { loadStaffProfileCard, type StaffProfileCardData } from "@/Composables/useStaffProfileCard"
import { leaveUntilOf, statusOf } from "@/Composables/useStaffPresence"

const props = defineProps<{ userId: number; name: string }>()

const RELOAD_MS = 5 * 60 * 1000

const person = ref<StaffProfileCardData | null>(null)
const now = ref(Date.now())
let timer: ReturnType<typeof setInterval> | undefined
let loadedAt = 0

const load = async () => {
    const userId = props.userId
    loadedAt = Date.now()
    const data = await loadStaffProfileCard(userId).catch(() => null)
    if (userId === props.userId) person.value = data
}

watch(() => props.userId, () => {
    person.value = null
    load()
}, { immediate: true })

onMounted(() => {
    timer = setInterval(() => {
        now.value = Date.now()
        if (document.visibilityState === "visible" && now.value - loadedAt >= RELOAD_MS) load()
    }, 30_000)
})
onBeforeUnmount(() => clearInterval(timer))

const notice = computed(() => {
    if (leaveUntilOf(props.userId)) return `🌴 ${props.name}: ${statusOf(props.userId)?.label}`
    if (!person.value?.is_outside_hours) return null
    const time = new Intl.DateTimeFormat([], { hour: "2-digit", minute: "2-digit", timeZone: person.value.timezone }).format(now.value)
    return ctrans("It is :time for :name, outside their working hours.", { time, name: props.name })
})
</script>

<template>
    <p v-if="notice" class="px-3 py-1 text-xs text-gray-500" role="status">{{ notice }}</p>
</template>
