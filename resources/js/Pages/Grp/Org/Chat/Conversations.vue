<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Head } from '@inertiajs/vue3'
import { ref } from 'vue'
import PageHeading from '@/Components/Headings/PageHeading.vue'
import TableChatConversations from '@/Components/Tables/Grp/Chat/TableChatConversations.vue'
import { capitalize } from '@/Composables/capitalize'
import { library } from '@fortawesome/fontawesome-svg-core'
import { faComments, faFileDownload, faTimes } from '@fal'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { PageHeadingTypes } from '@/types/PageHeading'
import Dialog from '@/Components/Utils/Dialog.vue'
import Select from "@/Components/Pure/Select.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faComments, faFileDownload, faTimes)

interface ExportOption {
    label: string
    value: string | number | null
}

interface ShopOption {
    id: number
    name: string
    code: string
}

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: object
    exportRoute: { name: string; parameters: Record<string, string> } | null
    exportOptions: {
        shops: ExportOption[]
        statuses: ExportOption[]
        sentiments: ExportOption[]
        formats: { value: 'csv' | 'jsonl'; label: string; description: string }[]
    } | null
    shops: ShopOption[]
}>()

const showExportModal = ref(false)
const exportFormat = ref<'jsonl' | 'csv'>('csv')
const exportShopId = ref<number | null>(null)
const exportStatus = ref('closed')
const exportSentiment = ref<string | null>(null)
const exportFrom = ref<Date | null>(null)
const exportTo = ref<Date | null>(null)
const exportMinTurns = ref(2)
const exportSystemPrompt = ref('You are a helpful customer service agent. Be professional, concise, and helpful.')

const shopOptions = [
    ...(props.exportOptions?.shops ?? []),
    ...props.shops.map(s => ({ label: `${s.name} (${s.code})`, value: s.id })),
]

function formatDate(date: Date | null): string {
    if (!date) return ''
    return date.toISOString().split('T')[0]
}

function buildExportUrl(): string {
    const base = route(props.exportRoute!.name, props.exportRoute!.parameters)
    const params = new URLSearchParams({ format: exportFormat.value })
    if (exportShopId.value) params.set('shop_id', String(exportShopId.value))
    if (exportStatus.value) params.set('status', exportStatus.value)
    if (exportSentiment.value) params.set('sentiment', exportSentiment.value)
    if (exportFrom.value) params.set('from', formatDate(exportFrom.value))
    if (exportTo.value) params.set('to', formatDate(exportTo.value))
    if (exportMinTurns.value > 1) params.set('min_turns', String(exportMinTurns.value))
    if (exportSystemPrompt.value && exportFormat.value === 'jsonl') {
        params.set('system_prompt', exportSystemPrompt.value)
    }
    return `${base}?${params.toString()}`
}

function triggerExport(): void {
    window.location.href = buildExportUrl()
    showExportModal.value = false
}
</script>

<template>
    <Head :title="capitalize(title)" />

    <PageHeading :data="pageHead">
        <!-- Override the header action button to open modal instead of navigating -->
        <template #button-export-data>
            <button
                class="flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 text-xs font-medium text-gray-600 hover:bg-gray-50 transition-colors"
                @click="showExportModal = true"
            >
                <FontAwesomeIcon :icon="['fal', 'fa-file-download']" class="text-sm" fixed-width />
                {{ ctrans("Export Data") }}
            </button>
        </template>
    </PageHeading>

    <TableChatConversations :data="data" />

    <!-- Export Dialog -->
    <Dialog
        v-model:visible="showExportModal"
        modal
        :header="ctrans('Export Data')"
        :style="{ width: '32rem' }"
        :draggable="false"
    >
        <div class="space-y-4 pt-1">

            <!-- Format: card select -->
            <div class="space-y-1">
                <label class="text-xs font-medium text-gray-700">{{ ctrans("Format") }}</label>
                <div class="flex gap-2">
                    <button
                        v-for="fmt in exportOptions?.formats"
                        :key="fmt.value"
                        class="flex-1 rounded-lg border px-3 py-2.5 text-left transition-colors"
                        :class="exportFormat === fmt.value
                            ? 'border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] ring-1 ring-[var(--app-accent-muted)]'
                            : 'border-gray-200 hover:bg-gray-50'"
                        @click="exportFormat = fmt.value"
                    >
                        <p class="text-xs font-semibold text-gray-800">{{ fmt.label }}</p>
                        <p class="text-[11px] text-gray-500">{{ fmt.description }}</p>
                    </button>
                </div>
            </div>

            <!-- Shop -->
            <div class="space-y-1">
                <label class="text-xs font-medium text-gray-700">{{ ctrans("Shop") }}</label>
                <Select
                    v-model="exportShopId"
                    :options="shopOptions"
                    option-label="label"
                    option-value="value"
                    :placeholder="ctrans('All shops')"
                    filter
                    class="w-full"
                />
                <p class="text-[11px] text-gray-400">{{ ctrans("Export from a specific shop, or all shops in this organisation") }}</p>
            </div>

            <!-- Status + Sentiment -->
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-700">{{ ctrans("Status") }}</label>
                    <Select
                        v-model="exportStatus"
                        :options="exportOptions?.statuses"
                        option-label="label"
                        option-value="value"
                        class="w-full"
                    />
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-700">{{ ctrans("Sentiment") }}</label>
                    <Select
                        v-model="exportSentiment"
                        :options="exportOptions?.sentiments"
                        option-label="label"
                        option-value="value"
                        class="w-full"
                    />
                </div>
            </div>

            <!-- Date range -->
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-700">{{ ctrans("From date") }}</label>
                    <DatePicker v-model="exportFrom" date-format="yy-mm-dd" class="w-full" show-button-bar />
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-700">{{ ctrans("To date") }}</label>
                    <DatePicker v-model="exportTo" date-format="yy-mm-dd" class="w-full" show-button-bar />
                </div>
            </div>

            <!-- Min turns -->
            <div class="space-y-1">
                <label class="text-xs font-medium text-gray-700">{{ ctrans("Minimum turns") }}</label>
                <InputNumber v-model="exportMinTurns" :min="1" :max="50" show-buttons class="w-full" />
                <p class="text-[11px] text-gray-400">{{ ctrans("Skip conversations with fewer than this many messages") }}</p>
            </div>

        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="showExportModal = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="`${ctrans('Download')} ${exportFormat.toUpperCase()}`" @click="triggerExport">
                    <template #icon><FontAwesomeIcon icon="fal fa-file-download" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
