<script setup lang="ts">
import { computed, ref } from "vue"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle } from "@fal"
import { ctrans } from "@/Composables/useTrans"

const popover = ref()

const choices = computed(() => [ctrans("Customer sales"), ctrans("+ Production"), ctrans("+ Intercompany")])

const rows = computed(() => [
    { label: ctrans("Sales to customers outside our group"), included: [true, true, true] },
    { label: ctrans("Aromatics products sold to our companies"), included: [false, true, true] },
    { label: ctrans("Artisan's Mandala Leaves tea sold to our companies"), included: [false, true, true] },
    { label: ctrans("Other products sold to our companies, including rescue orders"), included: [false, false, true] },
    { label: ctrans("Service recharges to our companies"), included: [false, false, false] },
])
</script>

<template>
    <div class="flex-shrink-0">
        <button
            type="button"
            class="flex h-9 w-7 flex-shrink-0 items-center justify-center rounded text-gray-400 hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
            :aria-label="ctrans('What do these sales include?')"
            v-tooltip="ctrans('What do these sales include?')"
            @click="(event) => popover.toggle(event)"
        >
            <FontAwesomeIcon :icon="faInfoCircle" fixed-width aria-hidden="true" />
        </button>

        <Popover ref="popover">
            <div class="w-[34rem] max-w-[85vw] space-y-3 text-xs text-gray-600">
                <div class="text-sm font-semibold text-gray-700">{{ ctrans("What do these sales include?") }}</div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="whitespace-nowrap">
                            <tr class="border-b">
                                <th></th>
                                <th v-for="choice in choices" :key="choice" class="px-2 py-1.5 text-center font-medium">{{ choice }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="row in rows" :key="row.label">
                                <td class="py-1.5 pr-2">{{ row.label }}</td>
                                <td v-for="(isIncluded, index) in row.included" :key="index" class="px-2 py-1.5 text-center" :class="isIncluded ? 'font-medium text-green-600' : 'text-gray-400'">
                                    {{ isIncluded ? ctrans("Yes") : ctrans("No") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="space-y-1">
                    <p>{{ ctrans("Example: Aromatics sells soap to AW for 120, and AW sells it to a customer for 150. Customer sales show 150 for the group. + Production and + Intercompany show 270, because the soap is counted twice. For the group's real sales, use Customer sales.") }}</p>
                    <p>{{ ctrans("+ Production is for each company's sales, including what it makes. New teas only count when they have the Mandala Leaves brand.") }}</p>
                    <p class="italic">{{ ctrans("These figures are for management, not for accounts or VAT.") }}</p>
                </div>
            </div>
        </Popover>
    </div>
</template>
