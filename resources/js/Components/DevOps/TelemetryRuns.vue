<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { formatMicroseconds } from "@/Components/DevOps/TraceWaterfall.vue"
import { localTime, Run, SectionKey } from "@/Components/DevOps/telemetry"

const props = defineProps<{ section: SectionKey, runs: Run[] }>()
const emit = defineEmits<{ open: [run: Run] }>()

const canOpen = (run: Run) => ["requests", "jobs", "commands"].includes(props.section)
    ? run.id !== undefined
    : !!run.execution_id && ["request", "command"].includes(String(run.execution_source))

const status = (run: Run): { text: string, tone: string } => {
    if (run.status_code !== undefined && run.status_code !== null) {
        const code = Number(run.status_code)
        return { text: String(code), tone: code >= 500 ? "text-rose-600" : code >= 400 ? "text-amber-600" : "text-emerald-600" }
    }
    if (run.exit_code !== undefined && props.section !== "scheduledTasks") {
        return { text: `${ctrans("exit")} ${run.exit_code ?? "—"}`, tone: Number(run.exit_code) ? "text-rose-600" : "text-gray-600" }
    }
    if (run.status !== undefined) {
        return { text: String(run.status ?? "—"), tone: run.status === "failed" ? "text-rose-600" : ["released", "skipped"].includes(String(run.status)) ? "text-amber-600" : "text-gray-600" }
    }
    if (run.failed !== undefined) {
        return run.failed ? { text: ctrans("Failed"), tone: "text-rose-600" } : { text: run.queued ? ctrans("Queued") : ctrans("Sent"), tone: "text-gray-600" }
    }
    return { text: "", tone: "" }
}

const title = (run: Run) => String(run.url ?? run.job_class ?? run.command ?? run.name ?? run.subject ?? run.execution_preview ?? run.notifiable_type ?? "")
const detail = (run: Run) => [
    run.queue,
    Number(run.attempt) > 1 ? `${ctrans("attempt")} ${run.attempt}` : null,
    run.channel,
    run.mailer,
    run.file ? `${run.file}:${run.line}` : null,
    run.execution_source && run.url !== undefined ? run.execution_preview : null,
    run.exception_preview,
    run.user_id ? `${ctrans("user")} ${run.user_id}` : null,
].filter(Boolean).join(" · ")
</script>

<template>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="whitespace-nowrap text-left text-xs text-gray-600">
                <tr>
                    <th class="px-3 py-2 font-medium">{{ ctrans("Date") }}</th>
                    <th class="px-3 py-2 font-medium">{{ ctrans("Details") }}</th>
                    <th class="px-3 py-2 font-medium">{{ ctrans("Status") }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ ctrans("Queries") }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ ctrans("Duration") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(run, index) in runs" :key="index" class="border-t align-top" :class="canOpen(run) ? 'cursor-pointer hover:bg-gray-50' : ''" @click="canOpen(run) && emit('open', run)">
                    <td class="whitespace-nowrap px-3 py-1.5 text-xs tabular-nums text-gray-500">{{ localTime(run.created_at) }}</td>
                    <td class="w-full max-w-0 px-3 py-1.5">
                        <div class="truncate font-mono text-xs text-gray-700" :title="title(run)">
                            <span v-if="run.method" class="mr-1.5 rounded bg-gray-100 px-1 py-0.5 text-[10px] font-medium text-gray-600">{{ run.method }}</span>{{ title(run) }}
                        </div>
                        <div v-if="detail(run)" class="truncate text-xs text-gray-500">{{ detail(run) }}</div>
                    </td>
                    <td class="whitespace-nowrap px-3 py-1.5 text-xs font-medium" :class="status(run).tone">{{ status(run).text }}</td>
                    <td class="px-3 py-1.5 text-right text-xs tabular-nums text-gray-600">{{ run.queries ?? "" }}</td>
                    <td class="whitespace-nowrap px-3 py-1.5 text-right font-mono text-xs text-gray-700">{{ formatMicroseconds(Number(run.duration ?? 0)) }}</td>
                </tr>
                <tr v-if="!runs.length"><td colspan="5" class="px-3 py-6 text-center text-sm text-gray-500">{{ ctrans("Nothing recorded in this period") }}</td></tr>
            </tbody>
        </table>
    </div>
</template>
