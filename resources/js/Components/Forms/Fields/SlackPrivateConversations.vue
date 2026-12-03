<script setup lang="ts">
import ToggleSwitch from 'primevue/toggleswitch'
import { ctrans } from '@/Composables/useTrans'
import { useFormatTime } from '@/Composables/useFormatTime'

defineProps<{
    settings: {
        on: boolean
        consented_at: string | null
        history: { done: number, total: number, finished: boolean } | null
    }
}>()

defineEmits<{ open: [] }>()
</script>

<template>
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="font-medium text-gray-700">{{ ctrans('Private conversations') }}</p>
            <p class="text-gray-500">
                <template v-if="settings.on">
                    {{ ctrans('Your direct messages, group chats and private channels come to Verba') }}<span v-if="settings.consented_at">&nbsp;{{ ctrans('since') }} {{ useFormatTime(settings.consented_at) }}</span>
                </template>
                <template v-else>{{ ctrans('Off. Bring your direct messages, group chats and private channels to Verba') }}</template>
            </p>
            <p v-if="settings.on && settings.history" class="text-gray-500">
                <template v-if="settings.history.finished">{{ ctrans('All your earlier direct messages and group chats are in Verba') }}</template>
                <template v-else>{{ ctrans('Bringing your earlier direct messages and group chats: :done of :total', { done: settings.history.done, total: settings.history.total }) }}</template>
            </p>
        </div>
        <ToggleSwitch v-if="!settings.on" :model-value="false" :aria-label="ctrans('Private conversations')" @update:model-value="$emit('open')" />
    </div>
</template>
